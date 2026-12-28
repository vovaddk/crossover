<?php
/**
 * Saved templates and global widgets as synced patterns.
 *
 * @package Crossover
 */

namespace Crossover\Run;

use Crossover\Convert\Registry;
use Crossover\Elementor\Page;
use Crossover\Style\GlobalStyles;

defined( 'ABSPATH' ) || exit;

/**
 * One Elementor template becomes one pattern, no matter how many pages use it, so it is still edited in one place.
 */
final class Patterns {

	const SOURCE = '_crossover_template';
	const OWNERS = '_crossover_pages';
	const DEPTH  = 4;

	/**
	 * Templates an element list refers to.
	 *
	 * @param array<int, mixed> $elements Raw elements.
	 * @return int[]
	 */
	public static function used( array $elements ): array {
		$found = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$found[] = self::template_of( $element );
			$found   = array_merge( $found, self::used( is_array( $element['elements'] ?? null ) ? $element['elements'] : array() ) );
		}
		return array_values( array_unique( array_filter( $found ) ) );
	}

	/**
	 * Template an element refers to: a global widget, the Template widget, or a V4 component.
	 *
	 * @param array<string, mixed> $element Raw element.
	 */
	public static function template_of( array $element ): int {
		$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
		switch ( $element['widgetType'] ?? '' ) {
			case 'global':
				return (int) ( $element['templateID'] ?? 0 );
			case 'template':
				return (int) ( is_scalar( $settings['template_id'] ?? null ) ? $settings['template_id'] : 0 );
			case 'e-component':
				$instance = $settings['component_instance']['value'] ?? array();
				$id       = $instance['component_id']['value'] ?? 0;
				// An instance with its own texts is not the same as the component.
				return empty( $instance['overrides']['value'] ) && is_numeric( $id ) ? (int) $id : 0;
		}
		return 0;
	}

	/**
	 * Patterns that already exist, 0 for planned ones.
	 *
	 * @param array<int, mixed> $elements Raw elements.
	 * @return array<int, int>
	 */
	public static function known( array $elements ): array {
		$map = array();
		foreach ( self::used( $elements ) as $template ) {
			if ( ! is_wp_error( Page::load( $template ) ) && self::may_use( $template ) ) {
				$map[ $template ] = self::find( $template );
			}
		}
		return $map;
	}

	/**
	 * Creates missing patterns.
	 *
	 * @param array<int, mixed> $elements Raw elements.
	 * @param int               $owner    Page that needs them.
	 * @param Registry          $registry Converters.
	 * @param int               $depth    Protects from templates that contain each other.
	 * @return array<int, int> Template => pattern.
	 */
	public static function ensure( array $elements, int $owner, Registry $registry, int $depth = 0 ): array {
		$map = array();
		foreach ( self::used( $elements ) as $template ) {
			$page = Page::load( $template );
			if ( is_wp_error( $page ) || $depth >= self::DEPTH || ! self::may_use( $template ) ) {
				continue;
			}
			$pattern = self::find( $template );
			// Also for a pattern that is there already: this page needs the patterns inside it too.
			$inner  = self::ensure( $page->elements, $owner, $registry, $depth + 1 );
			$mark   = self::mark( $template );
			$is_old = $pattern && get_post_meta( $pattern, Migrator::DATA, true ) !== $mark && ! Migrator::is_edited( $pattern );
			if ( current_user_can( 'publish_posts' ) && ( ! $pattern || ( $is_old && self::may_rewrite( $pattern ) ) ) ) {
				$written = self::write( $page, $pattern, $registry, $inner );
				if ( ! $written ) {
					continue;
				}
				$pattern = $written;
				update_post_meta( $pattern, Migrator::DATA, $mark );
			}
			if ( $pattern ) {
				$map[ $template ] = $pattern;
				if ( ! in_array( (string) $owner, get_post_meta( $pattern, self::OWNERS, false ), true ) ) {
					add_post_meta( $pattern, self::OWNERS, $owner );
				}
			}
		}
		return $map;
	}

	/**
	 * Whether the content of a template may become a pattern that everybody can see.
	 *
	 * @param int $template Template.
	 */
	private static function may_use( int $template ): bool {
		$post = get_post( $template );
		if ( ! $post || ! in_array( $post->post_type, array( 'elementor_library', 'elementor_component' ), true ) || ! current_user_can( 'read_post', $template ) ) {
			return false;
		}
		// Elementor shows nothing in place of a protected template, and a pattern has no password.
		return '' === $post->post_password;
	}

	/**
	 * Whether a pattern may follow its template now. A pattern on a page that is already live changes for visitors at
	 * once, and a user with fewer rights than its author could lose code or presets.
	 *
	 * @param int $pattern Pattern.
	 */
	private static function may_rewrite( int $pattern ): bool {
		foreach ( get_post_meta( $pattern, self::OWNERS, false ) as $owner ) {
			if ( get_post_meta( (int) $owner, Migrator::BACKUP, true ) ) {
				return false;
			}
		}
		return current_user_can( 'edit_post', $pattern )
			&& ( (int) get_post_field( 'post_author', $pattern ) === get_current_user_id() || ( current_user_can( 'unfiltered_html' ) && current_user_can( 'edit_theme_options' ) ) );
	}

	/**
	 * Whether a pattern misses later changes of its template, because somebody has edited it or a live page shows it.
	 *
	 * @param int $pattern  Pattern.
	 * @param int $template Template.
	 */
	public static function is_behind( int $pattern, int $template ): bool {
		return get_post_meta( $pattern, Migrator::DATA, true ) !== self::mark( $template );
	}

	/**
	 * What a pattern was made from: the template as it is now and this version of the converters.
	 *
	 * @param int $template Template.
	 */
	private static function mark( int $template ): string {
		return CROSSOVER_VERSION . '-' . Migrator::data_of( $template );
	}

	/**
	 * Writes the pattern of a template.
	 *
	 * @param Page            $page     Template.
	 * @param int             $pattern  Pattern to write into, 0 for a new one.
	 * @param Registry        $registry Converters.
	 * @param array<int, int> $inner    Patterns the template itself uses.
	 */
	private static function write( Page $page, int $pattern, Registry $registry, array $inner ): int {
		$template   = $page->post->ID;
		$conversion = Conversion::of( $page, $registry, $inner );
		if ( current_user_can( 'edit_theme_options' ) ) {
			GlobalStyles::add( $conversion->presets, $conversion->referenced, $template );
		}
		$written = wp_insert_post(
			wp_slash(
				array(
					'ID'           => $pattern,
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => $page->post->post_title,
					'post_content' => $conversion->content,
				)
			)
		);
		if ( $written ) {
			update_post_meta( $written, self::SOURCE, $template );
			update_post_meta( $written, Migrator::REPORT, wp_slash( (string) wp_json_encode( $conversion->report ) ) );
			Migrator::seal( $written );
			GlobalStyles::settle( $conversion->referenced, $template );
		}
		return $written;
	}

	/**
	 * Forgets a page and removes the patterns nobody needs any more. Patterns that somebody has edited or uses in
	 * other content stay.
	 *
	 * @param int $owner  Page.
	 * @param int $except Post that is just being deleted.
	 */
	public static function release( int $owner, int $except = 0 ): void {
		$patterns = get_posts(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => self::OWNERS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once per rollback.
				'meta_value'  => (string) $owner, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Runs once per rollback.
			)
		);
		foreach ( $patterns as $pattern ) {
			delete_post_meta( $pattern, self::OWNERS, $owner );
		}
		$patterns = array_filter( $patterns, static fn( $pattern ) => ! get_post_meta( $pattern, self::OWNERS, false ) && ! Migrator::is_edited( $pattern ) );
		do {
			// A pattern inside another one is free only after the outer one is gone.
			$removed = false;
			foreach ( $patterns as $index => $pattern ) {
				if ( Store::contains( array( '"ref":' . $pattern . ',', '"ref":' . $pattern . '}' ), $except ) ) {
					continue;
				}
				$template = (int) get_post_meta( $pattern, self::SOURCE, true );
				wp_delete_post( $pattern, true );
				GlobalStyles::release( $template, $except );
				unset( $patterns[ $index ] );
				$removed = true;
			}
		} while ( $removed );
	}

	/**
	 * Pattern of a template.
	 *
	 * @param int $template Template.
	 */
	private static function find( int $template ): int {
		$found = get_posts(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed key.
				'meta_value'  => (string) $template, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One indexed key.
			)
		);
		return $found ? (int) $found[0] : 0;
	}
}
