<?php
/**
 * Icons.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;
use Crossover\Elementor\Settings;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor draws icons with Font Awesome. WordPress 7.2 has its own small set, so the most common ones get
 * the icon of WordPress that means the same.
 */
final class Icons {

	/**
	 * Font Awesome or Elementor name => icon of WordPress.
	 */
	const SAME = array(
		'angle-down'           => 'chevron-down',
		'angle-left'           => 'chevron-left',
		'angle-right'          => 'chevron-right',
		'angle-up'             => 'chevron-up',
		'arrow-down'           => 'arrow-down',
		'arrow-left'           => 'arrow-left',
		'arrow-right'          => 'arrow-right',
		'arrow-up'             => 'arrow-up',
		'asterisk'             => 'asterisk',
		'at'                   => 'at-symbol',
		'bars'                 => 'menu',
		'bell'                 => 'bell',
		'calendar'             => 'calendar',
		'calendar-alt'         => 'calendar',
		'camera'               => 'capture-photo',
		'caret-down'           => 'chevron-down',
		'caret-right'          => 'chevron-right',
		'chart-bar'            => 'chart-bar',
		'check'                => 'check',
		'check-circle'         => 'published',
		'chevron-down'         => 'chevron-down',
		'chevron-left'         => 'chevron-left',
		'chevron-right'        => 'chevron-right',
		'chevron-up'           => 'chevron-up',
		'clock'                => 'scheduled',
		'comment'              => 'comment',
		'comments'             => 'post-comments',
		'credit-card'          => 'payment',
		'desktop'              => 'desktop',
		'download'             => 'download',
		'ellipsis-h'           => 'more-horizontal',
		'envelope'             => 'envelope',
		'exclamation-triangle' => 'caution',
		'external-link-alt'    => 'external',
		'file'                 => 'file',
		'file-alt'             => 'file',
		'folder'               => 'folder',
		'home'                 => 'home',
		'image'                => 'image',
		'images'               => 'gallery',
		'info-circle'          => 'info',
		'key'                  => 'key',
		'language'             => 'language',
		'lightbulb'            => 'tip',
		'map-marker'           => 'map-marker',
		'map-marker-alt'       => 'map-marker',
		'mobile'               => 'mobile',
		'mobile-alt'           => 'mobile',
		'music'                => 'audio',
		'pen'                  => 'pencil',
		'pencil-alt'           => 'pencil',
		'plus'                 => 'plus',
		'plus-circle'          => 'plus-circle',
		'question-circle'      => 'help',
		'quote-left'           => 'quote',
		'random'               => 'shuffle',
		'receipt'              => 'receipt',
		'rss'                  => 'rss',
		'search'               => 'search',
		'share-alt'            => 'share',
		'shield-alt'           => 'shield',
		'shopping-cart'        => 'cart',
		'sliders-h'            => 'settings',
		'star'                 => 'star-filled',
		'star-half'            => 'star-half',
		'store'                => 'store',
		'tablet'               => 'tablet',
		'tag'                  => 'tag',
		'tags'                 => 'tag',
		'upload'               => 'upload',
		'user'                 => 'people',
		'users'                => 'people',
		'video'                => 'capture-video',
	);

	/**
	 * Block for an icon control, or null when there is no icon or no block for it. Everything lost is reported.
	 *
	 * @param mixed   $icon    `{ value, library }`.
	 * @param string  $size    CSS length.
	 * @param Style   $look    Colour, background, border, padding.
	 * @param Context $context Context.
	 */
	public static function block( $icon, string $size, Style $look, Context $context ): ?Block {
		if ( Settings::is_blank( $icon ) ) {
			return null;
		}
		$value = is_array( $icon ) ? ( $icon['value'] ?? '' ) : $icon;
		if ( is_array( $value ) ) {
			// An SVG file from the media library.
			$block = $context->blocks()->image( $value, array( 'width' => $size ), $look->only( 'border-' ) );
			if ( $block && $look->has( 'color', 'background-', 'padding-' ) ) {
				$context->note( 'design', 'icon colour' );
			}
			return $block;
		}
		$name  = self::name( (string) $value );
		$known = 'core/' . ( self::SAME[ $name ] ?? '' );
		if ( ! isset( self::SAME[ $name ] ) || ! $context->features->icon( $known ) ) {
			$context->note( 'icon', (string) $value );
			return null;
		}
		$context->note( 'close', 'icon ' . $name . ' → ' . $known );
		$block = $context->blocks()->block( 'core/icon', array( 'icon' => $known ) );
		$block->set( array( 'style', 'dimensions', 'width' ), $size );
		return $context->style( $block, $look );
	}

	/**
	 * Name without the class prefixes: `fas fa-map-marker-alt` becomes `map-marker-alt`.
	 *
	 * @param string $classes Classes.
	 */
	public static function name( string $classes ): string {
		return preg_match( '/(?:^|\s)(?:fa|eicon)-([a-z0-9-]+)\s*$/', $classes, $match ) ? $match[1] : '';
	}
}
