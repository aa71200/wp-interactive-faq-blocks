const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');

const base = (process.env.IFAQ_QA_URL || '').replace(/\/$/, '');
const user = process.env.IFAQ_QA_USER;
const password = process.env.IFAQ_QA_PASSWORD;

async function waitUntil(predicate, timeout = 7000) {
	const deadline = Date.now() + timeout;
	while (Date.now() < deadline) {
		if (await predicate()) return;
		await new Promise(resolve => setTimeout(resolve, 50));
	}
	throw new Error('Expected browser state was not reached');
}

async function editorFixture(browser) {
	const session = await browser.newContext();
	try {
		const page = await session.newPage();
		await page.goto(base + '/wp-login.php');
		await page.locator('#user_login').fill(user);
		await page.locator('#user_pass').fill(password);
		await Promise.all([page.waitForURL('**/wp-admin/**'), page.locator('#wp-submit').click()]);
		await page.goto(base + '/wp-admin/post-new.php?post_type=page');
		await page.waitForFunction(() => window.wp?.blocks?.getBlockType('interactive-faq/item')
			&& window.wp.data.select('core/editor').getCurrentPostId());

		const { id, url, ids } = await page.evaluate(async () => {
			const { createBlock } = wp.blocks;
			const editor = wp.data.dispatch('core/editor');
			const tree = wp.data.dispatch('core/block-editor');
			const faq = (question, answer, categoryLabel, anchor, defaultOpen = false) => (
				createBlock('interactive-faq/item', { question, categoryLabel, anchor, defaultOpen }, [
					createBlock('core/paragraph', { content: answer }),
				])
			);
			const groups = [
				createBlock('interactive-faq/group', { feedback: true, bulk: true, schema: true }, [
					faq('Returns and refunds', 'A complete refund follows approval.', 'Orders', 'returns', true),
					faq('Shipping options', 'DELIVERY usually takes five days.', 'Shipping', 'shipping', true),
				]),
				createBlock('interactive-faq/group', { mode: 'multi', bulk: true, schema: true }, [
					faq('Account access', 'Reset your password from the profile page.', 'Support', 'account'),
					faq('Contact support', 'Use the contact form to open a ticket.', 'Support', 'contact'),
				]),
			];
			tree.resetBlocks(groups);
			const readIds = () => wp.data.select('core/block-editor').getBlocksByName('interactive-faq/item')
				.map(clientId => wp.data.select('core/block-editor').getBlockAttributes(clientId).itemId);
			let ids;
			for (let i = 0; i < 60; i++) {
				ids = readIds();
				if (ids.length === 4 && ids.every(Boolean)) break;
				await new Promise(resolve => setTimeout(resolve, 50));
			}
			if (ids.length !== 4 || ids.some(id => !id) || new Set(ids).size !== 4) throw new Error('Editor did not persist unique item IDs');

			editor.editPost({ title: 'FAQ browser fixture', status: 'publish' });
			await editor.savePost();
			const post = wp.data.select('core/editor').getCurrentPost();
			if (post.status !== 'publish' || !post.link) throw new Error('Gutenberg did not publish the fixture');
			return { id: post.id, url: post.link, ids };
		});
		await page.goto(base + '/wp-admin/post.php?post=' + id + '&action=edit');
		await page.waitForFunction(() => window.wp?.data?.select('core/block-editor').getBlocksByName('interactive-faq/item').length === 4);
		const reloaded = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks().map(group => ({
			mode: group.attributes.mode,
			items: group.innerBlocks.map(item => ({
				id: item.attributes.itemId, title: item.attributes.question,
				answer: item.innerBlocks[0].attributes.content,
			})),
		})));
		assert.equal(reloaded[1].mode, 'multi');
		assert.deepEqual(reloaded.flatMap(group => group.items.map(item => item.id)), ids);
		assert.equal(reloaded[1].items[0].title, 'Account access');
		assert.match(reloaded[0].items[1].answer, /DELIVERY/);
		console.log('PASS Gutenberg inserted parent and child blocks, published them, and reloaded the saved IDs and answers.');

		await page.goto(url + '#shipping');
		const vote = page.locator('#shipping .ifaq-vote');
		const saved = page.waitForResponse(response => /\/interactive-faq\/v1\/vote(?:\?|$)/.test(response.url()));
		await vote.getByRole('button', { name: 'Yes' }).click();
		const response = await saved;
		assert.equal(response.status(), 201);
		assert.equal((await response.json()).vote, 'yes');
		assert.equal((await session.cookies()).some(cookie => cookie.name.startsWith('ifaq_visitor_')), false);
		console.log('PASS authenticated WordPress nonce and account-based vote without a guest cookie.');
		return url;
	} finally {
		await session.close();
	}
}

