<?php
/**
 * Tests for the product edit screen settings (exclude / disable checkboxes, Shipping tab).
 *
 * @package FreeShippingExcluder
 */

use FreeShippingExcluder\Admin\Product_Shipping_Settings;

/**
 * @covers \FreeShippingExcluder\Admin\Product_Shipping_Settings
 */
class ProductShippingSettingsTest extends FSE_Test_Case {

	/**
	 * @var Product_Shipping_Settings
	 */
	private $settings;

	public function set_up(): void {
		parent::set_up();
		$this->settings = new Product_Shipping_Settings();
		// Loads woocommerce_wp_checkbox() and friends.
		require_once WC()->plugin_path() . '/includes/admin/wc-meta-box-functions.php';
	}

	public function test_hooks_are_registered(): void {
		$this->assertNotFalse( has_action( 'woocommerce_product_options_shipping' ) );
		$this->assertNotFalse( has_action( 'woocommerce_process_product_meta' ) );
		$this->assertNotFalse( has_filter( 'woocommerce_product_data_tabs' ) );
	}

	/* ---------- Shipping tab for virtual products ---------- */

	public function test_shipping_tab_loses_hide_if_virtual_class(): void {
		$tabs = array(
			'general'  => array( 'class' => array( 'hide_if_grouped' ) ),
			'shipping' => array( 'class' => array( 'hide_if_virtual', 'hide_if_grouped', 'hide_if_external' ) ),
		);

		$result = $this->settings->enable_shipping_tab_for_virtual( $tabs );

		$this->assertNotContains( 'hide_if_virtual', $result['shipping']['class'] );
		$this->assertContains( 'hide_if_grouped', $result['shipping']['class'] );
		$this->assertContains( 'hide_if_external', $result['shipping']['class'] );
		$this->assertSame( $tabs['general'], $result['general'], 'Other tabs are untouched.' );
	}

	public function test_shipping_tab_without_class_key_is_handled(): void {
		$result = $this->settings->enable_shipping_tab_for_virtual( array( 'shipping' => array( 'label' => 'Shipping' ) ) );
		$this->assertSame( array(), $result['shipping']['class'] );
	}

	public function test_tabs_without_shipping_are_unchanged(): void {
		$tabs = array( 'general' => array( 'class' => array() ) );
		$this->assertSame( $tabs, $this->settings->enable_shipping_tab_for_virtual( $tabs ) );
	}

	public function test_real_woocommerce_tabs_show_shipping_for_virtual(): void {
		$tabs = apply_filters(
			'woocommerce_product_data_tabs',
			array(
				'shipping' => array(
					'label'  => 'Shipping',
					'target' => 'shipping_product_data',
					'class'  => array( 'hide_if_virtual', 'hide_if_grouped', 'hide_if_external' ),
				),
			)
		);
		$this->assertNotContains( 'hide_if_virtual', $tabs['shipping']['class'] );
	}

	/* ---------- Checkbox rendering ---------- */

	public function test_shipping_options_render_both_checkboxes(): void {
		$product = $this->create_product( 10, array( '_exclude_from_free_shipping' => 'yes' ) );
		$this->set_current_product( $product->get_id() );

		ob_start();
		$this->settings->add_exclude_from_free_shipping_field();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<input[^>]+id="_exclude_from_free_shipping"[^>]+checked/', $html, 'Exclude box reflects saved meta.' );
		$this->assertMatchesRegularExpression( '/<input[^>]+id="_disable_free_shipping"/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<input[^>]+id="_disable_free_shipping"[^>]+checked/', $html );
		$this->assertStringContainsString( 'Exclude cost from free shipping', $html );
		$this->assertStringContainsString( 'Disable free shipping if in cart', $html );
	}

	/* ---------- Saving ---------- */

