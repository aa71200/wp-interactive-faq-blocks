<?php
/**
 * WordPress block context, rendered item collection and initial directives.
 *
 * @package InteractiveFaq
 */

namespace InteractiveFaq;

use WP_Block;

/**
 * @phpstan-type Item array{id: string, anchor: string, trigger: string, panel: string, text: string, category: string, label: string, open: bool}
 * @phpstan-type Model array{items: array<string, Item>, open: list<string>, mode: string, query: string, category: string, votes: object, copy: object, enhanced: bool, postId: int}
 */
final class Blocks {

	private const NS = 'interactive-faq';

	/** @var array<int, WP_Block> */
	private static array $parents = array();
	/** @var array<int, array<string, Item>> */
	private static array $items = array();
	/** @var array<string, true> */
	private static array $anchors    = array();
	private static bool $state_ready = false;

	public static function register( string $build, string $languages ): void {
		foreach ( array( 'group', 'item' ) as $name ) {
			if ( ! is_readable( $build . '/' . $name . '/block.json' ) ) {
				continue;
			}
			$type = register_block_type( $build . '/' . $name );
			if ( $type ) {
				foreach ( $type->editor_script_handles as $handle ) {
					wp_set_script_translations( $handle, 'wp-interactive-faq-blocks', $languages );
				}
			}
		}
	}

	/**
	 * @param array<string, mixed> $context Block context from WordPress.
	 * @param array<string, mixed> $parsed Child parser node.
	 * @return array<string, mixed>
	 */
	public static function child_context( array $context, array $parsed, ?WP_Block $parent_block ): array {
		if ( ! $parent_block || Content::GROUP !== $parent_block->name || Content::ITEM !== $parsed['blockName'] ) {
			return $context;
		}
		$group_id                           = spl_object_id( $parent_block );
		self::$parents[ $group_id ]         = $parent_block;
		$context['interactive-faq/runtime'] = $group_id;
		return $context;
	}

	public static function anchor( string $label, string $fallback ): string {
		$base = rawurldecode( sanitize_title( $label ) );
		if ( '' === $base ) {
			$base = $fallback;
		}
		$id = $base;
		for ( $suffix = 2; isset( self::$anchors[ $id ] ); ++$suffix ) {
			$id = $base . '-' . $suffix;
		}
		self::$anchors[ $id ] = true;
		return $id;
	}

	/** @param array<string, mixed> $attributes Item attributes. */
	public static function item( WP_Block $block, array $attributes, string $question, string $answer ): string {
		$group_id = (int) ( $block->context['interactive-faq/runtime'] ?? 0 );
		if ( ! isset( self::$parents[ $group_id ] ) ) {
			return '';
		}

		$parent         = self::$parents[ $group_id ];
		$raw_id         = (string) ( $attributes['itemId'] ?? '' );
		$id             = preg_match( Content::UUID_V4, $raw_id ) ? $raw_id : '';
		$key            = wp_unique_id( 'ifaq-item-' );
		$auto           = '' === $id ? $key : 'faq-' . substr( str_replace( '-', '', $id ), 0, 12 );
		$anchor         = self::anchor( (string) ( $attributes['anchor'] ?? '' ), $auto );
		$label          = Content::text( (string) ( $attributes['categoryLabel'] ?? '' ) );
		$plain_question = Content::text( $question );
		$plain_answer   = Content::text( strip_shortcodes( $answer ) );
		$category       = sanitize_title( $label );

		self::$items[ $group_id ][ $key ] = array(
			'id'       => $id,
			'anchor'   => $anchor,
			'trigger'  => self::anchor( '', $key . '-trigger' ),
			'panel'    => self::anchor( '', $key . '-answer' ),
			'text'     => $plain_question . ' ' . $plain_answer,
			'category' => '' === $label ? '' : 'c-' . ( '' !== $category ? $category : sha1( $label ) ),
			'label'    => $label,
			'open'     => true === ( $attributes['defaultOpen'] ?? false ),
		);

		if ( true === ( $parent->attributes['schema'] ?? false ) ) {
			Schema_Output::add( (int) ( $parent->context['postId'] ?? 0 ), $plain_question, $plain_answer );
		}
		return $key;
	}