async function checkFrontend(browser, url) {
	const session = await browser.newContext({ permissions: ['clipboard-read', 'clipboard-write'] });
	try {
		const page = await session.newPage();
		const errors = [];
		page.on('pageerror', error => errors.push(error.message));
		const documentResponse = await page.goto(url);
		const html = await documentResponse.text();
		assert.match(html, /data-wp-interactive="interactive-faq"/);
		assert.doesNotMatch(html, /["']nonce["']\s*:/);
		assert.equal((html.match(/id="interactive-faq-schema"/g) || []).length, 1);
		assert.match(html, /type="module"[^>]+group\/view\.js|group\/view\.js[^>]+type="module"/);

		const first = page.locator('.wp-block-interactive-faq-group.ifaq-enhanced').first();
		const second = page.locator('.wp-block-interactive-faq-group.ifaq-enhanced').nth(1);
		await first.waitFor();
		await second.waitFor();
		const returns = first.getByRole('button', { name: 'Returns and refunds' });
		const shipping = first.getByRole('button', { name: 'Shipping options' });
		assert.equal(await returns.getAttribute('aria-expanded'), 'true');
		assert.equal(await shipping.getAttribute('aria-expanded'), 'false');
		await shipping.click();
		await waitUntil(async () => (await returns.getAttribute('aria-expanded')) === 'false'
			&& (await shipping.getAttribute('aria-expanded')) === 'true');

		const search = first.getByRole('searchbox');
		await search.fill('delivery');
		await first.getByText('Questions shown: 1').waitFor();
		assert.equal(await returns.isVisible(), false);
		assert.equal(await shipping.isVisible(), true);
		await first.getByRole('button', { name: 'Orders', exact: true }).click();
		await first.getByText('No questions match.').waitFor();
		assert.equal(await second.getByRole('button', { name: 'Account access' }).isVisible(), true);
		await page.evaluate(() => { window.location.hash = '#shipping'; });
		await waitUntil(async () => await shipping.evaluate(button => document.activeElement === button));
		assert.equal(await search.inputValue(), '');
		assert.equal(await shipping.getAttribute('aria-expanded'), 'true');

		await shipping.press('ArrowDown');
		await waitUntil(async () => await returns.evaluate(button => document.activeElement === button));
		await returns.press('End');
		await waitUntil(async () => await shipping.evaluate(button => document.activeElement === button));
		await shipping.press('Home');
		await waitUntil(async () => await returns.evaluate(button => document.activeElement === button));
		await returns.press('ArrowUp');
		await waitUntil(async () => await shipping.evaluate(button => document.activeElement === button));
		assert.equal(await first.getByRole('button', { name: 'Expand all', exact: true }).count(), 0);
		await first.getByRole('button', { name: 'Collapse all', exact: true }).click();
		await waitUntil(async () => (await shipping.getAttribute('aria-expanded')) === 'false');
		await second.getByRole('button', { name: 'Expand all', exact: true }).click();
		await waitUntil(async () => (await second.locator('.ifaq-trigger[aria-expanded="true"]').count()) === 2);

		await first.locator('#returns').getByRole('button', { name: 'Copy link' }).click();
		await first.getByText('Link copied.').waitFor({ state: 'attached' });
		assert.match(await page.evaluate(() => navigator.clipboard.readText()), /#returns$/);

		await page.goto(url + '#returns');
		await waitUntil(async () => await returns.evaluate(button => document.activeElement === button));
		console.log('PASS frontend SSR, filters, independent groups, accordion controls, hash focus, keyboard and clipboard.');

		const voteRoute = /\/interactive-faq\/v1\/vote(?:\?|$)/;
		let letFailureFinish;
		let seenFailure;
		const intercepted = new Promise(resolve => { seenFailure = resolve; });
		await page.route(voteRoute, async route => {
			await new Promise(resolve => { letFailureFinish = resolve; seenFailure(); });
			await route.fulfill({ status: 500, contentType: 'application/json', body: '{}' });
		});
		const feedback = first.locator('#returns .ifaq-vote');
		await feedback.getByRole('button', { name: 'Yes' }).click();
		await intercepted;
		assert.equal(await feedback.getByRole('button', { name: 'Yes' }).getAttribute('aria-pressed'), 'true');
		assert.equal(await feedback.getByRole('button', { name: 'No' }).isDisabled(), true);
		letFailureFinish();
		await feedback.getByText('Your vote could not be saved. Try again.').waitFor();
		assert.equal(await feedback.getByRole('button', { name: 'Yes' }).getAttribute('aria-pressed'), 'false');
		await page.unroute(voteRoute);

		const successfulVote = page.waitForResponse(response => voteRoute.test(response.url()));
		await feedback.getByRole('button', { name: 'No' }).click();
		const response = await successfulVote;
		assert.equal(response.status(), 201);
		assert.deepEqual(await response.json(), { vote: 'no', duplicate: false });
		await feedback.getByText('Thank you for your feedback.').waitFor();
		await page.reload();
		await feedback.waitFor();
		const duplicateVote = page.waitForResponse(candidate => voteRoute.test(candidate.url()));
		await feedback.getByRole('button', { name: 'Yes' }).click();
		assert.deepEqual(await (await duplicateVote).json(), { vote: 'no', duplicate: true });
		console.log('PASS anonymous nonce bootstrap, optimistic vote, rollback, retry and persistent duplicate protection.');

		await page.setViewportSize({ width: 375, height: 800 });
		await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
		assert.equal(await first.evaluate(element => getComputedStyle(element).direction), 'rtl');
		assert.equal(await returns.evaluate(element => getComputedStyle(element).textAlign), 'start');
		await page.evaluate(() => {
			Object.defineProperty(navigator.clipboard, 'writeText', {
				value: () => Promise.reject(new Error('Clipboard permission denied')),
			});
		});
		await first.locator('#returns').getByRole('button', { name: 'Copy link' }).click();
		const manualLink = first.locator('#returns').getByRole('textbox', { name: 'Question link' });
		await manualLink.waitFor();
		assert.match(await manualLink.inputValue(), /#returns$/);
		assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth), false);
		assert.deepEqual(errors, []);
		if (process.env.IFAQ_QA_SCREENSHOT) await page.screenshot({ path: process.env.IFAQ_QA_SCREENSHOT, fullPage: true });
		console.log('PASS 375px RTL layout has no horizontal overflow and reports no page errors.');
	} finally {
		await session.close();
	}
}

async function main() {
	if (!base || !user || !password) throw new Error('Set IFAQ_QA_URL, IFAQ_QA_USER and IFAQ_QA_PASSWORD for a disposable WordPress site.');
	const browser = await chromium.launch({ executablePath: process.env.IFAQ_QA_CHROMIUM || undefined, headless: true });
	try {
		const url = await editorFixture(browser);
		await checkFrontend(browser, url);
		const plain = await browser.newContext({ javaScriptEnabled: false });
		try {
			const page = await plain.newPage();
			await page.goto(url);
			assert.equal(await page.getByText('DELIVERY usually takes five days.').isVisible(), true);
			assert.equal(await page.locator('.ifaq-tools').first().isVisible(), false);
			console.log('PASS answers remain readable without JavaScript.');
		} finally {
			await plain.close();
		}
	} finally {
		await browser.close();
	}
}

main().catch(error => { console.error(error); process.exitCode = 1; });
