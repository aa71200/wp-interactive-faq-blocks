<?php
/**
 * Load WordPress core PHPUnit tests with the plugin mounted.
 *
 * @package InteractiveFaq\Tests
 */

$ifaq_tests = getenv( 'IFAQ_TEST_SUITE' );
if ( ! $ifaq_tests || ! is_file( $ifaq_tests . '/includes/functions.php' ) ) {
	echo "Set IFAQ_TEST_SUITE to wordpress-develop/tests/phpunit.\n";
	exit( 1 );
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress reads these constants.
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wordpress-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
require_once $ifaq_tests . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/wp-interactive-faq-blocks.php';
	}
);
require $ifaq_tests . '/includes/bootstrap.php';
