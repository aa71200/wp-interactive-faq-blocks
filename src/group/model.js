const normalize = ( value ) => value.normalize( 'NFC' ).toLowerCase();
const wordsIn = ( query ) => normalize( query ).trim().split( /\s+/u ).filter( Boolean );

function matches( item, words, category ) {
	if ( ! item || ( category && item.category !== category ) ) {
		return false;
	}
	const text = normalize( item.text || '' );
	return words.every( ( word ) => text.includes( word ) );
}

export function isVisible( group, key ) {
	return matches( group.items[ key ], wordsIn( group.query ), group.category );
}

export function visibleItems( group ) {
	const words = wordsIn( group.query );
	return Object.keys( group.items ).filter( ( key ) => matches( group.items[ key ], words, group.category ) );
}

export function changeOpen( group, key ) {
	if ( group.open.includes( key ) ) {
		return group.open.filter( ( item ) => item !== key );
	}
	return group.mode === 'single' ? [ key ] : [ ...group.open, key ];
}

export function expandVisible( group ) {
	return group.mode === 'multi' ? [ ...new Set( [ ...group.open, ...visibleItems( group ) ] ) ] : group.open;
}

export function focusTarget( keys, current, key ) {
	if ( ! keys.length ) {
		return undefined;
	}
	if ( key === 'Home' ) {
		return keys[ 0 ];
	}
	if ( key === 'End' ) {
		return keys[ keys.length - 1 ];
	}
	const index = keys.indexOf( current );
	if ( key === 'ArrowDown' ) {
		return keys[ ( index + 1 ) % keys.length ];
	}
	if ( key === 'ArrowUp' ) {
		return keys[ index < 0 ? keys.length - 1 : ( index - 1 + keys.length ) % keys.length ];
	}
	return undefined;
}

export function beginVote( record, choice ) {
	return record?.pending || record?.saved || ! [ 'yes', 'no' ].includes( choice )
		? null : { choice, pending: true, saved: false, message: '' };
}

export function completeVote( confirmed, message ) {
	return { choice: confirmed || '', pending: false, saved: Boolean( confirmed ), message };
}
