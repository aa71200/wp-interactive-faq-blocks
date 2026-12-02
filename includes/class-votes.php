<?php
/**
 * Race-safe vote acceptance and short-lived, hashed request limits.
 *
 * @package InteractiveFaq
 */

namespace InteractiveFaq;

use WP_Error;

final class Votes {

	public static function digest( string $value ): string {
		return hash_hmac( 'sha256', $value, Lifecycle::secret() . wp_salt( 'nonce' ) );
	}

	public static function cookie_name(): string {
		return 'ifaq_visitor_' . get_current_blog_id();
	}

	public static function browser_id(): string {
		$name = self::cookie_name();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The full cookie is checked against a fixed shape and an HMAC below.
		$value = isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? wp_unslash( $_COOKIE[ $name ] ) : '';
		if ( ! preg_match( '/^([0-9a-f]{32})\.([0-9a-f]{64})$/D', $value, $parts )
			|| ! hash_equals( self::digest( 'browser-cookie:' . $parts[1] ), $parts[2] ) ) {
			return '';
		}
		return $parts[1];
	}

	public static function set_browser(): bool {
		$opaque = bin2hex( random_bytes( 16 ) );
		return setcookie(
			self::cookie_name(),
			$opaque . '.' . self::digest( 'browser-cookie:' . $opaque ),
			array(
				'expires'  => time() + 180 * DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	public static function address(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IP syntax is verified before hashing. No forwarding headers are trusted.
		$value = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		return false === filter_var( $value, FILTER_VALIDATE_IP ) ? '' : $value;
	}

	/** @return int|WP_Error Seconds until retry, or zero when admitted. */
	public static function rate_limit( string $identity, string $address ) {
		$limits = apply_filters(
			'interactive_faq_vote_limits',
			array(
				'visitor' => 30,
				'address' => 120,
			)
		);
		$limits = is_array( $limits ) ? $limits : array();
		$keys   = array( 'visitor:' . $identity => max( 1, (int) ( $limits['visitor'] ?? 30 ) ) );
		if ( '' !== $address ) {
			$keys[ 'address:' . $address ] = max( 1, (int) ( $limits['address'] ?? 120 ) );
		}

		$now    = time();
		$bucket = intdiv( $now, HOUR_IN_SECONDS );
		$left   = HOUR_IN_SECONDS - ( $now % HOUR_IN_SECONDS );
		foreach ( $keys as $key => $max ) {
			$result = self::consume( self::digest( 'rate:' . $bucket . ':' . $key ), $max, $left );
			if ( is_wp_error( $result ) || $result > 0 ) {
				return $result;
			}
		}
		return 0;
	}

	/** @return int|WP_Error */
	private static function consume( string $hash, int $max, int $left ) {
		global $wpdb;
		$lock = 'ifaq-rate-' . substr( $hash, 0, 48 );
		$key  = 'ifaq_rate_' . $hash;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Serialize the transient increment on both DB-backed and persistent caches.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 1)', $lock ) ) ) {
			return self::unavailable();
		}
		try {
			$existing = (int) get_transient( $key );
			if ( $existing >= $max ) {
				return $left;
			}
			if ( ! set_transient( $key, $existing + 1, $left ) ) {
				return self::unavailable();
			}
			return 0;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release this request's quota lock.
		}
	}

	/** @return array{vote: string, duplicate: bool}|WP_Error */
	public static function accept( int $post_id, string $item_id, string $identity, string $choice ) {
		global $wpdb;

		$voter = self::digest( 'vote:' . $post_id . ':' . $item_id . ':' . $identity );
		$prior = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The primary key claims a vote in one insert, including concurrent requests.
			$inserted = $wpdb->insert(
				Lifecycle::table(),
				array(
					'post_id'    => $post_id,
					'item_id'    => $item_id,
					'voter_hash' => $voter,
					'vote'       => $choice,
				),
				array( '%d', '%s', '%s', '%s' )
			);
			if ( 1 === $inserted ) {
				return array(
					'vote'      => $choice,
					'duplicate' => false,
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only an existing vote for this identity can explain a duplicate.
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT vote FROM %i WHERE post_id = %d AND item_id = %s AND voter_hash = %s', Lifecycle::table(), $post_id, $item_id, $voter ) );
			return is_string( $existing ) && in_array( $existing, array( 'yes', 'no' ), true )
				? array(
					'vote'      => $existing,
					'duplicate' => true,
				) : self::unavailable();
		} finally {
			$wpdb->suppress_errors( $prior );
		}
	}

	/** @return array{yes: int, no: int} */
	public static function totals( int $post_id, string $item_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The ledger is the authority for private tally queries.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT vote, COUNT(*) AS total FROM %i WHERE post_id = %d AND item_id = %s GROUP BY vote', Lifecycle::table(), $post_id, $item_id ), ARRAY_A );
		$totals = array(
			'yes' => 0,
			'no'  => 0,
		);
		foreach ( $rows as $row ) {
			if ( isset( $totals[ $row['vote'] ] ) ) {
				$totals[ $row['vote'] ] = (int) $row['total'];
			}
		}
		return $totals;
	}

	public static function unavailable(): WP_Error {
		return new WP_Error( 'ifaq_vote_unavailable', __( 'Voting is temporarily unavailable.', 'wp-interactive-faq-blocks' ), array( 'status' => 503 ) );
	}
}
