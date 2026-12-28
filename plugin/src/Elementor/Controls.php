<?php
/**
 * Reads groups of Elementor controls into looks.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Typography, colours, spacing, borders, shadows and backgrounds have the same parts in every widget
 * and differ only in the name they start with.
 */
final class Controls {

	/**
	 * Typography of a widget: its own values over the site typography it refers to.
	 *
	 * @param Settings    $settings Settings.
	 * @param Kit         $kit      Site design.
	 * @param string      $name     Name of the group.
	 * @param Style       $style    Receives the values.
	 * @param string|null $fallback Site typography for a widget without its own.
	 */
	public static function typography( Settings $settings, Kit $kit, string $name, Style $style, ?string $fallback = null ): void {
		$link = $settings->site_value( $name . '_typography' );
		if ( null !== $link ) {
			$site = $kit->font( substr( $link, 11 ) );
			if ( $site ) {
				self::copy( $site, $style );
				$settings->handled( $name . '_*' );
				return;
			}
		}
		if ( '' !== $settings->text( $name . '_typography' ) ) {
			// A custom group replaces only what it sets; the site default stays underneath.
			$site = $fallback ? $kit->default_font( $fallback ) : null;
			if ( $site ) {
				self::copy( $site, $style );
			}
			self::typography_values( $settings, $name, $style );
			return;
		}
		$site = $fallback ? $kit->default_font( $fallback ) : null;
		if ( $site ) {
			self::copy( $site, $style );
		}
	}

