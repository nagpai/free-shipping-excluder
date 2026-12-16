import { expect, type APIRequestContext, type Page } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

export const ADMIN_STATE = path.join( __dirname, '.auth', 'admin.json' );

type Seed = {
	products: Record<
		'tee' | 'tote' | 'excluded' | 'bulky' | 'disabler' | 'voucher',
		number
	>;
	bulkyCategory: number;
};

/** Product IDs written by tests/e2e/fixtures/seed.php. */
export function seed(): Seed {
	return JSON.parse(
		fs.readFileSync( path.join( __dirname, '.state', 'products.json' ), 'utf8' )
	);
}

/** Thin Store API client that shares cookies (cart session) with a page. */
export class StoreCart {
	private nonce = '';

	constructor( private request: APIRequestContext ) {}

	private async call( method: 'GET' | 'POST', route: string, data?: object ) {
		const response = await this.request.fetch( `/wp-json/wc/store/v1/${ route }`, {
			method,
			data,
			headers: this.nonce ? { Nonce: this.nonce } : {},
		} );
		expect( response.ok(), `${ method } ${ route }: ${ await response.text() }` ).toBeTruthy();
		this.nonce = response.headers().nonce || this.nonce;
		return response.json();
	}

	async get() {
		return this.call( 'GET', 'cart' );
	}

	async add( id: number, quantity = 1 ) {
		if ( ! this.nonce ) {
			await this.get();
		}
		return this.call( 'POST', 'cart/add-item', { id, quantity } );
	}

	async clear() {
		if ( ! this.nonce ) {
			await this.get();
		}
		return this.call( 'POST', 'cart/items', undefined ).catch( async () => {
			// Fallback for Store API versions without bulk delete.
			const cart = await this.get();
			for ( const item of cart.items ) {
				await this.call( 'POST', 'cart/remove-item', { key: item.key } );
			}
		} );
	}

	/** Shipping method IDs offered for the first package, e.g. ['free_shipping', 'flat_rate']. */
	async shippingMethods(): Promise< string[] > {
		const cart = await this.get();
		return ( cart.shipping_rates?.[ 0 ]?.shipping_rates ?? [] ).map(
			( rate: { method_id: string } ) => rate.method_id
		);
	}
}

/** Adds a product to the cart from its single product page, like a shopper would. */
export async function addToCartFromProductPage( page: Page, slug: string ) {
	await page.goto( `/product/${ slug }/` );
	await page.getByRole( 'button', { name: /add to cart/i } ).first().click();
	await expect(
		page.getByRole( 'alert' ).or( page.locator( '.woocommerce-message, .wc-block-components-notice-banner' ) ).first()
	).toContainText( /added to your cart/i );
}

/** Fills the block checkout with a California address. */
export async function fillCheckoutAddress( page: Page ) {
	await page.getByLabel( 'Email address' ).fill( 'shopper@example.com' );
	const shipping = page.locator( '#shipping-fields, .wc-block-checkout__shipping-fields' ).first();
	await shipping.getByLabel( 'First name' ).fill( 'Sam' );
	await shipping.getByLabel( 'Last name' ).fill( 'Shopper' );
	await shipping.getByLabel( 'Address', { exact: true } ).fill( '1 Market St' );
	await shipping.getByLabel( 'City' ).fill( 'San Francisco' );
	await shipping.getByLabel( 'ZIP Code' ).fill( '94110' );
	await shipping.getByLabel( 'ZIP Code' ).blur();
}
