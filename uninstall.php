<?php
/**
 * Remove plugin-owned database data.
 *
 * @package InteractiveFaq
 */

use InteractiveFaq\Lifecycle;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-lifecycle.php';

if ( ! is_multisite() ) {
	Lifecycle::uninstall();
	return;
}

$ifaq_offset = 0;
do {
	$ifaq_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 100,
			'offset' => $ifaq_offset,
		)
	);
	foreach ( $ifaq_sites as $ifaq_site ) {
		switch_to_blog( (int) $ifaq_site );
		try {
			Lifecycle::uninstall();
		} finally {
			restore_current_blog();
		}
	}
	$ifaq_count   = count( $ifaq_sites );
	$ifaq_offset += $ifaq_count;
} while ( 100 === $ifaq_count );