	/**
	 * Own values of a typography group.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $name     Name of the group.
	 * @param Style    $style    Receives the values.
	 */
	public static function typography_values( Settings $settings, string $name, Style $style ): void {
		$settings->handled( $name . '_typography' );
		$style->set( 'font-family', Css::font( $settings->get( $name . '_font_family' ) ) );
		$style->set( 'font-weight', Css::keyword( (string) $settings->text( $name . '_font_weight' ), array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' ) ) );
		$style->set( 'text-transform', Css::keyword( $settings->get( $name . '_text_transform' ), array( 'uppercase', 'lowercase', 'capitalize', 'none' ) ) );
		$style->set( 'font-style', Css::keyword( $settings->get( $name . '_font_style' ), array( 'normal', 'italic', 'oblique' ) ) );
		$style->set( 'text-decoration', Css::keyword( $settings->get( $name . '_text_decoration' ), array( 'underline', 'overline', 'line-through', 'none' ) ) );
		self::size( $settings, $name . '_font_size', $style, 'font-size' );
		self::size( $settings, $name . '_line_height', $style, 'line-height' );
		self::size( $settings, $name . '_letter_spacing', $style, 'letter-spacing' );
	}

	/**
	 * A colour.
	 *
	 * @param Settings    $settings Settings.
	 * @param string      $key      Setting name.
	 * @param Style       $style    Receives the value.
	 * @param string      $property CSS property.
	 * @param string|null $fallback Reference to a site colour, or a colour.
	 * @param string      $scope    Device or state.
	 */
	public static function color( Settings $settings, string $key, Style $style, string $property, ?string $fallback = null, string $scope = 'desktop' ): void {
		$link = $settings->site_value( $key );
		$own  = Css::color( $settings->get( $key ) );
		$style->set( $property, $link ? '@' . $link : ( $own ?? $fallback ), $scope );
	}

	/**
	 * A length on every device.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $key      Setting name.
	 * @param Style    $style    Receives the values.
	 * @param string   $property CSS property.
	 */
	public static function size( Settings $settings, string $key, Style $style, string $property ): void {
		foreach ( $settings->devices( $key ) as $device => $value ) {
			$style->set( $property, Css::size( $value ), $device );
		}
	}

	/**
	 * Padding, margin, border width or corner radius on every device.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $key      Setting name.
	 * @param Style    $style    Receives the values.
	 * @param string   $property `padding`, `margin`, `border-width` or `border-radius`.
	 */
	public static function sides( Settings $settings, string $key, Style $style, string $property ): void {
		$names = array();
		if ( 'border-radius' === $property ) {
			$names = array( 'border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius' );
		} else {
			foreach ( Style::SIDES as $side ) {
				$names[] = 'border-width' === $property ? "border-$side-width" : "$property-$side";
			}
		}
		foreach ( $settings->devices( $key ) as $device => $value ) {
			$sides = Css::sides( $value, $names );
			if ( ! $sides && 'border-radius' === $property ) {
				$size  = Css::size( $value );
				$sides = $size ? array_fill_keys( $names, $size ) : array();
			}
			foreach ( $sides as $name => $size ) {
				$style->set( $name, $size, $device );
			}
		}
	}

	/**
	 * Border style, width and colour.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $name     Name of the group.
	 * @param Style    $style    Receives the values.
	 */
	public static function border( Settings $settings, string $name, Style $style ): void {
		$type = Css::keyword( $settings->get( $name . '_border' ), array( 'solid', 'double', 'dotted', 'dashed', 'groove', 'none' ) );
		if ( ! $type || 'none' === $type ) {
			return;
		}
		$style->set( 'border-style', $type );
		self::sides( $settings, $name . '_width', $style, 'border-width' );
		self::color( $settings, $name . '_color', $style, 'border-color' );
	}

	/**
	 * Box shadow.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $name     Name of the group.
	 * @param Style    $style    Receives the value.
	 */
	public static function shadow( Settings $settings, string $name, Style $style ): void {
		if ( '' === $settings->text( $name . '_box_shadow_type' ) ) {
			return;
		}
		$style->set( 'box-shadow', Css::shadow( $settings->get( $name . '_box_shadow', array() ), 'inset' === trim( $settings->text( $name . '_box_shadow_position' ) ) ) );
	}

	/**
	 * Background colour, image or gradient.
	 *
	 * @param Settings    $settings Settings.
	 * @param string      $name     Name of the group.
	 * @param Style       $style    Receives the values.
	 * @param string|null $fallback Colour of an element without its own.
	 */
	public static function background( Settings $settings, string $name, Style $style, ?string $fallback = null ): void {
		$type = $settings->text( $name . '_background' );
		if ( 'gradient' === $type ) {
			$gradient = self::gradient( $settings, $name );
			if ( $gradient ) {
				$style->set( 'background-gradient', $gradient );
				return;
			}
		}
		if ( ! in_array( $type, array( 'classic', 'gradient', 'video', 'slideshow' ), true ) ) {
			$style->set( 'background-color', $fallback );
			return;
		}
		self::color( $settings, $name . '_color', $style, 'background-color', $fallback );
		if ( 'classic' !== $type ) {
			return;
		}
		foreach ( $settings->devices( $name . '_image' ) as $device => $image ) {
			$url = self::image_url( $image );
			if ( $url ) {
				$style->set( 'background-image', $url, $device );
				$style->set( 'background-image-id', empty( $image['id'] ) || ! is_numeric( $image['id'] ) ? null : (string) (int) $image['id'], $device );
			}
		}
		if ( ! $style->has( 'background-image' ) ) {
			$settings->handled( $name . '_position*', $name . '_size*', $name . '_repeat*', $name . '_attachment' );
			return;
		}
		foreach ( Settings::DEVICES as $device => $suffix ) {
			$position = $settings->text( $name . '_position' . $suffix );
			if ( 'initial' === $position ) {
				$x        = Css::size( $settings->get( $name . '_xpos' . $suffix ) ) ?? '0';
				$y        = Css::size( $settings->get( $name . '_ypos' . $suffix ) ) ?? '0';
				$position = $x . ' ' . $y;
			}
			$style->set( 'background-position', preg_match( '/^[\w%. -]*$/', $position ) ? $position : null, $device );
			$size = $settings->text( $name . '_size' . $suffix );
			if ( 'initial' === $size ) {
				$size = ( Css::size( $settings->get( $name . '_bg_width' . $suffix ) ) ?? '100%' ) . ' auto';
			}
			$style->set( 'background-size', preg_match( '/^[\w%. -]*$/', $size ) ? $size : null, $device );
			$style->set( 'background-repeat', Css::keyword( $settings->get( $name . '_repeat' . $suffix ), array( 'no-repeat', 'repeat', 'repeat-x', 'repeat-y' ) ), $device );
		}
		$style->set( 'background-attachment', Css::keyword( $settings->get( $name . '_attachment' ), array( 'fixed', 'scroll' ) ) );
	}

	/**
	 * Address of a media value.
	 *
	 * @param mixed $image Media value.
	 */
	public static function image_url( $image ): string {
		$url = is_array( $image ) && isset( $image['url'] ) && is_string( $image['url'] ) ? $image['url'] : '';
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * CSS gradient with resolved colours. References are kept and resolved later.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $name     Name of the group.
	 */
	private static function gradient( Settings $settings, string $name ): ?string {
		$colors = new Style();
		self::color( $settings, $name . '_color', $colors, 'a' );
		self::color( $settings, $name . '_color_b', $colors, 'b', '#f2295b' );
		$first = $colors->get( 'a' );
		if ( ! $first ) {
			return null;
		}
		$from   = Css::size( $settings->get( $name . '_color_stop' ) ) ?? '0%';
		$to     = Css::size( $settings->get( $name . '_color_b_stop' ) ) ?? '100%';
		$from   = '0' === $from ? '0%' : $from;
		$stops  = "$first $from,{$colors->get( 'b' )} $to";
		$radial = 'radial' === $settings->text( $name . '_gradient_type' );
		if ( $radial ) {
			$position = $settings->text( $name . '_gradient_position', 'center center' );
			return preg_match( '/^[a-z ]+$/', $position ) ? "radial-gradient(at $position,$stops)" : null;
		}
		$angle = Css::size( $settings->get( $name . '_gradient_angle' ) ) ?? '180deg';
		return 'linear-gradient(' . ( '0' === $angle ? '0deg' : $angle ) . ",$stops)";
	}

	/**
	 * Copies all values.
	 *
	 * @param Style $from Source.
	 * @param Style $to   Target.
	 */
	private static function copy( Style $from, Style $to ): void {
		foreach ( $from->scopes() as $scope ) {
			foreach ( $from->all( $scope ) as $name => $value ) {
				$to->set( $name, $value, $scope );
			}
		}
	}

	/**
	 * Font and colour of one text of a widget.
	 *
	 * @param Settings $settings   Settings.
	 * @param Kit      $kit        Site design.
	 * @param string   $typography Beginning of the typography settings.
	 * @param string   $color      Name of the colour setting.
	 * @param string   $role       Site font and colour the widget uses by default.
	 * @param string   $tint       Site colour, when it is not the one of the same role.
	 */
	public static function words( Settings $settings, Kit $kit, string $typography, string $color, string $role, string $tint = '' ): Style {
		$style = new Style();
		self::typography( $settings, $kit, $typography, $style, $role );
		self::color( $settings, $color, $style, 'color', $kit->default_color( '' === $tint ? $role : $tint ) );
		return $style;
	}
}
