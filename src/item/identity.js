export const itemIdPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

export function makeItemId( bytes = globalThis.crypto.getRandomValues( new Uint8Array( 16 ) ) ) {
	const random = Uint8Array.from( bytes );
	random[ 6 ] = ( random[ 6 ] & 15 ) | 64;
	random[ 8 ] = ( random[ 8 ] & 63 ) | 128;
	const hex = Array.from( random, ( value ) => value.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	return [ hex.slice( 0, 8 ), hex.slice( 8, 12 ), hex.slice( 12, 16 ), hex.slice( 16, 20 ), hex.slice( 20 ) ].join( '-' );
}

export function needsItemId( itemId, clientId, items ) {
	if ( ! itemIdPattern.test( itemId ) ) {
		return true;
	}
	const owner = items.find( ( item ) => item.itemId === itemId );
	return Boolean( owner && owner.clientId !== clientId );
}
