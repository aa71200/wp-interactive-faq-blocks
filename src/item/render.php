<?php
/**
 * Render an accessible question and the WordPress-rendered answer.
 *
 * @package InteractiveFaq
 */

use InteractiveFaq\Blocks;
use InteractiveFaq\Content;

/** @var WP_Block $block */
/** @var array<string, mixed> $attributes */
/** @var string $content */

$ifaq_question = Content::question( (string) ( $attributes['question'] ?? '' ) );
if ( '' === Content::text( $ifaq_question ) ) {
	echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered InnerBlocks from WordPress.
	return;
}
$ifaq_key     = Blocks::item( $block, $attributes, $ifaq_question, $content );
$ifaq_heading = Blocks::heading( (int) ( $attributes['headingLevel'] ?? 0 ), (int) ( $block->context['interactive-faq/headingLevel'] ?? 3 ) );

if ( '' === $ifaq_key ) {
	// An item pasted into legacy content without its parent still has readable text.
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Heading is allowlisted, question passed through wp_kses(), and the answer is rendered InnerBlocks.
	echo '<' . $ifaq_heading . '>' . $ifaq_question . '</' . $ifaq_heading . '>' . $content;
	return;
}
$ifaq_item = Blocks::get_item( $block, $ifaq_key );
?>
<div id="<?php echo esc_attr( $ifaq_item['anchor'] ); ?>" class="ifaq-item"
	data-wp-bind--hidden="state.isFiltered"
	<?php echo wp_interactivity_data_wp_context( array( 'itemKey' => $ifaq_key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the context attribute. ?>>
	<div class="ifaq-heading-row">
		<<?php echo esc_html( $ifaq_heading ); ?>>
			<button class="ifaq-trigger" type="button" id="<?php echo esc_attr( $ifaq_item['trigger'] ); ?>"
				aria-controls="<?php echo esc_attr( $ifaq_item['panel'] ); ?>" data-wp-bind--aria-expanded="state.isOpen"
				data-wp-on--click="actions.toggle" data-wp-on--keydown="actions.moveFocus">
				<span><?php echo $ifaq_question; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Question passed through wp_kses() above. ?></span>
			</button>
			<span class="ifaq-static-heading"><?php echo $ifaq_question; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Question passed through wp_kses() above. ?></span>
		</<?php echo esc_html( $ifaq_heading ); ?>>
		<button class="ifaq-copy" type="button" data-wp-on--click="actions.copyLink"><?php esc_html_e( 'Copy link', 'wp-interactive-faq-blocks' ); ?></button>
		<span class="screen-reader-text" role="status" aria-live="polite" data-wp-text="state.copyMessage"></span>
	</div>
	<input class="ifaq-copy-manual" type="url" readonly aria-label="<?php esc_attr_e( 'Question link', 'wp-interactive-faq-blocks' ); ?>"
		data-wp-bind--hidden="state.manualHidden" data-wp-bind--value="state.manualLink" data-wp-watch="callbacks.selectManualLink" />
	<div class="ifaq-panel" id="<?php echo esc_attr( $ifaq_item['panel'] ); ?>" role="region"
		aria-labelledby="<?php echo esc_attr( $ifaq_item['trigger'] ); ?>" data-wp-class--ifaq-open="state.isOpen">
		<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered InnerBlocks from WordPress. ?>
		<?php if ( Blocks::votable( $block, $ifaq_item['id'] ) ) : ?>
			<div class="ifaq-vote" role="group" aria-label="<?php esc_attr_e( 'Was this helpful?', 'wp-interactive-faq-blocks' ); ?>">
				<span><?php esc_html_e( 'Was this helpful?', 'wp-interactive-faq-blocks' ); ?></span>
				<button type="button" data-wp-on--click="actions.submitVote" data-wp-bind--disabled="state.voteLocked"
					data-wp-bind--aria-pressed="state.yesPressed"
					<?php echo wp_interactivity_data_wp_context( array( 'choice' => 'yes' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the context attribute. ?>>
					<?php esc_html_e( 'Yes', 'wp-interactive-faq-blocks' ); ?>
				</button>
				<button type="button" data-wp-on--click="actions.submitVote" data-wp-bind--disabled="state.voteLocked"
					data-wp-bind--aria-pressed="state.noPressed"
					<?php echo wp_interactivity_data_wp_context( array( 'choice' => 'no' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the context attribute. ?>>
					<?php esc_html_e( 'No', 'wp-interactive-faq-blocks' ); ?>
				</button>
				<p class="ifaq-live" role="status" aria-live="polite" data-wp-text="state.voteMessage"></p>
			</div>
		<?php endif; ?>
	</div>
</div>
