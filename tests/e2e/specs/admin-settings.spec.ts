/**
 * Admin flows: the plugin's settings are saved from the real WooCommerce
 * screens and change what a shopper is offered.
 */
import { test, expect, request as pwRequest, type Page } from '@playwright/test';
import { ADMIN_STATE, StoreCart, seed } from '../utils';

test.use( { storageState: ADMIN_STATE } );

/** Shipping methods a brand-new guest sees for a cart holding these products. */
async function guestMethodsFor( productIds: number | number[], baseURL: string ) {
	// Explicitly empty storage state: never reuse the admin's cookies (or cart).
	const guest = await pwRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	const cart = new StoreCart( guest );
	for ( const id of ( [] as number[] ).concat( productIds ) ) {
		await cart.add( id );
	}
	const methods = await cart.shippingMethods();
	await guest.dispose();
	return methods;
}

/** Creates and publishes a simple $120 product, letting `configure` tick boxes first. */
async function publishProduct( page: Page, name: string, configure: ( page: Page ) => Promise< void > ) {
	await page.goto( '/wp-admin/post-new.php?post_type=product' );
	await page.locator( '#title' ).fill( name );
	await page.locator( '#_regular_price' ).fill( '120' );
	await configure( page );
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#message.updated' ) ).toContainText( /product published/i );
	return Number( new URL( page.url() ).searchParams.get( 'post' ) );
}

async function openShippingTab( page: Page ) {
	await page.locator( '.product_data_tabs li.shipping_options a' ).click();
	await expect( page.locator( '#shipping_product_data' ) ).toBeVisible();
}

const checkboxes = [
	{ id: '_exclude_from_free_shipping', label: 'Exclude cost from free shipping' },
	{ id: '_disable_free_shipping', label: 'Disable free shipping if in cart' },
];

test.describe( 'Product settings', () => {
	for ( const { id, label } of checkboxes ) {
		test( `"${ label }" saves and controls free shipping`, async ( { page, baseURL } ) => {
			const productId = await publishProduct( page, `E2E ${ label }`, async ( p ) => {
				await openShippingTab( p );
				await p.locator( `#${ id }` ).check();
			} );

			// Saved and re-rendered as checked.
			await openShippingTab( page );
			await expect( page.locator( `#${ id }` ) ).toBeChecked();
			expect( await guestMethodsFor( productId, baseURL! ) ).not.toContain( 'free_shipping' );

			// Untick and update: the $120 product qualifies again.
			await page.locator( `#${ id }` ).uncheck();
			await page.locator( '#publish' ).click();
			await expect( page.locator( '#message.updated' ) ).toContainText( /product updated/i );
			await openShippingTab( page );
			await expect( page.locator( `#${ id }` ) ).not.toBeChecked();
			expect( await guestMethodsFor( productId, baseURL! ) ).toContain( 'free_shipping' );
		} );
	}
} );

test.describe( 'Virtual products', () => {
	test( 'Shipping tab stays visible and only shows the plugin options', async ( { page } ) => {
		await page.goto( '/wp-admin/post-new.php?post_type=product' );
		const shippingTab = page.locator( '.product_data_tabs li.shipping_options' );

		await openShippingTab( page );
		await expect( page.locator( '#_weight' ) ).toBeVisible();

		await page.locator( '#_virtual' ).check();
		await expect( shippingTab ).toBeVisible();
		await openShippingTab( page );
		await expect( page.locator( '#_exclude_from_free_shipping' ) ).toBeVisible();
		await expect( page.locator( '#_disable_free_shipping' ) ).toBeVisible();
		await expect( page.locator( '#_weight' ) ).toHaveCount( 0 );
		await expect( page.locator( '#product_length' ) ).toHaveCount( 0 );
		await expect( page.locator( '#shipping_product_data .shipping_class_field' ) ).toHaveCount( 0 );

		// Unticking Virtual brings the regular shipping fields back.
		await page.locator( '#_virtual' ).uncheck();
		await openShippingTab( page );
		await expect( page.locator( '#_weight' ) ).toBeVisible();
		await expect( page.locator( '#shipping_product_data .shipping_class_field' ) ).toHaveCount( 1 );
		await expect( page.locator( '#_exclude_from_free_shipping' ) ).toBeVisible();
	} );

	test( 'excluded virtual product is saved with the exclusion', async ( { page, baseURL } ) => {
		const productId = await publishProduct( page, 'E2E Virtual voucher', async ( p ) => {
			await p.locator( '#_virtual' ).check();
			await openShippingTab( p );
			await p.locator( '#_exclude_from_free_shipping' ).check();
		} );

		await openShippingTab( page );
		await expect( page.locator( '#_exclude_from_free_shipping' ) ).toBeChecked();

		// $120 voucher (excluded) + $60 tee: only $60 counts, so no free shipping.
		const methods = await guestMethodsFor( [ productId, seed().products.tee ], baseURL! );
		expect( methods ).toContain( 'flat_rate' );
		expect( methods ).not.toContain( 'free_shipping' );
	} );
} );

test.describe( 'Category settings', () => {
	test( 'category exclusion saves and controls free shipping', async ( { page, baseURL } ) => {
		const name = `E2E Oversized ${ Date.now() }`;

		// Add a category with the box ticked.
		await page.goto( '/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product' );
		await page.locator( '#tag-name' ).fill( name );
		await page.locator( '#exclude_from_free_shipping' ).check();
		await page.locator( '#submit' ).click();
		const row = page.locator( '#the-list tr' ).filter( { hasText: name } );
		await expect( row ).toBeVisible();

		// A $120 product in that category does not unlock free shipping.
		const productId = await publishProduct( page, `E2E product in ${ name }`, async ( p ) => {
			await p.locator( '#product_catchecklist label' ).filter( { hasText: name } ).locator( 'input' ).check();
		} );
		expect( await guestMethodsFor( productId, baseURL! ) ).not.toContain( 'free_shipping' );

		// Edit screen shows the saved value; untick it and update.
		await page.goto( '/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product' );
		await page.locator( '#the-list tr' ).filter( { hasText: name } ).getByRole( 'link', { name, exact: true } ).click();
		const box = page.locator( '#exclude_from_free_shipping' );
		await expect( box ).toBeChecked();
		await box.uncheck();
		await page.getByRole( 'button', { name: 'Update' } ).click();
		await expect( page.locator( '#message' ) ).toContainText( /updated/i );
		await page.reload();
		await expect( page.locator( '#exclude_from_free_shipping' ) ).not.toBeChecked();

		expect( await guestMethodsFor( productId, baseURL! ) ).toContain( 'free_shipping' );
	} );
} );