	/** @return Item */
	public static function get_item( WP_Block $block, string $key ): array {
		return self::$items[ (int) $block->context['interactive-faq/runtime'] ][ $key ];
	}

	public static function votable( WP_Block $block, string $id ): bool {
		$group = self::$parents[ (int) $block->context['interactive-faq/runtime'] ] ?? null;
		return $group && true === ( $group->attributes['feedback'] ?? false )
			&& Content::can_vote( (int) ( $group->context['postId'] ?? 0 ), $id );
	}

	/** @return Model */
	public static function model( WP_Block $block ): array {
		$group = spl_object_id( $block );
		$items = self::$items[ $group ] ?? array();
		unset( self::$parents[ $group ], self::$items[ $group ] );

		$mode = 'multi' === ( $block->attributes['mode'] ?? 'single' ) ? 'multi' : 'single';
		$open = array_keys( array_filter( $items, static fn( array $item ): bool => $item['open'] ) );
		return array(
			'items'    => $items,
			'open'     => 'single' === $mode ? array_slice( $open, 0, 1 ) : $open,
			'mode'     => $mode,
			'query'    => '',
			'category' => '',
			'votes'    => (object) array(),
			'copy'     => (object) array(),
			'enhanced' => false,
			'postId'   => (int) ( $block->context['postId'] ?? 0 ),
		);
	}

	public static function heading( int $item_level, int $group_level ): string {
		$level = in_array( $item_level, array( 2, 3, 4 ), true ) ? $item_level : $group_level;
		return in_array( $level, array( 2, 3, 4 ), true ) ? 'h' . $level : 'h3';
	}

	public static function state(): void {
		if ( self::$state_ready ) {
			return;
		}
		self::$state_ready = true;

		/* translators: %d: Number of visible questions. */
		$count = __( 'Questions shown: %d', 'wp-interactive-faq-blocks' );
		wp_interactivity_config(
			self::NS,
			array(
				'bootstrapUrl' => admin_url( 'admin-ajax.php' ),
				'voteUrl'      => rest_url( Vote_Controller::ROUTE ),
				'count'        => $count,
				'error'        => __( 'Your vote could not be saved. Try again.', 'wp-interactive-faq-blocks' ),
				'rateLimit'    => __( 'Too many attempts. Try again later.', 'wp-interactive-faq-blocks' ),
				'saved'        => __( 'Thank you for your feedback.', 'wp-interactive-faq-blocks' ),
				'copied'       => __( 'Link copied.', 'wp-interactive-faq-blocks' ),
				'copyManually' => __( 'Copy the link from the text field.', 'wp-interactive-faq-blocks' ),
			)
		);
		wp_interactivity_state(
			self::NS,
			array(
				'isOpen'         => static function (): bool {
					$context = wp_interactivity_get_context();
					return in_array( $context['itemKey'] ?? '', $context['group']['open'] ?? array(), true );
				},
				'isFiltered'     => static fn(): bool => false,
				'isEmpty'        => static fn(): bool => empty( wp_interactivity_get_context()['group']['items'] ),
				'countMessage'   => static fn(): string => sprintf( $count, count( wp_interactivity_get_context()['group']['items'] ?? array() ) ),
				'categoryActive' => static function (): bool {
					$context = wp_interactivity_get_context();
					return ( $context['filterKey'] ?? null ) === ( $context['group']['category'] ?? '' );
				},
				'voteLocked'     => static fn(): bool => false,
				'yesPressed'     => static fn(): bool => false,
				'noPressed'      => static fn(): bool => false,
				'voteMessage'    => static fn(): string => '',
				'copyMessage'    => static fn(): string => '',
				'manualHidden'   => static fn(): bool => true,
				'manualLink'     => static fn(): string => '',
			)
		);
	}
}
