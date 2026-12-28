<?php
/**
 * Presets of the site and the pages that need them.
 *
 * @package Crossover
 */

namespace Crossover\Style;

use Crossover\Run\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Presets are added to the user part of the global styles, the same place the Site Editor writes to.
 * They stay when this plugin is removed. Nothing the owner of the site has set is ever changed.
 */
final class GlobalStyles {

	const OPTION = 'crossover_presets';

	/**
	 * Where each kind lives in the settings, and the name of its value.
	 */
	const PLACES = array(
		Tokens::COLOR   => array( array( 'color', 'palette' ), 'color' ),
		Tokens::SIZE    => array( array( 'typography', 'fontSizes' ), 'size' ),
		Tokens::FAMILY  => array( array( 'typography', 'fontFamilies' ), 'fontFamily' ),
		Tokens::SPACING => array( array( 'spacing', 'spacingSizes' ), 'size' ),
	);

	/**
	 * Presets of the theme and of the user.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function existing(): array {
		$found = array();
		$fluid = (bool) wp_get_global_settings( array( 'typography', 'fluid' ) );
		foreach ( self::PLACES as $kind => list( $path, $field ) ) {
			$origins = wp_get_global_settings( $path );
			foreach ( array( 'custom', 'theme' ) as $origin ) {
				foreach ( is_array( $origins[ $origin ] ?? null ) ? $origins[ $origin ] : array() as $preset ) {
					// In a theme with fluid type a size changes with the screen unless it says that it does not.
					$changes = ! empty( $preset['fluid'] ) || ( $fluid && Tokens::SIZE === $kind && false !== ( $preset['fluid'] ?? null ) );
					if ( isset( $preset['slug'], $preset[ $field ] ) && is_string( $preset[ $field ] ) && ! $changes ) {
						$found[ $kind ][ $preset['slug'] ] = $preset[ $field ];
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Adds presets and remembers which page needs them.
	 *
	 * @param array<string, array<string, array{name: string, value: string}>> $presets    New presets.
	 * @param string[]                                                         $referenced All our presets the page uses.
	 * @param int                                                              $owner      Source page.
	 * @return bool Whether everything was stored.
	 */
	public static function add( array $presets, array $referenced, int $owner ): bool {
		$stored = true;
		if ( $presets ) {
			$stored = self::change(
				static function ( array $data ) use ( $presets ) {
					foreach ( $presets as $kind => $rows ) {
						list( $path, $field ) = self::PLACES[ $kind ];
						$path                 = array_merge( array( 'settings' ), $path, array( 'custom' ) );
						$known                = _wp_array_get( $data, $path, array() );
						$known                = is_array( $known ) ? $known : array();
						foreach ( $rows as $slug => $row ) {
							if ( in_array( $slug, array_column( $known, 'slug' ), true ) ) {
								continue;
							}
							$preset = array(
								'name' => $row['name'],
								'slug' => $slug,
								$field => $row['value'],
							);
							if ( Tokens::SIZE === $kind ) {
								$preset['fluid'] = false;
							}
							$known[] = $preset;
						}
						_wp_array_set( $data, $path, $known );
					}
					return $data;
				}
			);
		}
		if ( ! $stored ) {
			return false;
		}
		$owners = self::owners();
		foreach ( $referenced as $preset ) {
			$owners[ $preset ] = array_values( array_unique( array_merge( $owners[ $preset ] ?? array(), array( $owner ) ) ) );
		}
		self::own( $owners );
		return true;
	}

	/**
	 * Makes a page the owner of exactly these presets, and removes those that nobody needs any more.
	 *
	 * Ownership only says which presets this plugin may remove at all. A person may have used one somewhere else, so
	 * the content of the whole site is searched before that. Call this after the new content is stored.
	 *
	 * @param string[] $referenced Our presets the page uses, as `kind/slug`.
	 * @param int      $owner      Source page.
	 * @param int      $except     Post that is just being deleted.
	 */
	public static function settle( array $referenced, int $owner, int $except = 0 ): void {
		self::settle_theme( get_stylesheet(), $referenced, $owner, $except );
	}

	/**
	 * Forgets a page in the global styles of every theme.
	 *
	 * @param int $owner  Source page.
	 * @param int $except Post that is just being deleted.
	 */
	public static function release( int $owner, int $except = 0 ): void {
		foreach ( array_keys( self::all_owners() ) as $theme ) {
			self::settle_theme( (string) $theme, array(), $owner, $except );
		}
	}

	/**
	 * Does the work of settle() for one theme.
	 *
	 * @param string   $theme      Theme.
	 * @param string[] $referenced Our presets the page uses.
	 * @param int      $owner      Source page.
	 * @param int      $except     Post that does not count.
	 */
	private static function settle_theme( string $theme, array $referenced, int $owner, int $except ): void {
		$owners = self::owners( $theme );
		$unused = array();
		foreach ( $owners as $preset => $pages ) {
			if ( in_array( $preset, $referenced, true ) || ! in_array( $owner, $pages, true ) ) {
				continue;
			}
			$owners[ $preset ] = array_values( array_diff( $pages, array( $owner ) ) );
			if ( $owners[ $preset ] ) {
				continue;
			}
			unset( $owners[ $preset ] );
			$slug = explode( '/', $preset, 2 )[1];
			if ( ! Store::contains( array( $slug ), $except ) && ! Store::contains( array( '|' . $slug, '--' . $slug ), 0, 'styles' ) ) {
				$unused[] = $preset;
			}
		}
		self::own( $owners, $theme );
		self::remove( $unused, $theme );
	}

