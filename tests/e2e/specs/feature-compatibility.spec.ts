/**
 * WooCommerce must not flag the plugin as incompatible with enabled features such as HPOS.
 */
import { test, expect } from '@playwright/test';
import { ADMIN_STATE } from '../utils';

test.use( { storageState: ADMIN_STATE } );

test( 'plugin is not flagged as incompatible with HPOS', async ( { page } ) => {
	// Guard: the check below only means something while HPOS is enabled.
	await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=advanced&section=features' );
	await expect(
		page.locator( 'input[name="woocommerce_custom_orders_table_enabled"][value="yes"]' )
	).toBeChecked();

	await page.goto( '/wp-admin/plugins.php' );
	await expect( page.locator( 'tr[data-plugin^="free-shipping-excluder/"]' ).first() ).toBeVisible();

	await page.goto( '/wp-admin/plugins.php?plugin_status=incompatible_with_feature' );
	await expect( page.locator( '#the-list' ) ).toBeVisible();
	await expect( page.locator( 'tr[data-plugin^="free-shipping-excluder/"]' ) ).toHaveCount( 0 );

	await page.goto( '/wp-admin/edit.php' );
	await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
	await expect( page.getByText( /active plugins are incompatible with currently enabled/i ) ).toHaveCount( 0 );
} );
