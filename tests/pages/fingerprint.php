<?php
/**
 * Prints everything a rollback has to bring back: content and settings of the test pages, global styles, and how
 * many posts there are. Used by tools/journey.mjs.
 *
 * @package Crossover
 */

global $wpdb;

$crossover_result = array( 'pages' => array() );
foreach ( glob( __DIR__ . '/page-*.php' ) as $crossover_file ) {
	$crossover_page = get_page_by_path( substr( basename( $crossover_file, '.php' ), 5 ), OBJECT, 'page' );
	if ( ! $crossover_page ) {
		continue;
	}
	$crossover_meta = array_filter(
		get_post_meta( $crossover_page->ID ),
		// Caches of Elementor and of embeds are made again whenever a page is opened.
		static fn( $key ) => 0 !== strpos( $key, '_oembed_' ) && ! in_array( $key, array( '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_edit_lock', '_edit_last' ), true ),
		ARRAY_FILTER_USE_KEY
	);
	ksort( $crossover_meta );
	$crossover_result['pages'][ $crossover_page->post_name ] = array(
		'id'      => $crossover_page->ID,
		'url'     => get_permalink( $crossover_page ),
		'content' => md5( $crossover_page->post_content ),
		'meta'    => array_map( static fn( $values ) => md5( implode( "\0", $values ) ), $crossover_meta ),
		'post'    => md5( wp_json_encode( array( $crossover_page->post_title, $crossover_page->post_status, $crossover_page->post_date, $crossover_page->post_excerpt, $crossover_page->post_parent ) ) ),
	);
}
// Revisions and the trash are the safety net itself, so they may grow.
$crossover_result['posts'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type NOT IN ( 'revision', 'wp_global_styles' ) AND post_status NOT IN ( 'trash', 'auto-draft' )" );

$crossover_styles           = WP_Theme_JSON_Resolver::get_user_data()->get_settings();
$crossover_result['styles'] = md5( wp_json_encode( $crossover_styles ) );
$crossover_result['ours']   = substr_count( wp_json_encode( $crossover_styles ), '"cx-' );
echo wp_json_encode( $crossover_result, JSON_UNESCAPED_SLASHES ), "\n";
