<?php
/**
 * Copies the site-wide look of Elementor into the global styles.
 *
 * @package Crossover
 */

namespace Crossover\Style;

use Crossover\Block\Appearance;
use Crossover\Elementor\Kit;
use Crossover\Run\Lock;

defined( 'ABSPATH' ) || exit;

/**
 * Site Settings of Elementor style the whole site: body, links, headings. This is never done on its own, because it
 * changes every page, not only the converted one.
 */
final class SiteLook {

	/**
	 * Option with the values before and after.
	 */
	const OPTION = 'crossover_site_look';

	/**
	 * Values as a part of theme.json: list of path and value.
	 *
	 * @return array<int, array{0: string[], 1: string}>
	 */
	public static function values(): array {
		$kit    = Kit::active();
		$tokens = new Tokens( $kit, false );
		$values = array();
		foreach ( $kit->elements() as $name => $style ) {
			$base = 'body' === $name ? array( 'styles' ) : array( 'styles', 'elements', $name );
			foreach ( $style->all() as $property => $value ) {
				if ( ! isset( Appearance::MAP[ $property ] ) ) {
					continue;
				}
				$css      = $tokens->css( $value );
				$values[] = array( array_merge( $base, Appearance::MAP[ $property ][0] ), 'font-family' === $property ? Tokens::font_stack( $css ) : $css );
			}
		}
		return $values;
	}

	/**
	 * Writes the look into the global styles of the site.
	 *
	 * @return int|\WP_Error Number of values.
	 */
	public static function adopt() {
		// The same lock as for pages: both write the global styles.
		return Lock::run( 'pages', array( self::class, 'copy' ) );
	}

	/**
	 * Does the work of adopt().
	 *
	 * @return int|\WP_Error
	 */
	public static function copy() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new \WP_Error( 'crossover_forbidden', __( 'You are not allowed to change the global styles.', 'crossover' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( self::is_adopted() ) {
			return new \WP_Error( 'crossover_adopted', __( 'The look of the site was already copied. Take it back first.', 'crossover' ), array( 'status' => 409 ) );
		}
		$values = self::values();
		if ( ! $values ) {
			return 0;
		}
		$data   = json_decode( GlobalStyles::stored(), true );
		$data   = is_array( $data ) ? $data : array();
		$memory = array();
		foreach ( $values as list( $path, $value ) ) {
			$memory[] = array( $path, _wp_array_get( $data, $path ), $value );
		}
		// The way back is stored first. If PHP stops in between, going back finds nothing to change and does no harm.
		self::remember( $memory );
		$stored = GlobalStyles::change(
			static function ( array $data ) use ( $values ) {
				foreach ( $values as list( $path, $value ) ) {
					_wp_array_set( $data, $path, $value );
				}
				return $data;
			}
		);
		if ( ! $stored ) {
			self::remember( array() );
			return new \WP_Error( 'crossover_presets', __( 'The global styles could not be saved.', 'crossover' ), array( 'status' => 500 ) );
		}
		return count( $memory );
	}

	/**
	 * Whether the look was copied into the styles of the current theme.
	 */
	public static function is_adopted(): bool {
		return ! empty( self::memories()[ get_stylesheet() ] );
	}

	/**
	 * Values before and after, by theme.
	 *
	 * @return array<string, array<int, array{0: string[], 1: mixed, 2: string}>>
	 */
	private static function memories(): array {
		$memories = get_option( self::OPTION, array() );
		return is_array( $memories ) ? $memories : array();
	}

	/**
	 * Stores the values for the current theme.
	 *
	 * @param array<int, array{0: string[], 1: mixed, 2: string}> $memory Values, none to forget them.
	 */
	private static function remember( array $memory ): void {
		$memories                     = self::memories();
		$memories[ get_stylesheet() ] = $memory;
		update_option( self::OPTION, array_filter( $memories ), false );
	}

	/**
	 * Puts the old values back. Values that somebody has changed since then stay.
	 *
	 * @return true|\WP_Error
	 */
	public static function restore() {
		return Lock::run( 'pages', array( self::class, 'put_back' ) );
	}

	/**
	 * Does the work of restore().
	 *
	 * @return true|\WP_Error
	 */
	public static function put_back() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new \WP_Error( 'crossover_forbidden', __( 'You are not allowed to change the global styles.', 'crossover' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$memory = self::memories()[ get_stylesheet() ] ?? array();
		$stored = GlobalStyles::change(
			static function ( array $data ) use ( $memory ) {
				foreach ( $memory as list( $path, $before, $written ) ) {
					if ( _wp_array_get( $data, $path ) === $written ) {
						$data = self::put( $data, $path, $before );
					}
				}
				return $data;
			}
		);
		if ( ! $stored ) {
			return new \WP_Error( 'crossover_presets', __( 'The global styles could not be saved.', 'crossover' ), array( 'status' => 500 ) );
		}
		self::remember( array() );
		return true;
	}

	/**
	 * Sets a value, or removes it together with groups that become empty.
	 *
	 * @param array<string, mixed> $data  Styles.
	 * @param string[]             $path  Path.
	 * @param mixed                $value Value, null to remove.
	 * @return array<string, mixed>
	 */
	private static function put( array $data, array $path, $value ): array {
		$key = array_shift( $path );
		if ( ! $path ) {
			$data[ $key ] = $value;
		} else {
			$data[ $key ] = self::put( is_array( $data[ $key ] ?? null ) ? $data[ $key ] : array(), $path, $value );
		}
		if ( null === $data[ $key ] || array() === $data[ $key ] ) {
			unset( $data[ $key ] );
		}
		return $data;
	}
}
