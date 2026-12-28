<?php
/**
 * Icon widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Convert\Icons;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Kit;
use Crossover\Elementor\Node;
use Crossover\Elementor\Settings;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes an Icon block when WordPress has a similar icon.
 */
final class Icon implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$icon     = $settings->get( 'selected_icon' );
		$link     = Factory::link( $settings->get( 'link' ) );
		$block    = Icons::block( $icon, Css::size( $settings->get( 'size' ) ) ?? '50px', self::look( $settings, $context->kit ), $context );
		$align    = new Style();
		Heading::align( $settings, 'align', $align );
		if ( ! $block ) {
			if ( Settings::is_blank( $icon ) ) {
				return array();
			}
			$saved = $link ? array( $context->blocks()->paragraph( Factory::linked( esc_html( $link['href'] ), $link ) ) ) : array();
			return array( $context->blocks()->missing( 'icon', $saved ) );
		}
		$block->attrs['align'] = $align->get( 'text-align' ) ?? 'center';
		if ( ! $link ) {
			return array( $block );
		}
		if ( 'core/image' === $block->name ) {
			$block->content                 += $link;
			$block->attrs['linkDestination'] = 'custom';
			return array( $block );
		}
		// The Icon block cannot be a link, so the address stays visible next to it.
		$context->note( 'link', $link['href'] );
		return array( $block, $context->blocks()->paragraph( Factory::linked( esc_html( $link['href'] ), $link ), $align ) );
	}

	/**
	 * Colours and frame of an icon. The Icon Box widget has the same settings.
	 *
	 * @param Settings $settings Settings.
	 * @param Kit      $kit      Site design.
	 */
	public static function look( Settings $settings, Kit $kit ): Style {
		$look = new Style();
		$view = $settings->text( 'view', 'default' );
		if ( 'stacked' === $view ) {
			Controls::color( $settings, 'primary_color', $look, 'background-color', $kit->default_color( 'primary' ) );
			Controls::color( $settings, 'secondary_color', $look, 'color', '#ffffff' );
		} else {
			Controls::color( $settings, 'primary_color', $look, 'color', $kit->default_color( 'primary' ) );
		}
		if ( ! in_array( $view, array( 'stacked', 'framed' ), true ) ) {
			$settings->handled( 'shape', 'icon_padding*', 'border_width*', 'border_radius*', 'secondary_color' );
			return $look;
		}
		$padding = Css::size( $settings->get( 'icon_padding' ) ) ?? '0.5em';
		foreach ( Style::SIDES as $side ) {
			$look->set( 'padding-' . $side, $padding );
		}
		if ( 'framed' === $view ) {
			$look->set( 'border-style', 'solid' )->set( 'border-color', $look->get( 'color' ) );
			foreach ( Style::SIDES as $side ) {
				$look->set( 'border-' . $side . '-width', '3px' );
			}
			Controls::sides( $settings, 'border_width', $look, 'border-width' );
			Controls::color( $settings, 'secondary_color', $look, 'background-color' );
		}
		if ( 'circle' === $settings->text( 'shape', 'circle' ) ) {
			foreach ( Style::CORNERS as $corner ) {
				$look->set( 'border-' . $corner . '-radius', '50%' );
			}
		}
		Controls::sides( $settings, 'border_radius', $look, 'border-radius' );
		return $look;
	}
}
