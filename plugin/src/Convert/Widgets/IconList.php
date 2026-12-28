<?php
/**
 * Icon List widget.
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
use Crossover\Elementor\Node;
use Crossover\Elementor\Settings;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a List, because a list is what it is and what is easy to edit. The icons become bullets.
 */
final class IconList implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$items    = array();
		$icons    = array();
		foreach ( $context->rows( $settings, 'icon_list' ) as $row ) {
			$icon = $row->get( 'selected_icon' );
			if ( ! Settings::is_blank( $icon ) || $row->has( 'icon' ) ) {
				$icons[] = is_array( $icon ) && is_string( $icon['value'] ?? null ) ? Icons::name( $icon['value'] ) : 'SVG';
			}
			$text = Factory::linked( $row->text( 'text' ), Factory::link( $row->get( 'link' ) ) );
			$row->handled( 'icon', '__fa4_migrated' );
			$context->leftovers( $row );
			if ( '' !== trim( $text ) ) {
				$items[] = $text;
			}
		}
		if ( ! $items ) {
			return array();
		}
		$look = new Style();
		Controls::typography( $settings, $context->kit, 'icon_typography', $look, 'text' );
		Controls::color( $settings, 'text_color', $look, 'color', $context->kit->default_color( 'secondary' ) );
		$look->set( 'link-color', $look->get( 'color' ) );
		$list  = $context->blocks()->items( $items, false, $look );
		$gap   = Css::size( $settings->get( 'space_between' ) );
		$only  = array_unique( $icons );
		$style = array( 'check' ) === $only && \WP_Block_Styles_Registry::get_instance()->is_registered( 'core/list', 'checkmark-list' );
		if ( $gap ) {
			$context->style( $list, Style::of( array( 'row-gap' => $gap ) ) );
		}
		if ( $style ) {
			$list->add_class( 'is-style-checkmark-list' );
			$context->note( 'close', 'check marks of the theme' );
		} elseif ( $icons ) {
			$context->note( 'icon', implode( ', ', $only ) );
		} else {
			$context->note( 'close', 'bullets' );
		}
		$settings->handled( 'icon_*', 'text_indent*', 'link_click' );
		if ( 'inline' === $settings->text( 'view', 'traditional' ) ) {
			$context->note( 'design', 'items in one line' );
		}
		if ( $settings->on( 'divider' ) ) {
			$context->note( 'design', 'lines between items' );
			$settings->handled( 'divider_*' );
		}
		return array( $list );
	}
}
