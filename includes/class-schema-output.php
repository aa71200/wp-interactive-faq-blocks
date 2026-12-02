<?php
/**
 * Consolidate FAQ schema emitted by this plugin on the current singular page.
 *
 * @package InteractiveFaq
 */

namespace InteractiveFaq;

final class Schema_Output {

	/** @var array<string, array{question: string, answer: string}> */
	private static array $questions = array();

	public static function add( int $post_id, string $question, string $answer ): void {
		if ( '' === $question || '' === $answer || ! is_singular() || is_preview() || is_feed()
			|| get_queried_object_id() !== $post_id || $post_id < 1 || ! Content::public_post( get_post( $post_id ) ) ) {
			return;
		}

		self::$questions[ hash( 'sha256', $question . "\0" . $answer ) ] = array(
			'question' => $question,
			'answer'   => $answer,
		);
	}

	public static function print_schema(): void {
		$questions       = self::$questions;
		self::$questions = array();
		if ( ! $questions || ! apply_filters( 'interactive_faq_schema_enabled', true, get_queried_object_id() ) ) {
			return;
		}

		$entities = array();
		foreach ( $questions as $item ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $item['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $item['answer'],
				),
			);
		}

		$json = wp_json_encode(
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $entities,
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
		);
		if ( false !== $json ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG prevents an HTML script boundary.
			echo '<script type="application/ld+json" id="interactive-faq-schema">' . $json . '</script>';
		}
	}
}
