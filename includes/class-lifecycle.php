<?php
/**
 * Install and remove the site's vote table and identity generation.
 *
 * @package InteractiveFaq
 */

namespace InteractiveFaq;

final class Lifecycle {

	public const VERSION = 'ifaq_db_version';
	public const SECRET  = 'ifaq_install_key';
	private const MARKER = 'Interactive FAQ vote ledger';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'interactive_faq_votes';
	}

	public static function ready(): bool {
		return '1' === get_option( self::VERSION ) && '' !== self::secret();
	}

	public static function secret(): string {
		$key = get_option( self::SECRET, '' );
		return is_string( $key ) ? $key : '';
	}

	public static function activate(): void {
		self::prepare();
	}

	public static function prepare(): void {
		if ( self::ready() ) {
			return;
		}

		global $wpdb;
		$info = self::table_info();
		if ( $info && ( self::MARKER !== $info['TABLE_COMMENT'] || 'INNODB' !== strtoupper( $info['ENGINE'] ) ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table     = self::table();
		$collation = $wpdb->get_charset_collate();
		$marker    = self::MARKER;
		dbDelta(
			"CREATE TABLE {$table} (
				post_id bigint unsigned NOT NULL,
				item_id char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				voter_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				vote varchar(3) NOT NULL,
				PRIMARY KEY  (post_id,item_id,voter_hash),
				KEY tally (post_id,item_id,vote)
			) ENGINE=InnoDB {$collation} COMMENT='{$marker}';"
		);
		$info = self::table_info();
		if ( ! $info || self::MARKER !== $info['TABLE_COMMENT'] || 'INNODB' !== strtoupper( $info['ENGINE'] ) ) {
			return;
		}
		$primary = $wpdb->get_col( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name = 'PRIMARY' AND Non_unique = 0", $table ), 4 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify the unique vote claim before exposing the route.
		if ( array( 'post_id', 'item_id', 'voter_hash' ) !== $primary ) {
			return;
		}
		add_option( self::SECRET, wp_generate_password( 64, false, false ), '', false );
		update_option( self::VERSION, '1', false );
	}

	/** @return array{TABLE_COMMENT: string, ENGINE: string}|null */
	private static function table_info(): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Inspect the owned table before updating or dropping it.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT TABLE_COMMENT, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', self::table() ), ARRAY_A );
		return is_array( $row ) && isset( $row['TABLE_COMMENT'], $row['ENGINE'] )
			? array(
				'TABLE_COMMENT' => (string) $row['TABLE_COMMENT'],
				'ENGINE'        => (string) $row['ENGINE'],
			)
			: null;
	}

	public static function delete_post_votes( int $post_id ): void {
		global $wpdb;
		if ( self::ready() ) {
			$wpdb->delete( self::table(), array( 'post_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Remove votes for the permanently deleted post.
		}
	}

	public static function uninstall(): void {
		global $wpdb;
		$info = self::table_info();
		if ( self::MARKER === ( $info['TABLE_COMMENT'] ?? '' ) ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Table ownership was checked above.
		}
		// An external object cache can retain expired window keys, but deleting the generation makes them unreachable.
		$prefixes = array( '_transient_ifaq_rate_', '_transient_timeout_ifaq_rate_' );
		foreach ( $prefixes as $prefix ) {
			$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only plugin-owned transient options are listed.
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}
		delete_option( self::SECRET );
		delete_option( self::VERSION );
	}
}
