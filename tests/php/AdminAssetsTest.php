<?php
/**
 * Tests for the product edit screen script.
 *
 * @package FreeShippingExcluder
 */

use FreeShippingExcluder\Admin\Admin_Assets;

/**
 * @covers \FreeShippingExcluder\Admin\Admin_Assets
 */
class AdminAssetsTest extends FSE_Test_Case {

	const HANDLE = 'free-shipping-excluder-admin-virtual-product-edit';

	/**
	 * @var Admin_Assets
	 */
	private $assets;

	public function set_up(): void {
		parent::set_up();
		$this->assets = new Admin_Assets();
		wp_dequeue_script( self::HANDLE );
		wp_deregister_script( self::HANDLE );
	}

	public function tear_down(): void {
		$GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tear_down();
	}

	public function test_hook_is_registered(): void {
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts' ) );
	}

	/**
	 * @dataProvider product_screens
	 *
	 * @param string $hook Admin page hook.
	 */
	public function test_script_enqueued_on_product_edit_screens( string $hook ): void {
		$GLOBALS['post'] = get_post( $this->create_product( 10 )->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assets->enqueue_product_edit_scripts( $hook );

		$this->assertTrue( wp_script_is( self::HANDLE, 'enqueued' ) );
		$script = wp_scripts()->registered[ self::HANDLE ];
		$this->assertSame( array( 'jquery', 'wc-admin-meta-boxes' ), $script->deps );
		$this->assertStringEndsWith( '/free-shipping-excluder/assets/js/free-shipping-excluder-admin-virtual-product-edit.js', $script->src );
		$this->assertFileExists( dirname( __DIR__, 2 ) . '/assets/js/free-shipping-excluder-admin-virtual-product-edit.js' );
	}

	public function product_screens(): array {
		return array(
			'edit product' => array( 'post.php' ),
			'new product'  => array( 'post-new.php' ),
		);
	}

	public function test_script_not_enqueued_on_other_screens(): void {
		$GLOBALS['post'] = get_post( $this->create_product( 10 )->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assets->enqueue_product_edit_scripts( 'edit.php' );

		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ) );
	}

	public function test_script_not_enqueued_for_other_post_types(): void {
		$GLOBALS['post'] = self::factory()->post->create_and_get(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assets->enqueue_product_edit_scripts( 'post.php' );

		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ) );
	}

	public function test_script_not_enqueued_without_post(): void {
		$GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assets->enqueue_product_edit_scripts( 'post.php' );

		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ) );
	}
}
