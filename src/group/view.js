import { getConfig, getContext, getElement, store, withSyncEvent } from '@wordpress/interactivity';
import { beginVote, changeOpen, completeVote, expandVisible, focusTarget, isVisible, visibleItems } from './model';

function textFromNode( node ) {
	if ( node.nodeType === Node.TEXT_NODE ) {
		return node.nodeValue || '';
	}
	if ( node.nodeType !== Node.ELEMENT_NODE || node.classList.contains( 'ifaq-vote' ) ) {
		return '';
	}
	if ( node.tagName === 'BR' ) {
		return ' ';
	}
	const separator = /^(?:P|LI|BLOCKQUOTE|PRE|DIV|UL|OL|H[1-6])$/.test( node.tagName ) ? ' ' : '';
	const parts = [];
	for ( const child of node.childNodes ) {
		parts.push( textFromNode( child ) );
	}
	return separator + parts.join( '' ) + separator;
}

function indexGroupItems( group ) {
	for ( const item of Object.values( group.items || {} ) ) {
		if ( typeof item.text === 'string' ) {
			continue;
		}
		const trigger = document.getElementById( item.trigger );
		const panel = document.getElementById( item.panel );
		const combined = `${ trigger ? trigger.textContent || '' : '' } ${ panel ? textFromNode( panel ) : '' }`;
		item.text = combined.replace( /\s+/g, ' ' ).trim();
	}
}

function focusQuestion( group, key, scroll = false ) {
	const item = group.items[ key ];
	if ( ! item ) {
		return;
	}
	const button = document.getElementById( item.trigger );
	if ( scroll ) {
		button?.focus( { preventScroll: true } );
		document.getElementById( item.anchor )?.scrollIntoView( { block: 'nearest' } );
	} else {
		button?.focus();
	}
}

function followHash() {
	const { group } = getContext();
	let hash;
	try {
		hash = decodeURIComponent( window.location.hash.slice( 1 ) );
	} catch {
		return;
	}
	if ( ! hash ) {
		return;
	}

	const key = Object.keys( group.items ).find( ( id ) => group.items[ id ].anchor === hash );
	if ( ! key ) {
		return;
	}
	if ( ! visibleItems( group ).includes( key ) ) {
		group.query = '';
		group.category = '';
	}
	if ( ! group.open.includes( key ) ) {
		group.open = changeOpen( group, key );
	}
	requestAnimationFrame( () => focusQuestion( group, key, true ) );
}

const status = () => {
	const { group, itemKey } = getContext();
	return group.votes[ itemKey ];
};

store( 'interactive-faq', {
	state: {
		get isOpen() {
			const { group, itemKey } = getContext();
			return group.open.includes( itemKey );
		},
		get isFiltered() {
			const { group, itemKey } = getContext();
			return ! isVisible( group, itemKey );
		},
		get isEmpty() {
			return ! visibleItems( getContext().group ).length;
		},
		get countMessage() {
			return getConfig().count.replace( /%(?:1\$)?d/, String( visibleItems( getContext().group ).length ) );
		},
		get categoryActive() {
			const { group, filterKey } = getContext();
			return filterKey === group.category;
		},
		get voteLocked() {
			return Boolean( status()?.saved || status()?.pending );
		},
		get yesPressed() {
			return status()?.choice === 'yes';
		},
		get noPressed() {
			return status()?.choice === 'no';
		},
		get voteMessage() {
			return status()?.message || '';
		},
		get copyMessage() {
			const { group, itemKey } = getContext();
			return group.copy[ itemKey ]?.message || '';
		},
		get manualHidden() {
			const { group, itemKey } = getContext();
			return ! group.copy[ itemKey ]?.link;
		},
		get manualLink() {
			const { group, itemKey } = getContext();
			return group.copy[ itemKey ]?.link || '';
		},
	},
	actions: {
		search: withSyncEvent( ( event ) => {
			const { group } = getContext();
			indexGroupItems( group );
			group.query = event.currentTarget.value;
		} ),
		selectCategory() {
			const { group, filterKey } = getContext();
			group.category = filterKey;
		},
		toggle() {
			const { group, itemKey } = getContext();
			group.open = changeOpen( group, itemKey );
		},
		expandAll() {
			const { group } = getContext();
			group.open = expandVisible( group );
		},
		collapseAll() {
			getContext().group.open = [];
		},
		followHash,
		moveFocus: withSyncEvent( ( event ) => {
			const { group, itemKey } = getContext();
			const target = focusTarget( visibleItems( group ), itemKey, event.key );
			if ( target ) {
				event.preventDefault();
				focusQuestion( group, target );
			}
		} ),
		*copyLink() {
			const { group, itemKey } = getContext();
			const config = getConfig();
			const url = new URL( window.location.href );
			url.hash = encodeURIComponent( group.items[ itemKey ].anchor );
			try {
				yield navigator.clipboard.writeText( url.href );
				group.copy[ itemKey ] = { message: config.copied };
			} catch {
				group.copy[ itemKey ] = { message: config.copyManually, link: url.href };
			}
		},
		*submitVote() {
			const { group, itemKey, choice } = getContext();
			const config = getConfig();
			const pending = beginVote( group.votes[ itemKey ], choice );
			if ( ! pending ) {
				return;
			}
			group.votes[ itemKey ] = pending;
			try {
				const bootstrap = yield fetch( config.bootstrapUrl, {
					method: 'POST', credentials: 'same-origin', mode: 'same-origin', cache: 'no-store',
					body: new URLSearchParams( { action: 'interactive_faq_vote_nonce' } ),
				} );
				const session = yield bootstrap.json();
				if ( ! bootstrap.ok || ! session.success || ! session.data?.nonce ) {
					throw new Error( 'nonce' );
				}

				const response = yield fetch( config.voteUrl, {
					method: 'POST', credentials: 'same-origin', mode: 'same-origin', cache: 'no-store',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': session.data.nonce },
					body: JSON.stringify( { post_id: group.postId, item_id: group.items[ itemKey ].id, vote: choice } ),
				} );
				if ( ! response.ok ) {
					throw new Error( response.status === 429 ? 'rate' : 'vote' );
				}
				const result = yield response.json();
				if ( ! [ 'yes', 'no' ].includes( result.vote ) ) {
					throw new Error( 'vote' );
				}
				group.votes[ itemKey ] = completeVote( result.vote, config.saved );
			} catch ( error ) {
				group.votes[ itemKey ] = completeVote( '', error.message === 'rate' ? config.rateLimit : config.error );
			}
		},
	},
	callbacks: {
		initialize() {
			const { group } = getContext();
			indexGroupItems( group );
			group.enhanced = true;
			followHash();
		},
		selectManualLink() {
			const { group, itemKey } = getContext();
			if ( group.copy[ itemKey ]?.link ) {
				const { ref } = getElement();
				ref?.focus();
				ref?.select();
			}
		},
	},
} );
