<?php
/**
 * Seeds the E2E store. Run with: wp eval-file tests/e2e/fixtures/seed.php
 *
 * Store: US / California, USD, no taxes, guest checkout, Cash on delivery.
 * Shipping zone "California": Free shipping (min $100) + Flat rate ($20).
 * Writes product IDs to tests/e2e/.state/products.json for the Playwright tests.
 *
 * @package FreeShippingExcluder
 */

defined( 'ABSPATH' ) || exit;

// Store settings.
$options = array(
	'woocommerce_store_address'                  => '1 Market St',
	'woocommerce_store_city'                     => 'San Francisco',
	'woocommerce_default_country'                => 'US:CA',
	'woocommerce_store_postcode'                 => '94110',
	'woocommerce_allowed_countries'              => 'all',
	'woocommerce_ship_to_countries'              => '',
	'woocommerce_default_customer_address'       => 'base',
	'woocommerce_calc_taxes'                     => 'no',
	'woocommerce_currency'                       => 'USD',
	'woocommerce_enable_guest_checkout'          => 'yes',
	'woocommerce_enable_checkout_login_reminder' => 'no',
	'woocommerce_enable_signup_and_login_from_checkout' => 'no',
	'woocommerce_shipping_cost_requires_address' => 'no',
	'woocommerce_shipping_hide_rates_when_free'  => 'no',
	'woocommerce_ship_to_destination'            => 'billing',
	'woocommerce_coming_soon'                    => 'no',
	'woocommerce_store_pages_only'               => 'no',
	'woocommerce_onboarding_profile'             => array( 'skipped' => true ),
	'woocommerce_task_list_hidden'               => 'yes',
	'woocommerce_show_marketplace_suggestions'   => 'no',
	'woocommerce_allow_tracking'                 => 'no',
	'woocommerce_cod_settings'                   => array(
		'enabled'            => 'yes',
		'title'              => 'Cash on delivery',
		'description'        => 'Pay with cash upon delivery.',
		'instructions'       => '',
		'enable_for_methods' => array(),
		'enable_for_virtual' => 'yes',
	),
);
foreach ( $options as $name => $value ) {
	update_option( $name, $value );
}
delete_transient( '_wc_activation_redirect' );

// Make sure shop/cart/checkout/my-account pages exist.
WC_Install::create_pages();

// Shipping zone: California with Free shipping (min $100) and Flat rate ($20).
foreach ( WC_Shipping_Zones::get_zones() as $existing_zone ) {
	WC_Shipping_Zones::delete_zone( $existing_zone['id'] );
}
$zone = new WC_Shipping_Zone();
$zone->set_zone_name( 'California' );
$zone->set_zone_order( 0 );
$zone->add_location( 'US:CA', 'state' );
$zone->save();

$free_id = $zone->add_shipping_method( 'free_shipping' );
update_option(
	"woocommerce_free_shipping_{$free_id}_settings",
	array(
		'title'            => 'Free shipping',
		'requires'         => 'min_amount',
		'min_amount'       => '100',
		'ignore_discounts' => 'no',
	)
);
$flat_id = $zone->add_shipping_method( 'flat_rate' );
update_option(
	"woocommerce_flat_rate_{$flat_id}_settings",
	array(
		'title'      => 'Flat rate',
		'tax_status' => 'none',
		'cost'       => '20',
	)
);

// Category excluded from free shipping.
$bulky = wp_insert_term( 'Bulky items', 'product_cat', array( 'slug' => 'fse-bulky-items' ) );
if ( is_wp_error( $bulky ) ) {
	$bulky = array( 'term_id' => (int) $bulky->get_error_data( 'term_exists' ) );
}
update_term_meta( $bulky['term_id'], 'exclude_from_free_shipping', 'yes' );

$fse_create_product = static function ( string $key, string $name, string $price, array $args = array() ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_slug( 'fse-' . $key );
	$product->set_sku( 'FSE-' . strtoupper( $key ) );
	$product->set_regular_price( $price );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'visible' );
	$product->set_virtual( ! empty( $args['virtual'] ) );
	if ( ! empty( $args['cats'] ) ) {
		$product->set_category_ids( $args['cats'] );
	}
	$product->save();
	foreach ( $args['meta'] ?? array() as $meta_key => $meta_value ) {
		update_post_meta( $product->get_id(), $meta_key, $meta_value );
	}
	return $product->get_id();
};

$products = array(
	'tee'      => $fse_create_product( 'tee', 'Everyday Tee', '60' ),
	'tote'     => $fse_create_product( 'tote', 'Canvas Tote', '50' ),
	'excluded' => $fse_create_product( 'excluded', 'Engraving Service', '80', array( 'meta' => array( '_exclude_from_free_shipping' => 'yes' ) ) ),
	'bulky'    => $fse_create_product( 'bulky', 'Bulky Rug', '80', array( 'cats' => array( $bulky['term_id'] ) ) ),
	'disabler' => $fse_create_product( 'disabler', 'Pallet Delivery Item', '150', array( 'meta' => array( '_disable_free_shipping' => 'yes' ) ) ),
	'voucher'  => $fse_create_product(
		'voucher',
		'Gift Voucher',
		'90',
		array(
			'virtual' => true,
			'meta'    => array( '_exclude_from_free_shipping' => 'yes' ),
		)
	),
);

$state_dir = dirname( __DIR__ ) . '/.state';
wp_mkdir_p( $state_dir );
file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	$state_dir . '/products.json',
	wp_json_encode(
		array(
			'products'      => $products,
			'bulkyCategory' => (int) $bulky['term_id'],
		),
		JSON_PRETTY_PRINT
	)
);

WP_CLI::success( 'Seeded store: ' . wp_json_encode( $products ) );
