<?php
/**
 * Turns values of Elementor controls into CSS values.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Everything here comes from stored page data, so each value is checked before it may reach a style.
 */
final class Css {

	const LENGTH = '/^-?\d*\.?\d+(px|em|rem|%|vw|vh|vmin|vmax|svh|dvh|ch|fr|deg)?$/';

	/**
	 * A number with its unit, for example `{ size: 20, unit: px }` => `20px`.
	 *
	 * @param mixed $value Slider value.
	 */
	public static function size( $value ): ?string {
		if ( is_numeric( $value ) ) {
			return self::number( $value ) . 'px';
		}
		if ( ! is_array( $value ) || ! isset( $value['size'] ) || '' === $value['size'] ) {
			return null;
		}
		$unit = isset( $value['unit'] ) && is_string( $value['unit'] ) ? $value['unit'] : 'px';
		if ( 'custom' === $unit ) {
			return self::expression( $value['size'] );
		}
		if ( ! is_numeric( $value['size'] ) || ! preg_match( '/^[a-z%]{0,5}$/', $unit ) ) {
			return null;
		}
		return self::with_unit( $value['size'], $unit );
	}

	/**
	 * Four sides, for example padding.
	 *
	 * @param mixed    $value Dimensions value.
	 * @param string[] $names Names of the result in the order top, right, bottom, left.
	 * @return array<string, string>
	 */
	public static function sides( $value, array $names = array( 'top', 'right', 'bottom', 'left' ) ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$unit  = isset( $value['unit'] ) && is_string( $value['unit'] ) ? $value['unit'] : 'px';
		$sides = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $index => $side ) {
			$size = $value[ $side ] ?? '';
			if ( 'custom' === $unit ) {
				$size = self::expression( $size );
			} elseif ( is_numeric( $size ) && preg_match( '/^[a-z%]{0,5}$/', $unit ) ) {
				$size = self::with_unit( $size, $unit );
			} else {
				$size = null;
			}
			if ( null !== $size ) {
				$sides[ $names[ $index ] ] = $size;
			}
		}
		return $sides;
	}

	/**
	 * A colour: hex, rgb(), hsl() or a name.
	 *
	 * @param mixed $value Colour value.
	 */
	public static function color( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = strtolower( trim( $value ) );
		if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value ) ) {
			return 4 === strlen( $value ) ? '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3] : $value;
		}
		if ( preg_match( '/^(rgb|hsl)a?\([\d\s.,%\/deg-]+\)$/', $value ) || preg_match( '/^[a-z]{3,20}$/', $value ) ) {
			return $value;
		}
		return null;
	}

	/**
	 * A box shadow.
	 *
	 * @param mixed $value    Shadow value.
	 * @param bool  $is_inset Whether the shadow is inside the box.
	 */
	public static function shadow( $value, bool $is_inset = false ): ?string {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$color = self::color( $value['color'] ?? '' );
		$parts = array();
		foreach ( array( 'horizontal', 'vertical', 'blur', 'spread' ) as $key ) {
			$parts[] = self::number( is_numeric( $value[ $key ] ?? null ) ? $value[ $key ] : 0 ) . 'px';
		}
		return implode( ' ', $parts ) . ' ' . ( $color ?? 'rgba(0,0,0,0.5)' ) . ( $is_inset ? ' inset' : '' );
	}

	/**
	 * A free expression such as `calc(100% - 20px)`. Anything that could leave the property is refused.
	 *
	 * @param mixed $value Text typed by the author.
	 */
	public static function expression( $value ): ?string {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		if ( preg_match( self::LENGTH, $value ) || in_array( $value, array( 'auto', 'fit-content', 'min-content', 'max-content' ), true ) ) {
			return $value;
		}
		return preg_match( '/^(calc|min|max|clamp)\([\w\s.,%+*\/()-]+\)$/', $value ) && false === stripos( $value, 'url' ) ? $value : null;
	}

	/**
	 * One of the allowed words, or null.
	 *
	 * @param mixed    $value   Text.
	 * @param string[] $allowed Allowed words.
	 */
	public static function keyword( $value, array $allowed ): ?string {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : null;
	}

	/**
	 * A font family name without anything that could end the declaration.
	 *
	 * @param mixed $value Font name.
	 */
	public static function font( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( preg_replace( '/[^\p{L}\p{N} _,-]/u', '', $value ) );
		return '' === $value ? null : $value;
	}

	/**
	 * Adds two lengths. Different units become a calc() expression.
	 *
	 * @param string $first  CSS length.
	 * @param string $second CSS length.
	 */
	public static function add( string $first, string $second ): string {
		if ( self::is_zero( $first ) ) {
			return $second;
		}
		if ( self::is_zero( $second ) ) {
			return $first;
		}
		$pattern = '/^(-?[\d.]+)([a-z%]+)$/';
		if ( preg_match( $pattern, $first, $a ) && preg_match( $pattern, $second, $b ) && $a[2] === $b[2] ) {
			return self::with_unit( (float) $a[1] + (float) $b[1], $a[2] );
		}
		return 'calc(' . $first . ' + ' . $second . ')';
	}

	/**
	 * Whether a length is zero in any unit.
	 *
	 * @param string|null $value CSS length.
	 */
	public static function is_zero( ?string $value ): bool {
		return null !== $value && (bool) preg_match( '/^-?0*\.?0+[a-z%]*$/', $value );
	}

	/**
	 * Pixels of a length, when it is written in pixels, em or rem.
	 *
	 * @param string|null $value CSS length.
	 */
	public static function pixels( ?string $value ): ?float {
		if ( null === $value || ! preg_match( '/^(-?[\d.]+)(px|em|rem)?$/', $value, $match ) ) {
			return null;
		}
		return (float) $match[1] * ( in_array( $match[2] ?? 'px', array( 'em', 'rem' ), true ) ? 16 : 1 );
	}

	/**
	 * Number without a useless fraction.
	 *
	 * @param int|float|string $value Number.
	 */
	public static function number( $value ): string {
		return rtrim( rtrim( number_format( (float) $value, 4, '.', '' ), '0' ), '.' );
	}

	/**
	 * Number and unit. Zero has no unit.
	 *
	 * @param int|float|string $value Number.
	 * @param string           $unit  Unit.
	 */
	private static function with_unit( $value, string $unit ): string {
		$number = self::number( $value );
		return in_array( $number, array( '0', '-0' ), true ) ? '0' : $number . $unit;
	}
}
