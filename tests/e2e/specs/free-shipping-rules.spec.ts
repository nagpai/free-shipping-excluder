/**
 * Plugin rules checked through WooCommerce's Store API (the API the Cart and
 * Checkout blocks use). Store: Free shipping from $100, Flat rate $20.
 *
 * Seeded products: tee $60, tote $50, excluded $80 (product exclusion),
 * bulky $80 (excluded category), disabler $150 (disables free shipping),
 * voucher $90 (virtual, excluded).
 */
import { test, expect } from '@playwright/test';
import { StoreCart, seed } from '../utils';

const { products } = seed();

type Case = {
	title: string;
	items: Array< [ keyof typeof products, number? ] >;
	free: boolean;
};

const cases: Case[] = [
	{ title: 'below threshold ($60)', items: [ [ 'tee' ] ], free: false },
	{ title: 'over threshold ($110)', items: [ [ 'tee' ], [ 'tote' ] ], free: true },
	{ title: 'quantity reaches threshold (2 x $60)', items: [ [ 'tee', 2 ] ], free: true },
	{ title: 'excluded product does not count ($60 + $80 excluded)', items: [ [ 'tee' ], [ 'excluded' ] ], free: false },
	{ title: 'excluded product ignored when the rest qualifies', items: [ [ 'tee' ], [ 'tote' ], [ 'excluded' ] ], free: true },
	{ title: 'excluded-category product does not count', items: [ [ 'tee' ], [ 'bulky' ] ], free: false },
	{ title: 'excluded-category product ignored when the rest qualifies', items: [ [ 'tee' ], [ 'tote' ], [ 'bulky' ] ], free: true },
	{ title: 'disabling product alone ($150)', items: [ [ 'disabler' ] ], free: false },
	{ title: 'disabling product blocks an otherwise qualifying cart', items: [ [ 'tee' ], [ 'tote' ], [ 'disabler' ] ], free: false },
	{ title: 'excluded virtual voucher does not count', items: [ [ 'tee' ], [ 'voucher' ] ], free: false },
];

test.describe( 'Free shipping rules (Store API)', () => {
	for ( const { title, items, free } of cases ) {
		test( `${ free ? 'offers' : 'withholds' } free shipping: ${ title }`, async ( { request } ) => {
			const cart = new StoreCart( request );
			for ( const [ key, qty ] of items ) {
				await cart.add( products[ key ], qty ?? 1 );
			}

			const methods = await cart.shippingMethods();
			expect( methods ).toContain( 'flat_rate' );
			if ( free ) {
				expect( methods ).toContain( 'free_shipping' );
			} else {
				expect( methods ).not.toContain( 'free_shipping' );
			}
		} );
	}
} );
