/**
 * Critical WooCommerce shopper flows with the plugin active:
 * product page -> add to cart -> cart -> checkout -> place order (Cash on delivery).
 */
import { test, expect, type Page } from '@playwright/test';
import { addToCartFromProductPage, fillCheckoutAddress } from '../utils';

async function goToCheckoutFromCart( page: Page, expectedItems: string[] ) {
	await page.goto( '/cart/' );
	for ( const name of expectedItems ) {
		await expect( page.getByRole( 'link', { name, exact: true } ).first() ).toBeVisible();
	}
	await page.getByRole( 'link', { name: /proceed to checkout/i } ).first().click();
	await page.waitForURL( /\/checkout\/?$/ );
}

function shippingOption( page: Page, label: RegExp ) {
	return page.locator( '.wc-block-components-shipping-rates-control' ).getByRole( 'radio', { name: label } );
}

/** Places the order and checks the order-received page's shipping line and total. */
async function placeOrder( page: Page, expected: { shipping: string | RegExp; total: string } ) {
	await page.getByRole( 'button', { name: /place order/i } ).click();
	await page.waitForURL( /order-received/, { timeout: 30_000 } );
	await expect( page.getByText( /thank you.*order has been received/i ).first() ).toBeVisible();
	await expect( page.getByRole( 'row', { name: /^Shipping:/ } ) ).toContainText( expected.shipping );
	await expect( page.getByRole( 'row', { name: /^Total:/ } ) ).toContainText( expected.total );
}

test.describe( 'Shopper flows', () => {
	test( 'order qualifies for free shipping and is placed with it', async ( { page } ) => {
		await addToCartFromProductPage( page, 'fse-tee' );
		await addToCartFromProductPage( page, 'fse-tote' );
		await goToCheckoutFromCart( page, [ 'Everyday Tee', 'Canvas Tote' ] );

		await fillCheckoutAddress( page );
		await expect( shippingOption( page, /free shipping/i ) ).toBeVisible();
		await expect( shippingOption( page, /flat rate/i ) ).toBeVisible();
		await shippingOption( page, /free shipping/i ).check();

		await placeOrder( page, { shipping: /free shipping/i, total: '$110.00' } );
	} );

	test( 'order below threshold pays flat rate', async ( { page } ) => {
		await addToCartFromProductPage( page, 'fse-tee' );
		await goToCheckoutFromCart( page, [ 'Everyday Tee' ] );

		await fillCheckoutAddress( page );
		await expect( shippingOption( page, /flat rate/i ) ).toBeVisible();
		await expect( shippingOption( page, /free shipping/i ) ).toHaveCount( 0 );

		await placeOrder( page, { shipping: '$20.00', total: '$80.00' } );
	} );

	test( 'excluded product does not unlock free shipping at checkout', async ( { page } ) => {
		await addToCartFromProductPage( page, 'fse-tee' );
		await addToCartFromProductPage( page, 'fse-excluded' );
		await goToCheckoutFromCart( page, [ 'Everyday Tee', 'Engraving Service' ] );

		await fillCheckoutAddress( page );
		await expect( shippingOption( page, /flat rate/i ) ).toBeVisible();
		await expect( shippingOption( page, /free shipping/i ) ).toHaveCount( 0 );

		await placeOrder( page, { shipping: '$20.00', total: '$160.00' } );
	} );

	test( 'disabling product removes free shipping at checkout', async ( { page } ) => {
		await addToCartFromProductPage( page, 'fse-tee' );
		await addToCartFromProductPage( page, 'fse-tote' );
		await addToCartFromProductPage( page, 'fse-disabler' );
		await goToCheckoutFromCart( page, [ 'Everyday Tee', 'Canvas Tote', 'Pallet Delivery Item' ] );

		await fillCheckoutAddress( page );
		await expect( shippingOption( page, /flat rate/i ) ).toBeVisible();
		await expect( shippingOption( page, /free shipping/i ) ).toHaveCount( 0 );

		await placeOrder( page, { shipping: '$20.00', total: '$280.00' } );
	} );

	test( 'removing the disabling product in the cart restores free shipping', async ( { page } ) => {
		await addToCartFromProductPage( page, 'fse-tee' );
		await addToCartFromProductPage( page, 'fse-tote' );
		await addToCartFromProductPage( page, 'fse-disabler' );

		await page.goto( '/cart/' );
		const row = page.locator( '.wc-block-cart-items__row' ).filter( { hasText: 'Pallet Delivery Item' } );
		await row.getByRole( 'button', { name: /remove/i } ).click();
		await expect( row ).toHaveCount( 0 );

		await page.getByRole( 'link', { name: /proceed to checkout/i } ).first().click();
		await page.waitForURL( /\/checkout\/?$/ );
		await fillCheckoutAddress( page );
		await expect( shippingOption( page, /free shipping/i ) ).toBeVisible();
	} );
} );
