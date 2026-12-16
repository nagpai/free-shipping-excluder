<?php
/**
 * Router for PHP's built-in web server so WordPress pretty permalinks work:
 *   php -S localhost:8889 -t "$WP_CORE_DIR" tests/e2e/router.php
 *
 * @package FreeShippingExcluder
 */

$fse_path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ); // phpcs:ignore
$fse_file = $_SERVER['DOCUMENT_ROOT'] . $fse_path;

// Serve real files (assets, wp-admin/*.php, wp-login.php ...) directly.
if ( '/' !== $fse_path && file_exists( $fse_file ) && ! is_dir( $fse_file ) ) {
	return false;
}
if ( is_dir( $fse_file ) && file_exists( rtrim( $fse_file, '/' ) . '/index.php' ) ) {
	if ( '/' !== substr( $fse_path, -1 ) ) {
		header( 'Location: ' . $fse_path . '/', true, 301 );
		return true;
	}
	$_SERVER['SCRIPT_NAME'] = rtrim( $fse_path, '/' ) . '/index.php';
	chdir( $fse_file );
	require rtrim( $fse_file, '/' ) . '/index.php';
	return true;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
