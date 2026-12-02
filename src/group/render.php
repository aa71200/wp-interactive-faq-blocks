<?php
/**
 * Render the FAQ shell after its inner blocks have produced the item catalog.
 *
 * @package InteractiveFaq
 */

use InteractiveFaq\Blocks;

/** @var WP_Block $block */
/** @var array<string, mixed> $attributes */
/** @var string $content */

$ifaq_model  = Blocks::model( $block );
$ifaq_labels = array();
foreach ( $ifaq_model['items'] as $ifaq_item ) {
	if ( '' !== $ifaq_item['category'] && ! isset( $ifaq_labels[ $ifaq_item['category'] ] ) ) {
		$ifaq_labels[ $ifaq_item['category'] ] = $ifaq_item['label'];
	}
}

$ifaq_root    = Blocks::anchor( (string) ( $attributes['anchor'] ?? '' ), wp_unique_id( 'ifaq-group-' ) );
$ifaq_search  = Blocks::anchor( '', $ifaq_root . '-search' );
$ifaq_filters = ( $attributes['categories'] ?? true ) && $ifaq_labels;
Blocks::state();
?>
<div <?php echo get_block_wrapper_attributes( array( 'id' => $ifaq_root ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress returns escaped wrapper attributes. ?>
	data-wp-interactive="interactive-faq"
	data-wp-init="callbacks.initialize"
	data-wp-on-window--hashchange="actions.followHash"
	data-wp-class--ifaq-enhanced="context.group.enhanced"
	<?php echo wp_interactivity_data_wp_context( array( 'group' => $ifaq_model ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the context attribute. ?>>
	<div class="ifaq-tools">
		<?php if ( $attributes['search'] ?? true ) : ?>
			<div class="ifaq-search">
				<label for="<?php echo esc_attr( $ifaq_search ); ?>"><?php esc_html_e( 'Search questions', 'wp-interactive-faq-blocks' ); ?></label>
				<input type="search" id="<?php echo esc_attr( $ifaq_search ); ?>" data-wp-bind--value="context.group.query" data-wp-on--input="actions.search" />
			</div>
		<?php endif; ?>
		<?php if ( $ifaq_filters ) : ?>
			<div class="ifaq-categories" role="group" aria-label="<?php esc_attr_e( 'Filter questions by category', 'wp-interactive-faq-blocks' ); ?>">
				<?php foreach ( array( '' => __( 'All', 'wp-interactive-faq-blocks' ) ) + $ifaq_labels as $ifaq_key => $ifaq_label ) : ?>
					<button type="button" class="ifaq-filter"
						data-wp-on--click="actions.selectCategory" data-wp-bind--aria-pressed="state.categoryActive"
						<?php echo wp_interactivity_data_wp_context( array( 'filterKey' => $ifaq_key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the context attribute. ?>>
						<?php echo esc_html( $ifaq_label ); ?>
					</button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $attributes['bulk'] ) && $ifaq_model['items'] ) : ?>
			<div class="ifaq-bulk">
				<?php if ( 'multi' === $ifaq_model['mode'] ) : ?>
					<button type="button" data-wp-on--click="actions.expandAll"><?php esc_html_e( 'Expand all', 'wp-interactive-faq-blocks' ); ?></button>
				<?php endif; ?>
				<button type="button" data-wp-on--click="actions.collapseAll"><?php esc_html_e( 'Collapse all', 'wp-interactive-faq-blocks' ); ?></button>
			</div>
		<?php endif; ?>
		<p class="ifaq-live" role="status" aria-live="polite" aria-atomic="true" data-wp-text="state.countMessage"></p>
		<p class="ifaq-live" data-wp-bind--hidden="!state.isEmpty"><?php esc_html_e( 'No questions match.', 'wp-interactive-faq-blocks' ); ?></p>
	</div>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered InnerBlocks from WordPress. ?>
</div>
