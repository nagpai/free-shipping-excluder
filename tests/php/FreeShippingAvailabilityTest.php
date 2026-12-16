<?php
/**
 * Integration tests for the free shipping availability filter, run through
 * WooCommerce's real cart and shipping rate calculation.
 *
 * @package FreeShippingExcluder
 */

/**
 * @covers \FreeShippingExcluder\Free_Shipping_Excluder
 */
class FreeShippingAvailabilityTest extends FSE_Test_Case {

	public function test_filter_is_registered(): void {
		$this->assertNotFalse( has_filter( 'woocommerce_shipping_free_shipping_is_available' ) );
	}

	/* ---------- Threshold without any exclusions ---------- */

	public function test_free_shipping_offered_when_cart_exceeds_threshold(): void {
		$this->fill_cart( array( array( $this->create_product( 60 ) ), array( $this->create_product( 50 ) ) ) );
		$this->assertFreeShippingOffered();
	}

	public function test_free_shipping_offered_when_cart_equals_threshold(): void {
		$this->fill_cart( array( array( $this->create_product( 100 ) ) ) );
		$this->assertFreeShippingOffered( 'A cart exactly at the minimum qualifies.' );
	}

	public function test_free_shipping_not_offered_below_threshold(): void {
		$this->fill_cart( array( array( $this->create_product( 99.99 ) ) ) );
		$this->assertFreeShippingNotOffered();
	}

	public function test_quantity_counts_towards_threshold(): void {
		$this->fill_cart( array( array( $this->create_product( 40 ), 3 ) ) );
		$this->assertFreeShippingOffered( '3 x $40 = $120 should qualify.' );
	}

	public function test_cart_total_updates_when_quantity_changes(): void {
		$product = $this->create_product( 40 );
		$this->fill_cart( array( array( $product, 3 ) ) );
		$this->assertFreeShippingOffered();

		$key = array_key_first( WC()->cart->get_cart() );
		WC()->cart->set_quantity( $key, 2 );
		$this->assertFreeShippingNotOffered( '2 x $40 = $80 should no longer qualify.' );
	}

	public function test_no_minimum_amount_makes_free_shipping_available(): void {
		$this->set_free_shipping_min_amount( '' );
		$this->fill_cart( array( array( $this->create_product( 5 ) ) ) );
		$this->assertFreeShippingOffered();
	}

	public function test_threshold_change_is_respected(): void {
		$this->set_free_shipping_min_amount( '200' );
		$this->fill_cart( array( array( $this->create_product( 150 ) ) ) );
		$this->assertFreeShippingNotOffered();

		$this->set_free_shipping_min_amount( '150' );
		$this->assertFreeShippingOffered();
	}

	/* ---------- Product-level exclusion (_exclude_from_free_shipping) ---------- */

	public function test_excluded_product_does_not_count_towards_threshold(): void {
		$this->fill_cart(
			array(
				array( $this->create_product( 60 ) ),
				array( $this->create_product( 80, array( '_exclude_from_free_shipping' => 'yes' ) ) ),
			)
		);
		$this->assertFreeShippingNotOffered( 'Only $60 of the $140 cart is eligible.' );
	}

	public function test_excluded_product_does_not_block_free_shipping_when_rest_qualifies(): void {
		$this->fill_cart(
			array(
				array( $this->create_product( 60 ) ),
				array( $this->create_product( 50 ) ),
				array( $this->create_product( 80, array( '_exclude_from_free_shipping' => 'yes' ) ) ),
			)
		);
		$this->assertFreeShippingOffered( '$110 is eligible, the excluded $80 is ignored.' );
	}

	public function test_cart_of_only_excluded_products_gets_no_free_shipping(): void {
		$this->fill_cart( array( array( $this->create_product( 500, array( '_exclude_from_free_shipping' => 'yes' ) ) ) ) );
		$this->assertFreeShippingNotOffered();
	}

