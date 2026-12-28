<?php
/**
 * What this WordPress, its blocks and its theme can do.
 *
 * @package Crossover
 */

namespace Crossover\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Asks WordPress itself instead of comparing version numbers.
 */
class Features {

	/**
	 * Whether WordPress changes plain font sizes to ones that grow with the screen.
	 */
	public function fluid_sizes(): bool {
		return (bool) wp_get_global_settings( array( 'typography', 'fluid' ) );
	}

	/**
	 * Whether a block supports a design feature.
	 *
	 * @param string   $name Block name.
	 * @param string[] $path Path inside `supports`.
	 */
	public function supports( string $name, array $path ): bool {
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$value = $type ? $type->supports : array();
		foreach ( $path as $index => $step ) {
			if ( ! is_array( $value ) ) {
				// `color: true` switches on everything below it.
				return true === $value && $index > 0;
			}
			$value = $value[ $step ] ?? ( $value[ '__experimental' . ucfirst( $step ) ] ?? ( 'color' === $path[0] && in_array( $step, array( 'text', 'background' ), true ) ) );
		}
		return (bool) $value;
	}

	/**
	 * Whether a block type writes this feature into its markup by itself.
	 *
	 * @param string $name    Block name.
	 * @param string $group   Feature group, for example `typography`.
	 * @param string $feature Feature inside the group.
	 */
	public function skips( string $name, string $group, string $feature = '' ): bool {
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$group = 'border' === $group ? '__experimentalBorder' : $group;
		$skip  = $type && isset( $type->supports[ $group ]['__experimentalSkipSerialization'] ) ? $type->supports[ $group ]['__experimentalSkipSerialization'] : false;
		return true === $skip || ( is_array( $skip ) && in_array( $feature, $skip, true ) );
	}

	/**
	 * Whether one block can have its own hover look.
	 *
	 * @param string $name Block name.
	 */
	public function hover( string $name ): bool {
		$known = constant( 'WP_Theme_JSON::VALID_BLOCK_PSEUDO_SELECTORS' );
		return in_array( ':hover', $known[ $name ] ?? array(), true );
	}

	/**
	 * Whether the theme can use presets, so that shared values live in one place.
	 */
	public function presets(): bool {
		return wp_theme_has_theme_json();
	}

	/**
	 * Screen widths up to which WordPress applies phone and tablet styles.
	 *
	 * @return array{mobile: int, tablet: int}
	 */
	public function breakpoints(): array {
		$settings = wp_get_global_settings( array( 'viewport' ) );
		$pixels   = static function ( $value, int $fallback ) {
			if ( ! is_string( $value ) || ! preg_match( '/^([\d.]+)(px|em|rem)$/', $value, $match ) ) {
				return $fallback;
			}
			return (int) round( (float) $match[1] * ( 'px' === $match[2] ? 1 : 16 ) );
		};
		return array(
			'mobile' => $pixels( $settings['mobile'] ?? null, 480 ),
			'tablet' => $pixels( $settings['tablet'] ?? null, 782 ),
		);
	}

	/**
	 * Whether the Icon block can show an icon.
	 *
	 * @param string $name Icon with its collection, for example `core/check`.
	 */
	public function icon( string $name ): bool {
		return \WP_Icons_Registry::get_instance()->is_registered( $name );
	}
}
