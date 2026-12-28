<?php
/**
 * Writes content that is already on the site, and looks for content that uses something.
 *
 * @package Crossover
 */

namespace Crossover\Run;

defined( 'ABSPATH' ) || exit;

/**
 * Small helpers around the posts table.
 */
final class Store {

	/**
	 * Runs something without the HTML filters of WordPress.
	 *
	 * Only for content that already is on this site and is moved or put back: it was filtered when its author saved
	 * it, and filtering it again with the rights of somebody else would destroy a part of it.
	 *
	 * @param callable $work Work.
	 * @return mixed Its result.
	 */
	public static function unfiltered( callable $work ) {
		$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		// Since WordPress 7.0 the CSS of single blocks has a filter of its own.
		$strips_css = has_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks' );
		if ( $filtered ) {
			kses_remove_filters();
		}
		if ( false !== $strips_css ) {
			remove_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks', $strips_css );
		}
		try {
			return $work();
		} finally {
			if ( $filtered ) {
				kses_init_filters();
			}
			if ( false !== $strips_css ) {
				add_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks', $strips_css );
			}
		}
	}

	/**
	 * Replaces the content of a post. The caller has to write the page template afterwards.
	 *
	 * @param int    $post_id Post.
	 * @param string $content Content that already is on this site.
	 * @return int|\WP_Error
	 */
	public static function put( int $post_id, string $content ) {
		return self::unfiltered(
			static fn() => wp_update_post(
				wp_slash(
					array(
						'ID'            => $post_id,
						'post_content'  => $content,
						// WordPress refuses to save a page whose template is not in the theme any more.
						'page_template' => 'default',
					)
				),
				true
			)
		);
	}

	/**
	 * Writes the page template.
	 *
	 * @param int         $post_id  Post.
	 * @param string|null $template Template, null when the post had no such field.
	 */
	public static function put_template( int $post_id, ?string $template ): void {
		if ( null === $template ) {
			delete_post_meta( $post_id, '_wp_page_template' );
		} else {
			update_post_meta( $post_id, '_wp_page_template', wp_slash( $template ) );
		}
	}

	/**
	 * Whether any content contains one of the texts. Work in the trash counts too, because it can come back.
	 *
	 * @param string[] $texts  Texts.
	 * @param int      $except Post that does not count.
	 * @param string   $type   `styles` for the global styles only, `content` for everything else.
	 */
	public static function contains( array $texts, int $except = 0, string $type = 'content' ): bool {
		global $wpdb;
		$widgets = 'content' === $type ? wp_json_encode( array_column( array_filter( (array) get_option( 'widget_block', array() ), 'is_array' ), 'content' ), JSON_UNESCAPED_SLASHES ) : '';
		foreach ( $texts as $text ) {
			// Blocks in widget areas are not posts.
			if ( false !== strpos( stripslashes( (string) $widgets ), $text ) ) {
				return true;
			}
			$like = '%' . $wpdb->esc_like( $text ) . '%';
			if ( 'styles' === $type ) {
				$query = $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = 'wp_global_styles' AND post_content LIKE %s LIMIT 1", $like );
			} else {
				$query = $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type NOT IN ( 'revision', 'wp_global_styles' ) AND post_status <> 'auto-draft' AND ID <> %d AND post_content LIKE %s LIMIT 1", $except, $like );
			}
			if ( $wpdb->get_var( $query ) ) { // phpcs:ignore WordPress.DB -- Prepared above; an old answer would be wrong here.
				return true;
			}
		}
		return false;
	}
}
