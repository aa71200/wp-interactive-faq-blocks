import { itemIdPattern, makeItemId, needsItemId } from './identity';

test( 'item IDs use UUID v4 and existing IDs survive editing', () => {
	const itemId = makeItemId( new Uint8Array( 16 ) );
	expect( itemId ).toMatch( itemIdPattern );
	expect( needsItemId( itemId, 'first', [ { itemId, clientId: 'first' } ] ) ).toBe( false );
} );

test( 'a duplicated ID is repaired only for the later copy', () => {
	const itemId = makeItemId( new Uint8Array( 16 ) );
	const items = [ { itemId, clientId: 'first' }, { itemId, clientId: 'second' } ];
	expect( needsItemId( itemId, 'first', items ) ).toBe( false );
	expect( needsItemId( itemId, 'second', items ) ).toBe( true );
	expect( needsItemId( '', 'third', items ) ).toBe( true );
} );
