import { beginVote, changeOpen, completeVote, expandVisible, focusTarget, isVisible, visibleItems } from './model';

const items = {
	refunds: { category: 'orders', text: 'How are returns handled? Get a FULL refund after approval.' },
	support: { category: 'help', text: 'Support is available for account questions.' },
	shipping: { category: 'orders', text: 'Shipping rates depend on destination.' },
};

const group = ( changes ) => ( { items, query: '', category: '', mode: 'single', open: [], ...changes } );

test( 'search matches question and answer words with the selected category', () => {
	expect( visibleItems( group( { query: 'RETURNS refund', category: 'orders' } ) ) ).toEqual( [ 'refunds' ] );
	expect( visibleItems( group( { query: 'refund', category: 'help' } ) ) ).toEqual( [] );
	expect( isVisible( group( { query: 'DESTINATION', category: 'orders' } ), 'shipping' ) ).toBe( true );
	expect( isVisible( group(), 'missing' ) ).toBe( false );
} );

test( 'search handles items without pre-populated text safely', () => {
	const sparse = {
		items: { plain: { category: 'orders' } },
		query: '',
		category: '',
		mode: 'single',
		open: [],
	};
	expect( visibleItems( sparse ) ).toEqual( [ 'plain' ] );
	expect( isVisible( { ...sparse, query: 'refund' }, 'plain' ) ).toBe( false );
} );

test( 'single-open replaces the current item and clicking again closes it', () => {
	expect( changeOpen( group( { open: [ 'refunds' ] } ), 'shipping' ) ).toEqual( [ 'shipping' ] );
	expect( changeOpen( group( { open: [ 'refunds' ] } ), 'refunds' ) ).toEqual( [] );
	expect( expandVisible( group() ) ).toEqual( [] );
} );

test( 'multi-open retains existing items and adds only visible matches in a bulk action', () => {
	const options = group( { mode: 'multi', open: [ 'support' ], category: 'orders' } );
	expect( expandVisible( options ) ).toEqual( [ 'support', 'refunds', 'shipping' ] );
	expect( changeOpen( options, 'shipping' ) ).toEqual( [ 'support', 'shipping' ] );
} );

test( 'keyboard focus wraps and uses the first or last visible item', () => {
	const keys = visibleItems( group( { category: 'orders' } ) );
	expect( focusTarget( keys, 'refunds', 'ArrowUp' ) ).toBe( 'shipping' );
	expect( focusTarget( keys, 'shipping', 'ArrowDown' ) ).toBe( 'refunds' );
	expect( focusTarget( keys, 'refunds', 'End' ) ).toBe( 'shipping' );
	expect( focusTarget( keys, 'shipping', 'Home' ) ).toBe( 'refunds' );
	expect( focusTarget( keys, 'shipping', 'Tab' ) ).toBeUndefined();
} );

test( 'optimistic voting blocks duplicates and permits a retry after rollback', () => {
	const pending = beginVote( null, 'yes' );
	expect( pending ).toMatchObject( { pending: true, choice: 'yes' } );
	expect( beginVote( pending, 'no' ) ).toBeNull();
	const error = completeVote( '', 'Try again' );
	expect( error ).toEqual( { pending: false, saved: false, choice: '', message: 'Try again' } );
	expect( beginVote( error, 'no' ).choice ).toBe( 'no' );
	const duplicate = completeVote( 'yes', 'Saved' );
	expect( beginVote( duplicate, 'no' ) ).toBeNull();
} );
