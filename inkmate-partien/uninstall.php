<?php
/**
 * Removes the key, the webhook's secret, the settings and the copies of every site.
 *
 * @package Inkmate\Partien
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-options.php';
require_once __DIR__ . '/includes/class-copies.php';
require_once __DIR__ . '/includes/class-read-api.php';

$inkmate_sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( get_current_blog_id() );
foreach ( $inkmate_sites as $inkmate_site ) {
	if ( is_multisite() ) {
		switch_to_blog( $inkmate_site );
	}
	Inkmate\Partien\Copies::delete_all();
	Inkmate\Partien\Options::delete_all();
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
