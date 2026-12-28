<?php
/**
 * Removes what the plugin stored.
 *
 * Drafts, patterns and presets stay, because pages may already use them. Two backups stay too: that of a page whose
 * blocks are live, and that of the site-wide look. Each is the only way back, and installing the plugin again makes
 * it usable.
 *
 * @package Crossover
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$crossover_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $crossover_sites as $crossover_site ) {
	if ( is_multisite() ) {
		switch_to_blog( $crossover_site );
	}
	delete_post_meta_by_key( '_crossover_report' );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'crossover_queue', '', true );
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
