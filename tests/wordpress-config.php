<?php
/**
 * Configuration for the disposable WordPress test database.
 *
 * @package InteractiveFaq\Tests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress reads these constants.
$ifaq_core = getenv( 'IFAQ_TEST_CORE' );
$ifaq_db   = getenv( 'IFAQ_TEST_DB' );
if ( ! $ifaq_core || ! is_file( $ifaq_core . '/wp-settings.php' ) || ! $ifaq_db || ! preg_match( '/(?:^|_)tests(?:_|$)/', $ifaq_db ) ) {
	echo "Set IFAQ_TEST_CORE and use a disposable IFAQ_TEST_DB with a tests name segment.\n";
	exit( 1 );
}
define( 'ABSPATH', rtrim( $ifaq_core, '/\\' ) . '/' );
define( 'DB_NAME', $ifaq_db );
define( 'DB_USER', false === getenv( 'IFAQ_TEST_DB_USER' ) ? 'root' : (string) getenv( 'IFAQ_TEST_DB_USER' ) );
define( 'DB_PASSWORD', (string) getenv( 'IFAQ_TEST_DB_PASSWORD' ) );
define( 'DB_HOST', false === getenv( 'IFAQ_TEST_DB_HOST' ) ? '127.0.0.1' : (string) getenv( 'IFAQ_TEST_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_DEBUG', true );
define( 'WP_TESTS_DOMAIN', 'example.test' );
define( 'WP_TESTS_EMAIL', 'test@example.test' );
define( 'WP_TESTS_TITLE', 'Interactive FAQ Tests' );
define( 'WP_PHP_BINARY', PHP_BINARY );
$table_prefix = 'ifaq_test_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads this global.
