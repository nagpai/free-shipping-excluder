<?php
/**
 * Shared helpers for Free Shipping Excluder integration tests.
 *
 * @package FreeShippingExcluder
 */

/**
 * Base test case: a US store with one shipping zone that offers
 * "Free shipping" (min amount) and a $20 "Flat rate", like the Playground blueprint.
 */
abstract class FSE_Test_Case extends WP_UnitTestCase {

	/**
	 * Free shipping method instance ID in the test zone.
	 *
	 * @var int
	 */
	protected $free_shipping_instance_id;

	/**
	 * Flat rate method instance ID in the test zone.
	 *
	 * @var int
	 */
	protected $flat_rate_instance_id;

	public function set_up(): void {
		parent::set_up();

		update_option( 'woocommerce_default_country', 'US:CA' );
		update_option( 'woocommerce_allowed_countries', 'all' );
		update_option( 'woocommerce_ship_to_countries', '' );
		update_option( 'woocommerce_calc_taxes', 'no' );
		update_option( 'woocommerce_currency', 'USD' );
		update_option( 'woocommerce_shipping_cost_requires_address', 'no' );
		update_option( 'woocommerce_shipping_hide_rates_when_free', 'no' );

		$this->create_shipping_zone( '100' );

		wc_load_cart();
		WC()->cart->empty_cart();
		WC()->customer->set_shipping_location( 'US', 'CA', '94110', 'San Francisco' );
		WC()->customer->set_billing_location( 'US', 'CA', '94110', 'San Francisco' );
	}

	public function tear_down(): void {
		WC()->cart->empty_cart();
		$this->clear_shipping_cache();
		unset( $_POST, $_REQUEST['_wpnonce'] );
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Create a zone for US:CA with Free shipping (min amount) and a $20 Flat rate.
	 *
	 * @param string $min_amount Free shipping minimum ('' for no minimum).
	 */
	protected function create_shipping_zone( string $min_amount ): void {
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			WC_Shipping_Zones::delete_zone( $zone['id'] );
		}

		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'California' );
		$zone->set_zone_order( 0 );
		$zone->add_location( 'US:CA', 'state' );
		$zone->save();

		$this->free_shipping_instance_id = $zone->add_shipping_method( 'free_shipping' );
		$this->flat_rate_instance_id     = $zone->add_shipping_method( 'flat_rate' );

		$this->set_free_shipping_min_amount( $min_amount );
		update_option(
			'woocommerce_flat_rate_' . $this->flat_rate_instance_id . '_settings',
			array(
				'title'      => 'Flat rate',
				'tax_status' => 'none',
				'cost'       => '20',
			)
		);

		WC()->shipping()->load_shipping_methods();
		$this->clear_shipping_cache();
	}

	/**
	 * Update the free shipping minimum amount.
	 *
	 * @param string $min_amount Minimum order amount ('' for none).
	 */
	protected function set_free_shipping_min_amount( string $min_amount ): void {
		update_option(
			'woocommerce_free_shipping_' . $this->free_shipping_instance_id . '_settings',
			array(
				'title'            => 'Free shipping',
				'requires'         => '' === $min_amount ? '' : 'min_amount',
				'min_amount'       => $min_amount,
				'ignore_discounts' => 'no',
			)
		);
		$this->clear_shipping_cache();
	}

	/**
	 * Make WooCommerce recalculate rates instead of using its session cache.
	 */
	protected function clear_shipping_cache(): void {
		WC_Cache_Helper::get_transient_version( 'shipping', true );
		if ( WC()->session ) {
			foreach ( array_keys( WC()->session->get_session_data() ) as $key ) {
				if ( 0 === strpos( $key, 'shipping_for_package_' ) ) {
					WC()->session->__unset( $key );
				}
			}
		}
	}

	/**
	 * Create a simple product.
	 *
	 * @param float $price Regular price.
	 * @param array $meta  Product meta (e.g. _exclude_from_free_shipping => yes).
	 * @param int[] $cats  Product category IDs.
	 * @param bool  $virtual Whether the product is virtual.
	 */
	protected function create_product( float $price, array $meta = array(), array $cats = array(), bool $virtual = false ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Product ' . wp_generate_password( 6, false ) );
		$product->set_regular_price( (string) $price );
		$product->set_status( 'publish' );
		$product->set_virtual( $virtual );
		if ( $cats ) {
			$product->set_category_ids( $cats );
		}
		$product->save();

		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}

		return wc_get_product( $product->get_id() );
	}

	/**
	 * Create a product category.
	 *
	 * @param string|null $exclude Value for the exclude_from_free_shipping term meta, or null for none.
	 */
	protected function create_category( ?string $exclude = null ): int {
		$term = wp_insert_term( 'Category ' . wp_generate_password( 6, false ), 'product_cat' );
		$this->assertNotWPError( $term );
		if ( null !== $exclude ) {
			update_term_meta( $term['term_id'], 'exclude_from_free_shipping', $exclude );
		}
		return (int) $term['term_id'];
	}

	/**
	 * Add products to the cart.
	 *
	 * @param array<int, array{0: WC_Product, 1?: int}> $items Product and optional quantity.
	 */
	protected function fill_cart( array $items ): void {
		foreach ( $items as $item ) {
			$product = $item[0];
			$qty     = $item[1] ?? 1;
			if ( $product->is_type( 'variation' ) ) {
				WC()->cart->add_to_cart( $product->get_parent_id(), $qty, $product->get_id(), $product->get_variation_attributes() );
			} else {
				WC()->cart->add_to_cart( $product->get_id(), $qty );
			}
		}
	}

	/**
	 * Recalculate the cart and return the shipping method IDs offered for the first package.
	 *
	 * @return string[] e.g. [ 'free_shipping', 'flat_rate' ].
	 */
	protected function get_available_method_ids(): array {
		$this->clear_shipping_cache();
		WC()->cart->calculate_totals();

		$packages = WC()->shipping()->get_packages();
		$this->assertNotEmpty( $packages, 'Expected at least one shipping package.' );

		return array_values(
			array_map(
				static function ( WC_Shipping_Rate $rate ) {
					return $rate->get_method_id();
				},
				$packages[0]['rates']
			)
		);
	}

	/**
	 * Assert free shipping is offered alongside flat rate.
	 *
	 * @param string $message Failure message.
	 */
	protected function assertFreeShippingOffered( string $message = '' ): void {
		$methods = $this->get_available_method_ids();
		$this->assertContains( 'free_shipping', $methods, $message ?: 'Free shipping should be offered.' );
		$this->assertContains( 'flat_rate', $methods, 'Flat rate should always be offered.' );
	}

	/**
	 * Assert free shipping is not offered but flat rate still is.
	 *
	 * @param string $message Failure message.
	 */
	protected function assertFreeShippingNotOffered( string $message = '' ): void {
		$methods = $this->get_available_method_ids();
		$this->assertNotContains( 'free_shipping', $methods, $message ?: 'Free shipping should not be offered.' );
		$this->assertContains( 'flat_rate', $methods, 'Flat rate should always be offered.' );
	}
}
