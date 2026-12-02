<?php
/**
 * Check persistent storage install and uninstall on an isolated database.
 *
 * @package InteractiveFaq\Tests
 */

namespace InteractiveFaq\Tests;

use InteractiveFaq\Lifecycle;
use PHPUnit\Framework\TestCase;

final class Lifecycle_Test extends TestCase {

	public function test_uninstall_clears_only_owned_storage(): void {
		global $wpdb;
		$wpdb->query( 'SET autocommit = 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- This test exercises persistent DDL.
		Lifecycle::prepare();
		self::assertTrue( Lifecycle::ready() );
		set_transient( 'ifaq_rate_testfixture', 1, 300 );
		set_transient( 'ifaq_unrelated_fixture', 7, 300 );
		try {
			Lifecycle::uninstall();
			self::assertFalse( Lifecycle::ready() );
			self::assertFalse( get_transient( 'ifaq_rate_testfixture' ) );
			self::assertSame( 7, (int) get_transient( 'ifaq_unrelated_fixture' ) );
			$table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Lifecycle::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify the table was dropped.
			self::assertNull( $table );
		} finally {
			delete_transient( 'ifaq_unrelated_fixture' );
			Lifecycle::prepare();
		}
	}
}
