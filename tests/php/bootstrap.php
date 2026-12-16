<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite, WooCommerce and this plugin.
 *
 * Expects WP_TESTS_DIR to point at the WordPress PHPUnit library
 * (wp-env's tests-cli container sets it to /wordpress-phpunit).
 *
 * @package FreeShippingExcluder
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	fwrite( STDERR, "Could not find {$_tests_dir}/includes/functions.php. Set WP_TESTS_DIR or run the tests through `npm run test:php`.\n" ); // phpcs:ignore
	exit( 1 );
}

$_plugin_dir = dirname( __DIR__, 2 );

// Composer autoloader for the polyfills used by the WP test suite.
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_plugin_dir . '/vendor/yoast/phpunit-polyfills' );
}

require_once "{$_tests_dir}/includes/functions.php";

/**
 * Locate WooCommerce: next to this plugin (wp-env / a real site) or via WC_PLUGIN_DIR.
 */
function _fse_woocommerce_dir(): string {
	$candidates = array_filter(
		array(
			getenv( 'WC_PLUGIN_DIR' ),
			dirname( __DIR__, 3 ) . '/woocommerce',
		)
	);
	foreach ( $candidates as $dir ) {
		if ( file_exists( $dir . '/woocommerce.php' ) ) {
			return $dir;
		}
	}
	fwrite( STDERR, "WooCommerce not found. Install it next to this plugin or set WC_PLUGIN_DIR.\n" ); // phpcs:ignore
	exit( 1 );
}

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $_plugin_dir ) {
		define( 'WC_TAX_ROUNDING_MODE', 'auto' );
		define( 'WC_USE_TRANSACTIONS', false );
		require_once _fse_woocommerce_dir() . '/woocommerce.php';
		require_once $_plugin_dir . '/free-shipping-excluder.php';
	}
);

// Install WooCommerce tables, roles and options once the site is set up.
tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();
		// Reload capabilities after WooCommerce adds its roles.
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_roles();
	}
);

require "{$_tests_dir}/includes/bootstrap.php";

require_once __DIR__ . '/class-fse-test-case.php';