	public function test_save_stores_yes_when_boxes_checked(): void {
		$product_id = $this->create_product( 10 )->get_id();
		$this->login_as( 'administrator' );
		$_POST = array(
			'woocommerce_meta_nonce'      => wp_create_nonce( 'woocommerce_save_data' ),
			'_exclude_from_free_shipping' => 'yes',
			'_disable_free_shipping'      => 'yes',
		);

		$this->settings->save_exclude_from_free_shipping_field( $product_id );

		$this->assertSame( 'yes', get_post_meta( $product_id, '_exclude_from_free_shipping', true ) );
		$this->assertSame( 'yes', get_post_meta( $product_id, '_disable_free_shipping', true ) );
	}

	public function test_save_stores_no_when_boxes_unchecked(): void {
		$product_id = $this->create_product(
			10,
			array(
				'_exclude_from_free_shipping' => 'yes',
				'_disable_free_shipping'      => 'yes',
			)
		)->get_id();
		$this->login_as( 'shop_manager' );
		$_POST = array( 'woocommerce_meta_nonce' => wp_create_nonce( 'woocommerce_save_data' ) );

		$this->settings->save_exclude_from_free_shipping_field( $product_id );

		$this->assertSame( 'no', get_post_meta( $product_id, '_exclude_from_free_shipping', true ) );
		$this->assertSame( 'no', get_post_meta( $product_id, '_disable_free_shipping', true ) );
	}

	public function test_save_via_woocommerce_process_product_meta_action(): void {
		$product_id = $this->create_product( 10 )->get_id();
		$this->login_as( 'administrator' );
		$_POST = array(
			'woocommerce_meta_nonce'      => wp_create_nonce( 'woocommerce_save_data' ),
			'_exclude_from_free_shipping' => 'yes',
		);

		// Only run this plugin's callback, not WooCommerce's full meta box save.
		global $wp_filter;
		$saved = $wp_filter['woocommerce_process_product_meta'] ?? null;
		remove_all_actions( 'woocommerce_process_product_meta' );
		add_action( 'woocommerce_process_product_meta', array( $this->settings, 'save_exclude_from_free_shipping_field' ) );
		do_action( 'woocommerce_process_product_meta', $product_id, get_post( $product_id ) );
		$wp_filter['woocommerce_process_product_meta'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertSame( 'yes', get_post_meta( $product_id, '_exclude_from_free_shipping', true ) );
		$this->assertSame( 'no', get_post_meta( $product_id, '_disable_free_shipping', true ) );
	}

	public function test_save_ignored_without_nonce(): void {
		$product_id = $this->create_product( 10 )->get_id();
		$this->login_as( 'administrator' );
		$_POST = array( '_exclude_from_free_shipping' => 'yes' );

		$this->settings->save_exclude_from_free_shipping_field( $product_id );

		$this->assertSame( '', get_post_meta( $product_id, '_exclude_from_free_shipping', true ) );
	}

	public function test_save_ignored_with_invalid_nonce(): void {
		$product_id = $this->create_product( 10 )->get_id();
		$this->login_as( 'administrator' );
		$_POST = array(
			'woocommerce_meta_nonce'      => 'not-a-nonce',
			'_exclude_from_free_shipping' => 'yes',
		);

		$this->settings->save_exclude_from_free_shipping_field( $product_id );

		$this->assertSame( '', get_post_meta( $product_id, '_exclude_from_free_shipping', true ) );
	}

	public function test_save_ignored_for_user_who_cannot_edit_product(): void {
		$product_id = $this->create_product( 10 )->get_id();
		$this->login_as( 'customer' );
		$_POST = array(
			'woocommerce_meta_nonce'      => wp_create_nonce( 'woocommerce_save_data' ),
			'_exclude_from_free_shipping' => 'yes',
		);

		$this->settings->save_exclude_from_free_shipping_field( $product_id );

		$this->assertSame( '', get_post_meta( $product_id, '_exclude_from_free_shipping', true ) );
	}

	/**
	 * Log in as a new user with the given role.
	 *
	 * @param string $role Role name.
	 */
	private function login_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Set up globals the way the product edit screen does.
	 *
	 * @param int $product_id Product ID.
	 */
	private function set_current_product( int $product_id ): void {
		global $post, $thepostid, $product_object;
		$post           = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$thepostid      = $product_id;
		$product_object = wc_get_product( $product_id );
	}
}
