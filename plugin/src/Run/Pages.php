<?php
/**
 * Finds the pages made with Elementor.
 *
 * @package Crossover
 */

namespace Crossover\Run;

defined( 'ABSPATH' ) || exit;

/**
 * Pages that can be converted, and those whose blocks are already live.
 */
final class Pages {

	/**
	 * Public post types; templates of Elementor are converted together with the pages that use them.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'elementor_library', 'e-landing-page', 'e-floating-buttons' ) );
		/**
		 * Post types whose Elementor pages are offered.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( (array) apply_filters( 'crossover_post_types', array_values( $types ) ) );
	}

	/**
	 * Finds pages.
	 *
	 * @param array<string, mixed> $args More arguments for WP_Query.
	 */
	public static function find( array $args = array() ): \WP_Query {
		return new \WP_Query(
			$args + array(
				'post_type'           => self::types(),
				'post_status'         => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'      => 20,
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
				'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Elementor marks its pages only in meta.
					'relation' => 'OR',
					array(
						'key'   => '_elementor_edit_mode',
						'value' => 'builder',
					),
					array(
						'key'     => Migrator::BACKUP,
						'compare' => 'EXISTS',
					),
				),
			)
		);
	}

	/**
	 * Ids of all pages the current user may edit.
	 *
	 * @param string $search Words to look for.
	 * @return int[]
	 */
	public static function all( string $search = '' ): array {
		$ids = self::find(
			array(
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				's'              => $search,
			)
		)->posts;
		_prime_post_caches( $ids, false, false );
		return array_values( array_filter( array_map( 'intval', $ids ), static fn( $id ) => current_user_can( 'edit_post', $id ) ) );
	}
}