	public function test_exclusion_meta_set_to_no_counts_normally(): void {
		$this->fill_cart( array( array( $this->create_product( 120, array( '_exclude_from_free_shipping' => 'no' ) ) ) ) );
		$this->assertFreeShippingOffered();
	}

	public function test_excluded_virtual_product_does_not_count(): void {
		$this->fill_cart(
			array(
				array( $this->create_product( 30 ) ),
				array( $this->create_product( 90, array( '_exclude_from_free_shipping' => 'yes' ), array(), true ) ),
			)
		);
		$this->assertFreeShippingNotOffered( 'An excluded virtual product (e.g. gift card) must not unlock free shipping.' );
	}

	public function test_non_excluded_virtual_product_counts_towards_threshold(): void {
		// Current behaviour: the whole cart is summed, including virtual items.
		$this->fill_cart(
			array(
				array( $this->create_product( 30 ) ),
				array( $this->create_product( 90, array(), array(), true ) ),
			)
		);
		$this->assertFreeShippingOffered();
	}

	public function test_exclusion_on_variable_parent_applies_to_its_variations(): void {
		$variation = $this->create_variation( 120, array( '_exclude_from_free_shipping' => 'yes' ) );
		$this->fill_cart( array( array( $variation ) ) );
		$this->assertFreeShippingNotOffered( 'Exclusion is read from the parent product of a variation.' );
	}

	public function test_variation_of_regular_variable_product_counts(): void {
		$variation = $this->create_variation( 120 );
		$this->fill_cart( array( array( $variation ) ) );
		$this->assertFreeShippingOffered();
	}

	/* ---------- Category-level exclusion (term meta exclude_from_free_shipping) ---------- */

	public function test_product_in_excluded_category_does_not_count(): void {
		$cat = $this->create_category( 'yes' );
		$this->fill_cart(
			array(
				array( $this->create_product( 60 ) ),
				array( $this->create_product( 80, array(), array( $cat ) ) ),
			)
		);
		$this->assertFreeShippingNotOffered();
	}

	public function test_product_in_excluded_category_ignored_when_rest_qualifies(): void {
		$cat = $this->create_category( 'yes' );
		$this->fill_cart(
			array(
				array( $this->create_product( 100 ) ),
				array( $this->create_product( 80, array(), array( $cat ) ) ),
			)
		);
		$this->assertFreeShippingOffered();
	}

	public function test_product_in_category_with_exclusion_off_counts(): void {
		$cat = $this->create_category( 'no' );
		$this->fill_cart( array( array( $this->create_product( 120, array(), array( $cat ) ) ) ) );
		$this->assertFreeShippingOffered();
	}

	public function test_product_in_category_without_meta_counts(): void {
		$cat = $this->create_category();
		$this->fill_cart( array( array( $this->create_product( 120, array(), array( $cat ) ) ) ) );
		$this->assertFreeShippingOffered();
	}

	public function test_one_excluded_category_among_several_excludes_product(): void {
		$normal   = $this->create_category();
		$excluded = $this->create_category( 'yes' );
		$this->fill_cart( array( array( $this->create_product( 120, array(), array( $normal, $excluded ) ) ) ) );
		$this->assertFreeShippingNotOffered();
	}

	public function test_excluding_category_later_affects_existing_cart(): void {
		$cat = $this->create_category();
		$this->fill_cart( array( array( $this->create_product( 120, array(), array( $cat ) ) ) ) );
		$this->assertFreeShippingOffered();

		update_term_meta( $cat, 'exclude_from_free_shipping', 'yes' );
		$this->assertFreeShippingNotOffered();
	}

	/* ---------- Disable free shipping if in cart (_disable_free_shipping) ---------- */

	public function test_disabling_product_alone_blocks_free_shipping(): void {
		$this->fill_cart( array( array( $this->create_product( 150, array( '_disable_free_shipping' => 'yes' ) ) ) ) );
		$this->assertFreeShippingNotOffered();
	}

