<?php
/**
 * Plugin Name: Interactive FAQ Blocks
 * Description: Native Gutenberg FAQ blocks with filters, deep links, structured data and helpfulness feedback.
 * Version: 1.0.1
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: wp-interactive-faq-blocks
 * Domain Path: /languages
 *
 * @package InteractiveFaq
 */

use InteractiveFaq\Blocks;
use InteractiveFaq\Lifecycle;
use InteractiveFaq\Schema_Output;
use InteractiveFaq\Vote_Controller;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-content.php';
require_once __DIR__ . '/includes/class-lifecycle.php';
require_once __DIR__ . '/includes/class-votes.php';
require_once __DIR__ . '/includes/class-vote-controller.php';
require_once __DIR__ . '/includes/class-schema-output.php';
require_once __DIR__ . '/includes/class-blocks.php';

register_activation_hook( __FILE__, array( Lifecycle::class, 'activate' ) );

add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'wp-interactive-faq-blocks', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		Lifecycle::prepare();
		Blocks::register( __DIR__ . '/build', __DIR__ . '/languages' );
	}
);

add_filter( 'render_block_context', array( Blocks::class, 'child_context' ), 10, 3 );
add_action( 'wp_footer', array( Schema_Output::class, 'print_schema' ), 9 );
add_action(
	'rest_api_init',
	static function (): void {
		( new Vote_Controller() )->register_routes();
	}
);
add_action( 'wp_ajax_interactive_faq_vote_nonce', array( Vote_Controller::class, 'bootstrap' ) );
add_action( 'wp_ajax_nopriv_interactive_faq_vote_nonce', array( Vote_Controller::class, 'bootstrap' ) );
add_action( 'deleted_post', array( Lifecycle::class, 'delete_post_votes' ) );
