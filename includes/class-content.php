<?php
/**
 * Normalize saved FAQ content and validate a vote target.
 *
 * @package InteractiveFaq
 */

namespace InteractiveFaq;

use WP_Post;

final class Content {

	public const GROUP   = 'interactive-faq/group';
	public const ITEM    = 'interactive-faq/item';
	public const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

	/** @var array<int, array{content: string, targets: array<string, bool>}> */
	private static array $cache = array();

	public static function public_post( ?WP_Post $post ): bool {
		return $post && 'publish' === $post->post_status && '' === $post->post_password
			&& is_post_type_viewable( $post->post_type );
	}

	public static function text( string $html ): string {
		$spaced = preg_replace( '/<\/(?:p|li|blockquote|pre|div|ul|ol)>|<br\s*\/?>/i', ' $0', $html ) ?? $html;
		$text   = html_entity_decode( wp_strip_all_tags( $spaced ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) ?? '' );
	}

	public static function question( string $value ): string {
		return wp_kses(
			$value,
			array(
				'strong' => array(),
				'em'     => array(),
				'b'      => array(),
				'i'      => array(),
				'code'   => array(),
				'br'     => array(),
			)
		);
	}

	public static function can_vote( int $post_id, string $item_id ): bool {
		if ( ! preg_match( self::UUID_V4, $item_id ) || $post_id < 1 ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! self::public_post( $post ) ) {
			return false;
		}

		if ( ! isset( self::$cache[ $post_id ] ) || self::$cache[ $post_id ]['content'] !== $post->post_content ) {
			$targets = array();
			self::scan( parse_blocks( $post->post_content ), $targets );
			self::$cache[ $post_id ] = array(
				'content' => $post->post_content,
				'targets' => $targets,
			);
		}
		return true === ( self::$cache[ $post_id ]['targets'][ $item_id ] ?? false );
	}

	/**
	 * @param list<array<string, mixed>> $blocks Parsed post blocks.
	 * @param array<string, bool> $targets IDs and their vote eligibility.
	 */
	private static function scan( array $blocks, array &$targets ): void {
		foreach ( $blocks as $block ) {
			if ( self::GROUP === $block['blockName'] ) {
				foreach ( $block['innerBlocks'] as $item ) {
					$id = $item['attrs']['itemId'] ?? null;
					if ( self::ITEM !== $item['blockName'] || ! is_string( $id ) || ! preg_match( self::UUID_V4, $id ) ) {
						continue;
					}
					$question       = $item['attrs']['question'] ?? '';
					$targets[ $id ] = ! array_key_exists( $id, $targets )
						&& true === ( $block['attrs']['feedback'] ?? false )
						&& is_string( $question ) && '' !== self::text( self::question( $question ) );
				}
			} else {
				self::scan( $block['innerBlocks'], $targets );
			}
		}
	}
}