	public function test_disabling_product_blocks_free_shipping_for_whole_cart(): void {
		$this->fill_cart(
			array(
				array( $this->create_product( 200 ) ),
				array( $this->create_product( 10, array( '_disable_free_shipping' => 'yes' ) ) ),
			)
		);
		$this->assertFreeShippingNotOffered( 'Any disabling product removes free shipping, whatever the total.' );
	}

	public function test_disabling_product_blocks_free_shipping_even_without_minimum(): void {
		$this->set_free_shipping_min_amount( '' );
		$this->fill_cart( array( array( $this->create_product( 10, array( '_disable_free_shipping' => 'yes' ) ) ) ) );
		$this->assertFreeShippingNotOffered();
	}

	public function test_disable_meta_set_to_no_has_no_effect(): void {
		$this->fill_cart( array( array( $this->create_product( 150, array( '_disable_free_shipping' => 'no' ) ) ) ) );
		$this->assertFreeShippingOffered();
	}

	public function test_removing_disabling_product_restores_free_shipping(): void {
		$disabler = $this->create_product( 10, array( '_disable_free_shipping' => 'yes' ) );
		$this->fill_cart( array( array( $this->create_product( 150 ) ), array( $disabler ) ) );
		$this->assertFreeShippingNotOffered();

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( $item['product_id'] === $disabler->get_id() ) {
				WC()->cart->remove_cart_item( $key );
			}
		}
		$this->assertFreeShippingOffered();
	}

	/* ---------- Combined ---------- */

	public function test_all_rules_combined(): void {
		$cat = $this->create_category( 'yes' );
		$this->fill_cart(
			array(
				array( $this->create_product( 70 ) ),
				array( $this->create_product( 40, array( '_exclude_from_free_shipping' => 'yes' ) ) ),
				array( $this->create_product( 40, array(), array( $cat ) ) ),
			)
		);
		$this->assertFreeShippingNotOffered( 'Only $70 is eligible.' );

		$this->fill_cart( array( array( $this->create_product( 30 ) ) ) );
		$this->assertFreeShippingOffered( '$100 eligible now.' );

		$this->fill_cart( array( array( $this->create_product( 1, array( '_disable_free_shipping' => 'yes' ) ) ) ) );
		$this->assertFreeShippingNotOffered( 'Disabling product wins.' );
	}

	/* ---------- Direct filter callback ---------- */

	public function test_callback_returns_bool_compared_with_method_min_amount(): void {
		$this->fill_cart( array( array( $this->create_product( 60 ) ) ) );
		WC()->cart->calculate_totals();

		$method  = new WC_Shipping_Free_Shipping( $this->free_shipping_instance_id );
		$package = array( 'contents' => WC()->cart->get_cart() );

		$this->assertFalse( apply_filters( 'woocommerce_shipping_free_shipping_is_available', true, $package, $method ) );

		$this->set_free_shipping_min_amount( '50' );
		$method = new WC_Shipping_Free_Shipping( $this->free_shipping_instance_id );
		$this->assertTrue( apply_filters( 'woocommerce_shipping_free_shipping_is_available', true, $package, $method ) );
	}

	/**
	 * Create a variable product with one variation.
	 *
	 * @param float $price Variation price.
	 * @param array $parent_meta Meta for the parent product.
	 */
	private function create_variation( float $price, array $parent_meta = array() ): WC_Product_Variation {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'size' );
		$attribute->set_options( array( 'large' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Variable ' . wp_generate_password( 6, false ) );
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'large' ) );
		$variation->set_regular_price( (string) $price );
		$variation->set_status( 'publish' );
		$variation->save();

		WC_Product_Variable::sync( $parent->get_id() );

		foreach ( $parent_meta as $key => $value ) {
			update_post_meta( $parent->get_id(), $key, $value );
		}

		return wc_get_product( $variation->get_id() );
	}
}