	/**
	 * Preset => pages that need it.
	 *
	 * @param string $theme Theme, the current one by default.
	 * @return array<string, int[]>
	 */
	public static function owners( string $theme = '' ): array {
		return self::all_owners()[ '' === $theme ? get_stylesheet() : $theme ] ?? array();
	}

	/**
	 * Owners by theme, because every theme has global styles of its own.
	 *
	 * @return array<string, array<string, int[]>>
	 */
	private static function all_owners(): array {
		$owners = get_option( self::OPTION, array() );
		return is_array( $owners ) ? array_filter( $owners, 'is_array' ) : array();
	}

	/**
	 * Stores the owners for a theme.
	 *
	 * @param array<string, int[]> $owners Owners.
	 * @param string               $theme  Theme, the current one by default.
	 */
	private static function own( array $owners, string $theme = '' ): void {
		$all = self::all_owners();

		$all[ '' === $theme ? get_stylesheet() : $theme ] = $owners;
		update_option( self::OPTION, array_filter( $all ), false );
	}

	/**
	 * Presets made by this plugin, in the form of a theme.json file.
	 *
	 * @return array<string, mixed>
	 */
	public static function export(): array {
		$data   = json_decode( self::stored(), true );
		$result = array(
			'$schema' => 'https://schemas.wp.org/trunk/theme.json',
			'version' => \WP_Theme_JSON::LATEST_SCHEMA,
		);
		foreach ( self::PLACES as list( $path ) ) {
			$known = _wp_array_get( is_array( $data ) ? $data : array(), array_merge( array( 'settings' ), $path, array( 'custom' ) ), array() );
			$ours  = array_filter( is_array( $known ) ? $known : array(), static fn( $preset ) => 0 === strpos( $preset['slug'] ?? '', Tokens::PREFIX ) );
			if ( $ours ) {
				_wp_array_set( $result, array_merge( array( 'settings' ), $path ), array_values( $ours ) );
			}
		}
		return $result;
	}

	/**
	 * Values that global styles set for the whole site: headings, text, links.
	 *
	 * @param callable $edit  Receives the data of the user global styles and returns the new data.
	 * @param string   $theme Theme, the current one by default.
	 * @return bool Whether it was stored.
	 */
	public static function change( callable $edit, string $theme = '' ): bool {
		self::forget_cache();
		if ( '' === $theme || get_stylesheet() === $theme ) {
			$post_id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		} else {
			$post_id = (int) ( \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme( $theme ) )['ID'] ?? 0 );
		}
		if ( $post_id ) {
			// The Site Editor may have saved since this request has read the styles.
			clean_post_cache( $post_id );
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return false;
		}
		$data = json_decode( $post->post_content, true );
		$data = is_array( $data ) ? $data : array();
		$data = array_merge(
			array(
				'version'                     => \WP_Theme_JSON::LATEST_SCHEMA,
				'isGlobalStylesUserThemeJSON' => true,
			),
			$data
		);
		$next = $edit( $data );
		if ( $next === $data ) {
			return true;
		}
		// Filters would drop the additional CSS of the site when the current user may not write CSS.
		$result = Store::unfiltered(
			static fn() => wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( wp_json_encode( $next ) ),
				),
				true
			)
		);
		self::forget_cache();
		return ! is_wp_error( $result );
	}

	/**
	 * User part of the global styles as stored.
	 */
	public static function stored(): string {
		$post_id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		return $post_id ? (string) get_post_field( 'post_content', $post_id, 'raw' ) : '';
	}

	/**
	 * Makes WordPress read the global styles again.
	 */
	public static function forget_cache(): void {
		wp_clean_theme_json_cache();
	}

	/**
	 * Removes presets by `kind/slug`.
	 *
	 * @param string[] $presets Presets.
	 * @param string   $theme   Theme.
	 */
	private static function remove( array $presets, string $theme ): void {
		if ( ! $presets ) {
			return;
		}
		self::change(
			static function ( array $data ) use ( $presets ) {
				foreach ( self::PLACES as $kind => list( $path ) ) {
					$path  = array_merge( array( 'settings' ), $path, array( 'custom' ) );
					$known = _wp_array_get( $data, $path );
					if ( ! is_array( $known ) ) {
						continue;
					}
					$kept = array_values(
						array_filter(
							$known,
							static fn( $preset ) => ! in_array( $kind . '/' . ( $preset['slug'] ?? '' ), $presets, true )
						)
					);
					if ( $kept ) {
						_wp_array_set( $data, $path, $kept );
						continue;
					}
					// An empty list would switch the group off in the editor, so the key goes away completely.
					list( $group, $name ) = array( $path[1], $path[2] );
					unset( $data['settings'][ $group ][ $name ]['custom'] );
					if ( empty( $data['settings'][ $group ][ $name ] ) ) {
						unset( $data['settings'][ $group ][ $name ] );
					}
					if ( empty( $data['settings'][ $group ] ) ) {
						unset( $data['settings'][ $group ] );
					}
					if ( empty( $data['settings'] ) ) {
						unset( $data['settings'] );
					}
				}
				return $data;
			},
			$theme
		);
	}
}
