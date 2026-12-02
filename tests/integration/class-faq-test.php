<?php
/**
 * Gutenberg rendering and public REST semantics on WordPress and InnoDB.
 *
 * @package InteractiveFaq\Tests
 */

namespace InteractiveFaq\Tests;

use InteractiveFaq\Content;
use InteractiveFaq\Schema_Output;
use InteractiveFaq\Votes;
use WP_Block_Type_Registry;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class FAQ_Test extends WP_UnitTestCase {

	private const FIRST  = '79ed29c7-3fc7-4b69-8fdf-8c63d4f48601';
	private const SECOND = '79ed29c7-3fc7-4b69-8fdf-8c63d4f48602';

	public function test_metadata_and_initial_accessible_interactivity(): void {
		$registry = WP_Block_Type_Registry::get_instance();
		$group    = $registry->get_registered( Content::GROUP );
		$item     = $registry->get_registered( Content::ITEM );
		self::assertSame( 3, $group->api_version );
		self::assertTrue( $group->supports['interactivity'] );
		self::assertSame( array( Content::ITEM ), $group->allowed_blocks );
		self::assertSame( array( Content::GROUP ), $item->parent );
		self::assertNotEmpty( $group->view_script_module_ids );
		self::assertEmpty( $group->view_script_handles );

		$content = $this->group(
			$this->item( self::FIRST, 'Returns', 'A full refund.', 'shipping', true )
			. $this->item( self::SECOND, 'Shipping', 'Track a package.', 'shipping', true ),
			array(
				'bulk'         => true,
				'headingLevel' => 2,
			)
		);
		$html    = do_blocks( $content );
		self::assertStringContainsString( 'data-wp-interactive="interactive-faq"', $html );
		self::assertStringContainsString( 'data-wp-context', $html );
		self::assertStringContainsString( 'aria-expanded="true"', $html );
		self::assertStringContainsString( 'aria-expanded="false"', $html );
		self::assertSame( 1, substr_count( $html, 'aria-expanded="true"' ) );
		self::assertStringContainsString( '<h2>', $html );
		self::assertStringContainsString( 'aria-controls=', $html );
		self::assertStringContainsString( 'role="region"', $html );
		self::assertStringContainsString( 'Collapse all', $html );
		self::assertStringNotContainsString( 'Expand all', $html );
		self::assertStringContainsString( 'id="shipping-2"', $html );
		self::assertStringContainsString( 'Questions shown: 2', $html );
		self::assertStringNotContainsString( wp_create_nonce( 'wp_rest' ), $html );
	}

	public function test_single_consolidated_script_excludes_opt_out_and_protects_its_boundary(): void {
		$visible = $this->group( $this->item( self::FIRST, 'Refund &amp; returns', 'A &lt;/script&gt; token.' ), array( 'schema' => true ) );
		$other   = $this->group( $this->item( self::SECOND, 'Visit', '<strong>Weekdays</strong> only.' ), array( 'schema' => true ) );
		$private = $this->group( $this->item( wp_generate_uuid4(), 'Exclude', 'Opt-out group.' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $visible . $other . $private,
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		do_blocks( $visible . $other . $private . $visible );

		ob_start();
		Schema_Output::print_schema();
		Schema_Output::print_schema();
		$output = (string) ob_get_clean();
		self::assertSame( 1, substr_count( $output, 'application/ld+json' ) );
		self::assertSame( 1, substr_count( $output, '</script>' ) );
		self::assertStringContainsString( '\u003C', $output );
		preg_match( '#<script[^>]*>(.*)</script>#s', $output, $matches );
		$data = json_decode( $matches[1], true );
		self::assertSame( 'FAQPage', $data['@type'] );
		self::assertSame( array( 'Refund & returns', 'Visit' ), array_column( $data['mainEntity'], 'name' ) );
		self::assertSame( 'A </script> token.', $data['mainEntity'][0]['acceptedAnswer']['text'] );
		self::assertSame( 'Weekdays only.', $data['mainEntity'][1]['acceptedAnswer']['text'] );
	}

	public function test_vote_nonce_schema_membership_duplicate_and_rate_limit(): void {
		$content   = $this->group( $this->item( self::FIRST, 'Returns', 'A full refund.' ), array( 'feedback' => true ) );
		$public    = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		$draft     = self::factory()->post->create(
			array(
				'post_status'  => 'draft',
				'post_content' => $content,
			)
		);
		$locked    = self::factory()->post->create(
			array(
				'post_status'   => 'publish',
				'post_password' => 'hidden',
				'post_content'  => $content,
			)
		);
		$ambiguous = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $content . $content,
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		self::assertSame( 403, $this->vote( $public, self::FIRST, 'yes', false )->get_status() );
		self::assertSame( 400, $this->vote( $public, self::FIRST, 'maybe' )->get_status() );
		self::assertSame( 400, $this->vote( $public, str_repeat( 'a', 36 ), 'yes' )->get_status() );
		foreach ( array( $draft, $locked, $ambiguous ) as $post_id ) {
			self::assertSame( 404, $this->vote( $post_id, self::FIRST, 'yes' )->get_status() );
		}
		self::assertSame( 404, $this->vote( $public, self::SECOND, 'yes' )->get_status() );

		$limit = static fn(): array => array(
			'visitor' => 2,
			'address' => 120,
		);
		add_filter( 'interactive_faq_vote_limits', $limit );
		try {
			$first = $this->vote( $public, self::FIRST, 'yes' );
			self::assertSame( 201, $first->get_status() );
			self::assertSame(
				array(
					'vote'      => 'yes',
					'duplicate' => false,
				),
				$first->get_data()
			);
			$again = $this->vote( $public, self::FIRST, 'no' );
			self::assertSame( 200, $again->get_status() );
			self::assertSame(
				array(
					'vote'      => 'yes',
					'duplicate' => true,
				),
				$again->get_data()
			);
			$denied = $this->vote( $public, self::FIRST, 'yes' );
			self::assertSame( 429, $denied->get_status() );
			self::assertGreaterThan( 0, (int) $denied->get_headers()['Retry-After'] );
			self::assertSame(
				array(
					'yes' => 1,
					'no'  => 0,
				),
				Votes::totals( $public, self::FIRST )
			);
			wp_delete_post( $public, true );
			self::assertSame(
				array(
					'yes' => 0,
					'no'  => 0,
				),
				Votes::totals( $public, self::FIRST )
			);
		} finally {
			remove_filter( 'interactive_faq_vote_limits', $limit );
			wp_set_current_user( 0 );
		}
	}

	/** @param array<string, mixed> $attributes Group options. */
	private function group( string $items, array $attributes = array() ): string {
		return '<!-- wp:interactive-faq/group ' . serialize_block_attributes( $attributes ) . ' -->' . $items . '<!-- /wp:interactive-faq/group -->';
	}

	private function item( string $id, string $question, string $answer, string $anchor = '', bool $open = false ): string {
		$attributes = array(
			'itemId'      => $id,
			'question'    => $question,
			'anchor'      => $anchor,
			'defaultOpen' => $open,
		);
		return '<!-- wp:interactive-faq/item ' . serialize_block_attributes( $attributes ) . ' -->'
			. '<!-- wp:paragraph --><p>' . $answer . '</p><!-- /wp:paragraph -->'
			. '<!-- /wp:interactive-faq/item -->';
	}

	private function vote( int $post_id, string $item_id, string $vote, bool $nonce = true ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/interactive-faq/v1/vote' );
		$request->set_header( 'Content-Type', 'application/json' );
		if ( $nonce ) {
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		}
		$request->set_body(
			wp_json_encode(
				array(
					'post_id' => $post_id,
					'item_id' => $item_id,
					'vote'    => $vote,
				)
			)
		);
		return rest_do_request( $request );
	}
}
