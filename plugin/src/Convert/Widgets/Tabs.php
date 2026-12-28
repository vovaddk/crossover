<?php
/**
 * Tabs widgets, old and nested.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Block\Block;
use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes Tabs.
 */
final class Tabs implements Converter {

	/**
	 * Place of the titles of the nested widget.
	 */
	const SIDES = array(
		'start'      => 'left',
		'flex-start' => 'left',
		'end'        => 'right',
		'flex-end'   => 'right',
		'stretch'    => 'space-between',
	);

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings  = $node->settings;
		$is_nested = 'nested-tabs' === $node->type;
		$items     = array();
		$text      = $is_nested ? new Style() : Controls::words( $settings, $context->kit, 'content_typography', 'content_color', 'text' );
		foreach ( $context->rows( $settings, 'tabs' ) as $index => $row ) {
			if ( $is_nested ) {
				$child  = $node->children[ $index ] ?? null;
				$blocks = $child ? $context->stack( array( $child ) ) : array();
				if ( $row->has( 'tab_icon' ) ) {
					$context->note( 'icon', is_string( $row->items( 'tab_icon' )['value'] ?? null ) ? $row->items( 'tab_icon' )['value'] : 'SVG' );
				}
				$row->handled( 'tab_icon*' );
			} else {
				$blocks = $context->html( $row->text( 'tab_content' ), $text );
			}
			$items[] = array( Factory::line( $row->text( 'tab_title' ) ), $blocks, $row->text( 'element_id' ) );
			$context->leftovers( $row );
		}
		foreach ( $is_nested ? array_slice( $node->children, count( $items ) ) : array() as $child ) {
			$items[] = array( '', $context->stack( array( $child ) ), '' );
		}
		if ( ! $items ) {
			return array();
		}
		$side = $settings->text( $is_nested ? 'tabs_direction' : 'type' );
		if ( in_array( $side, array( 'vertical', 'inline-start', 'inline-end', 'start', 'end' ), true ) ) {
			$context->note( 'design', 'titles at the side' );
		}

		$title = new Style();
		$panel = new Style();
		if ( $is_nested ) {
			Controls::typography( $settings, $context->kit, 'title_typography', $title, 'accent' );
			Controls::color( $settings, 'title_text_color', $title, 'color', $context->kit->default_color( 'secondary' ) );
			Controls::background( $settings, 'tabs_title_background_color', $title, '#f1f2f3' );
			Controls::sides( $settings, 'tabs_title_border_radius', $title, 'border-radius' );
			$title = $title->defaults(
				array(
					'font-size'      => '16px',
					'padding-top'    => '15px',
					'padding-right'  => '35px',
					'padding-bottom' => '15px',
					'padding-left'   => '35px',
				)
			);
			Controls::sides( $settings, 'padding', $title, 'padding' );
			Controls::background( $settings, 'box_background_color', $panel );
			Controls::sides( $settings, 'box_border_radius', $panel, 'border-radius' );
			Controls::sides( $settings, 'box_padding', $panel, 'padding' );
			$settings->handled( 'tabs_title_background_color_active_*', 'title_text_color_active', 'icon_*', 'breakpoint_selector', 'horizontal_scroll*' );
		} else {
			$title = Controls::words( $settings, $context->kit, 'tab_typography', 'tab_color', 'primary' )->defaults(
				array(
					'font-weight'    => '700',
					'line-height'    => '1',
					'padding-top'    => '20px',
					'padding-right'  => '25px',
					'padding-bottom' => '20px',
					'padding-left'   => '25px',
				)
			);
			Controls::color( $settings, 'background_color', $panel, 'background-color' );
			$panel->set( 'border-style', 'solid' );
			Controls::color( $settings, 'border_color', $panel, 'border-color', '#d5d8dc' );
			foreach ( Style::SIDES as $edge ) {
				$panel->set( 'border-' . $edge . '-width', \Crossover\Elementor\Css::size( $settings->get( 'border_width' ) ) ?? '1px' );
				$panel->set( 'padding-' . $edge, '20px' );
			}
			$settings->handled( 'tab_active_color' );
		}
		$context->note( 'close', 'look of the open tab' );
		return array( $this->tabs( $items, $title, $panel, $context, $is_nested ? self::SIDES[ $settings->text( 'tabs_justify_horizontal' ) ] ?? 'center' : 'left' ) );
	}

	/**
	 * Tabs block.
	 *
	 * @param array<int, array{0: string, 1: Block[], 2: string}> $items   Title, content, anchor.
	 * @param Style                                               $title   Look of the titles.
	 * @param Style                                               $panel   Look of the content.
	 * @param Context                                             $context Context.
	 * @param string                                              $side    Where the titles stand.
	 */
	private function tabs( array $items, Style $title, Style $panel, Context $context, string $side ): Block {
		$factory = $context->blocks();
		$labels  = array();
		$panels  = array();
		foreach ( $items as $item ) {
			$labels[] = $item[0];
			$block    = $factory->block( 'core/tab-panel', array( 'label' => wp_strip_all_tags( $item[0] ) ), array(), $item[1] );
			if ( '' !== $item[2] ) {
				$block->content['anchor'] = $item[2];
			}
			$panels[] = $block;
		}
		$layout = 'left' === $side ? array() : array(
			'layout' => array(
				'type'           => 'flex',
				'flexWrap'       => 'wrap',
				'justifyContent' => $side,
			),
		);
		$list   = $context->style( $factory->block( 'core/tab-list', $layout, array( 'tabs' => $labels ) ), $title );
		$holder = $context->style( $factory->block( 'core/tab-panels', array(), array(), $panels ), $panel );
		$block  = $factory->block( 'core/tabs', array(), array(), array( $list, $holder ) );
		return $context->style( $block, Style::of( array( 'row-gap' => '0px' ) ) );
	}
}
