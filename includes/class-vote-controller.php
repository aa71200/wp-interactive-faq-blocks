<?php
/**
 * Public feedback routes with cache-independent WordPress nonces.
 *
 * @package InteractiveFaq
 */

namespace InteractiveFaq;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class Vote_Controller extends WP_REST_Controller {

	public const ROUTE = 'interactive-faq/v1/vote';

	public function register_routes(): void {
		register_rest_route(
			'interactive-faq/v1',
			'/vote',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'vote' ),
				'permission_callback' => array( $this, 'authorize' ),
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'item_id' => array(
						'type'      => 'string',
						'minLength' => 36,
						'maxLength' => 36,
						'required'  => true,
					),
					'vote'    => array(
						'type'     => 'string',
						'enum'     => array( 'yes', 'no' ),
						'required' => true,
					),
				),
			)
		);
	}

	/** @return bool|WP_Error */
	public function authorize( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'x-wp-nonce' );
		if ( ! self::same_origin_request(
			(string) ( $request->get_header( 'origin' ) ?? '' ),
			(string) ( $request->get_header( 'referer' ) ?? '' ),
			(string) ( $request->get_header( 'sec_fetch_site' ) ?? '' )
		) || ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'ifaq_nonce_required', __( 'Refresh the voting session and try again.', 'wp-interactive-faq-blocks' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public static function bootstrap(): void {
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store, max-age=0' );
		}
		// Admin AJAX keeps the current WordPress login session while minting the REST nonce.
		$method     = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( trim( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strictly compared to POST below.
		$origin     = get_http_origin();
		$referer    = wp_get_raw_referer();
		$fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) && is_string( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? trim( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified against allowlist values below.
		if ( 'POST' !== $method || ! self::same_origin_request( $origin, is_string( $referer ) ? $referer : '', $fetch_site ) ) {
			wp_send_json_error( array( 'code' => 'ifaq_origin_required' ), 403 );
		}
		if ( ! Lifecycle::ready() || ( ! is_user_logged_in() && '' === Votes::browser_id() && ! Votes::set_browser() ) ) {
			wp_send_json_error( array( 'code' => 'ifaq_vote_unavailable' ), 503 );
		}
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
	}

	/** @return WP_REST_Response|WP_Error */
	public function vote( WP_REST_Request $request ) {
		$body = $request->is_json_content_type() && strlen( $request->get_body() ) <= 1024
			? json_decode( $request->get_body(), false, 8 ) : null;
		if ( ! $body instanceof \stdClass || ! isset( $body->post_id, $body->item_id, $body->vote )
			|| ! is_int( $body->post_id ) || $body->post_id < 1 || ! is_string( $body->item_id )
			|| ! preg_match( Content::UUID_V4, $body->item_id ) || ! in_array( $body->vote, array( 'yes', 'no' ), true ) ) {
			return new WP_Error( 'ifaq_invalid_vote', __( 'The vote parameters are invalid.', 'wp-interactive-faq-blocks' ), array( 'status' => 400 ) );
		}
		if ( ! Content::can_vote( $body->post_id, $body->item_id ) ) {
			return new WP_Error( 'ifaq_item_unavailable', __( 'This question is unavailable for voting.', 'wp-interactive-faq-blocks' ), array( 'status' => 404 ) );
		}
		if ( ! Lifecycle::ready() ) {
			return Votes::unavailable();
		}

		$user    = get_current_user_id();
		$browser = 0 === $user ? Votes::browser_id() : '';
		if ( 0 === $user && '' === $browser ) {
			return new WP_Error( 'ifaq_visitor_required', __( 'The voting session requires a browser cookie.', 'wp-interactive-faq-blocks' ), array( 'status' => 403 ) );
		}

		$identity = $user > 0 ? 'user:' . $user : 'browser:' . $browser;
		$limit    = Votes::rate_limit( $identity, Votes::address() );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}
		if ( $limit > 0 ) {
			$response = new WP_REST_Response(
				array(
					'code'    => 'ifaq_vote_rate_limited',
					'message' => __( 'Too many attempts. Try again later.', 'wp-interactive-faq-blocks' ),
				),
				429
			);
			$response->header( 'Retry-After', (string) $limit );
		} else {
			$result = Votes::accept( $body->post_id, $body->item_id, $identity, $body->vote );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$response = new WP_REST_Response( $result, $result['duplicate'] ? 200 : 201 );
		}

		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	private static function same_origin_request( string $origin, string $referer, string $fetch_site ): bool {
		$normalized_fetch = strtolower( trim( $fetch_site ) );
		if ( '' !== $normalized_fetch && ! in_array( $normalized_fetch, array( 'same-origin', 'none' ), true ) ) {
			return false;
		}
		$trimmed_origin = trim( $origin );
		if ( '' !== $trimmed_origin && ! self::same_origin( $trimmed_origin, true ) ) {
			return false;
		}
		$trimmed_referer = trim( $referer );
		if ( '' !== $trimmed_referer && ! self::same_origin( $trimmed_referer, false ) ) {
			return false;
		}
		return true;
	}

	private static function same_origin( string $url, bool $strict_origin = true ): bool {
		$actual   = wp_parse_url( $url );
		$expected = wp_parse_url( home_url() );
		if ( ! is_array( $actual ) || ! is_array( $expected ) || ! isset( $actual['scheme'], $actual['host'], $expected['scheme'], $expected['host'] )
			|| isset( $actual['user'] ) || isset( $actual['pass'] ) ) {
			return false;
		}
		if ( $strict_origin && ( isset( $actual['query'] ) || isset( $actual['fragment'] ) || ! in_array( $actual['path'] ?? '', array( '', '/' ), true ) ) ) {
			return false;
		}
		$port          = $actual['port'] ?? ( 'https' === strtolower( $actual['scheme'] ) ? 443 : 80 );
		$expected_port = $expected['port'] ?? ( 'https' === strtolower( $expected['scheme'] ) ? 443 : 80 );
		return $port === $expected_port && 0 === strcasecmp( $actual['host'], $expected['host'] )
			&& 0 === strcasecmp( $actual['scheme'], $expected['scheme'] );
	}
}
