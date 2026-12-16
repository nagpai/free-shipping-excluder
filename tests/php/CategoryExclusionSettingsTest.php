<?php
/**
 * Tests for the product category "Exclude from free shipping" setting.
 *
 * @package FreeShippingExcluder
 */

use FreeShippingExcluder\Admin\Category_Exclusion_Settings;

/**
 * @covers \FreeShippingExcluder\Admin\Category_Exclusion_Settings
 */
class CategoryExclusionSettingsTest extends FSE_Test_Case {

	/**
	 * @var Category_Exclusion_Settings
	 */
	private $settings;

	public function set_up(): void {
		parent::set_up();
		$this->settings = new Category_Exclusion_Settings();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_hooks_are_registered(): void {
		foreach ( array( 'product_cat_add_form_fields', 'product_cat_edit_form_fields', 'created_product_cat', 'edited_product_cat' ) as $hook ) {
			$this->assertNotFalse( has_action( $hook ), "$hook should be hooked." );
		}
	}

	public function test_add_form_renders_unchecked_checkbox(): void {
		ob_start();
		$this->settings->add_category_exclude_field();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<input type="checkbox" name="exclude_from_free_shipping" id="exclude_from_free_shipping" value="yes"/', $html );
		$this->assertStringNotContainsString( 'checked', $html );
		$this->assertStringContainsString( 'Exclude from free shipping', $html );
	}

	public function test_edit_form_reflects_saved_value(): void {
		$excluded = get_term( $this->create_category( 'yes' ), 'product_cat' );
		$normal   = get_term( $this->create_category( 'no' ), 'product_cat' );

		ob_start();
		$this->settings->edit_category_exclude_field( $excluded );
		$checked_html = ob_get_clean();

		ob_start();
		$this->settings->edit_category_exclude_field( $normal );
		$unchecked_html = ob_get_clean();

		$this->assertStringContainsString( "checked='checked'", $checked_html );
		$this->assertStringNotContainsString( 'checked', $unchecked_html );
	}

	public function test_edit_saves_yes_with_valid_nonce(): void {
		$term_id = $this->create_category();
		$_POST   = array(
			'_wpnonce'                   => wp_create_nonce( 'update-tag_' . $term_id ),
			'exclude_from_free_shipping' => 'yes',
		);

		$this->settings->save_category_exclude_field( $term_id );

		$this->assertSame( 'yes', get_term_meta( $term_id, 'exclude_from_free_shipping', true ) );
	}

	public function test_edit_saves_no_when_unchecked(): void {
		$term_id = $this->create_category( 'yes' );
		$_POST   = array( '_wpnonce' => wp_create_nonce( 'update-tag_' . $term_id ) );

		$this->settings->save_category_exclude_field( $term_id );

		$this->assertSame( 'no', get_term_meta( $term_id, 'exclude_from_free_shipping', true ) );
	}

	public function test_new_category_saved_via_created_product_cat_hook(): void {
		$_POST = array(
			'_wpnonce_add-tag'           => wp_create_nonce( 'add-tag' ),
			'exclude_from_free_shipping' => 'yes',
		);

		$term = wp_insert_term( 'Gift cards', 'product_cat' );

		$this->assertSame( 'yes', get_term_meta( $term['term_id'], 'exclude_from_free_shipping', true ) );
	}

	public function test_existing_category_saved_via_edited_product_cat_hook(): void {
		$term_id = $this->create_category();
		$_POST   = array(
			'_wpnonce'                   => wp_create_nonce( 'update-tag_' . $term_id ),
			'exclude_from_free_shipping' => 'yes',
		);

		wp_update_term( $term_id, 'product_cat', array( 'name' => 'Renamed' ) );

		$this->assertSame( 'yes', get_term_meta( $term_id, 'exclude_from_free_shipping', true ) );
	}

	public function test_save_ignored_without_nonce(): void {
		$term_id = $this->create_category();
		$_POST   = array( 'exclude_from_free_shipping' => 'yes' );

		$this->settings->save_category_exclude_field( $term_id );

		$this->assertSame( '', get_term_meta( $term_id, 'exclude_from_free_shipping', true ) );
	}

	public function test_save_ignored_with_nonce_for_another_term(): void {
		$term_id = $this->create_category();
		$_POST   = array(
			'_wpnonce'                   => wp_create_nonce( 'update-tag_' . ( $term_id + 1 ) ),
			'exclude_from_free_shipping' => 'yes',
		);

		$this->settings->save_category_exclude_field( $term_id );

		$this->assertSame( '', get_term_meta( $term_id, 'exclude_from_free_shipping', true ) );
	}

	public function test_save_ignored_without_capability(): void {
		$term_id = $this->create_category();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$_POST = array(
			'_wpnonce'                   => wp_create_nonce( 'update-tag_' . $term_id ),
			'exclude_from_free_shipping' => 'yes',
		);

		$this->settings->save_category_exclude_field( $term_id );

		$this->assertSame( '', get_term_meta( $term_id, 'exclude_from_free_shipping', true ) );
	}

	public function test_saved_category_exclusion_affects_cart(): void {
		$_POST = array(
			'_wpnonce_add-tag'           => wp_create_nonce( 'add-tag' ),
			'exclude_from_free_shipping' => 'yes',
		);
		$term  = wp_insert_term( 'Oversized', 'product_cat' );
		$_POST = array();

		$this->fill_cart( array( array( $this->create_product( 150, array(), array( $term['term_id'] ) ) ) ) );
		$this->assertFreeShippingNotOffered();
	}
}
