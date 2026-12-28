<?php
/**
 * Lets Elementor print without side effects.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor writes caches while it prints: a CSS file for each page and the HTML of its elements. Made on the command
 * line, those of older versions have no rules for phones, and visitors would get them until somebody saves the page.
 * So everything that is written here is thrown away, and the next visitor makes Elementor write it again.
 */
final class Printer {

	/**
	 * Prints something and removes the caches that were written meanwhile. Caches from before stay.
	 *
	 * @param callable $work Work.
	 * @return mixed Its result.
	 */
	public static function run( callable $work ) {
		// Elementor switches this on while it prints a page, and leaves it on when a widget stops with an error.
		$filter  = 'elementor/element/should_render_shortcode';
		$was_set = has_filter( $filter, '__return_true' );

		$files = array();
		$posts = array();
		$file  = static function ( $css ) use ( &$files ) {
			$files[] = array( $css, $css->get_meta( 'status' ), $css->get_meta( 'time' ) );
		};
		$cache = static function ( $meta_id, $post_id, $key ) use ( &$posts ) {
			if ( '_elementor_element_cache' === $key ) {
				$posts[ (int) $post_id ] = true;
			}
		};
		add_action( 'elementor/css-file/before_enqueue', $file );
		add_action( 'added_post_meta', $cache, 10, 3 );
		add_action( 'updated_post_meta', $cache, 10, 3 );
		try {
			return $work();
		} finally {
			remove_action( 'elementor/css-file/before_enqueue', $file );
			remove_action( 'added_post_meta', $cache );
			remove_action( 'updated_post_meta', $cache );
			if ( false === $was_set ) {
				remove_filter( $filter, '__return_true' );
			}
			foreach ( $files as list( $css, $status, $time ) ) {
				if ( $css->get_meta( 'status' ) !== $status || $css->get_meta( 'time' ) !== $time ) {
					$css->delete();
				}
			}
			foreach ( array_keys( $posts ) as $post_id ) {
				delete_post_meta( $post_id, '_elementor_element_cache' );
			}
		}
	}
}
