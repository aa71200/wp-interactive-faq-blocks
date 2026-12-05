# Interactive FAQ Blocks

[![Interactive FAQ checks](https://github.com/aa71200/wp-interactive-faq-blocks/actions/workflows/ci.yml/badge.svg)](https://github.com/aa71200/wp-interactive-faq-blocks/actions/workflows/ci.yml)

Native Gutenberg FAQ blocks built on the WordPress Interactivity API (`viewScriptModule`) — featuring live client-side search, category filters, single/multi accordion modes, deep-link anchors, optional `FAQPage` JSON-LD, and rate-limited helpfulness voting.

## Key design choices

- **Cache-friendly voting:** Rendered FAQ HTML contains no REST nonce or user state, so full-page caches work normally. When a visitor votes, JS fetches a fresh `wp_rest` nonce via AJAX (`interactive_faq_vote_nonce`) and posts to `POST /interactive-faq/v1/vote`.
- **Abuse & origin protection:** Both endpoints validate `Origin` / `Referer` / `Sec-Fetch-Site`, enforce per-visitor (signed 180-day `HttpOnly` cookie or WP user ID) and per-IP transient rate limits (configurable via `interactive_faq_vote_limits`), and deduplicate with an InnoDB unique key.
- **No content lock-in:** Answers support core blocks (paragraphs, lists, quotes, code, buttons) and keep rendering cleanly even if the plugin is deactivated.

```mermaid
sequenceDiagram
  participant U as Browser
  participant A as admin-ajax (interactive_faq_vote_nonce)
  participant R as REST POST /interactive-faq/v1/vote
  participant DB as InnoDB Votes Table
  U->>A: Fetch uncached wp_rest nonce (Origin check)
  A-->>U: Nonce
  U->>R: { post_id, item_id, vote } + X-WP-Nonce
  R->>DB: Check rate limit & unique (post, item, visitor)
  DB-->>U: Saved or existing vote tally
```

## Block attributes

| Block | Key Attributes |
| --- | --- |
| `interactive-faq/group` | `headingLevel` (`3`), `mode` (`single` / `multi`), `search` (`true`), `categories` (`true`), `bulk` (`false`), `schema` (`false`), `feedback` (`false`), `anchor` |
| `interactive-faq/item` | `question`, `categoryLabel`, `anchor`, `defaultOpen`, `headingLevel` (`0` inherit or `2`–`4`), `itemId` (auto-assigned UUID) |

*Note on `schema`:* Outputs one `FAQPage` JSON-LD block in `wp_footer` (filterable via `interactive_faq_schema_enabled`), keeping in mind Google Search retired FAQ rich results in 2026.

## Build & test

Requires WordPress `6.8+`, PHP `7.4+`, and Node `22.19+`.

```bash
# Build blocks & run JS unit tests
npm ci
npm run build
npm test -- --runInBand

# PHPCS & PHPStan
composer install
composer lint
composer analyse
```

- **PHPUnit integration suite (`composer test`):** Set `IFAQ_TEST_CORE`, `IFAQ_TEST_SUITE`, and `IFAQ_TEST_DB` (plus `IFAQ_TEST_DB_HOST`, `IFAQ_TEST_DB_USER`, `IFAQ_TEST_DB_PASSWORD`).
- **Playwright E2E (`npm run test:e2e`):** Against a disposable WordPress site, set `IFAQ_QA_URL`, `IFAQ_QA_USER`, `IFAQ_QA_PASSWORD` (and optionally `IFAQ_QA_CHROMIUM`).
