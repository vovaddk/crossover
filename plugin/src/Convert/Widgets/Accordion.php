<?php
/**
 * Accordion and Toggle widgets, old and nested.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Block\Block;
use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Elementor\Settings;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes an Accordion.
 */
final class Accordion implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings  = $node->settings;
		$is_nested = 'nested-accordion' === $node->type;
		$items     = $is_nested ? $this->nested( $node, $context ) : $this->plain( $node, $context );
		if ( ! $items ) {
			return array();
		}
		$is_toggle = 'toggle' === $node->type;
		$is_single = $is_nested ? 'multiple' !== $settings->text( 'max_items_expended', 'one' ) : ! $is_toggle;
		$is_open   = $is_nested ? 'all_collapsed' !== $settings->text( 'default_state', 'expanded' ) : ! $is_toggle;
		$settings->handled( 'faq_schema' );
		if ( $settings->on( 'faq_schema' ) ) {
			$context->note( 'behaviour', 'no FAQ data for search engines' );
		}
		$context->note( 'close', 'plus sign and colours of the open title' );

		$title = $is_nested ? $this->nested_title( $settings, $context ) : $this->plain_title( $settings, $context );
		$panel = $is_nested ? new Style() : $this->plain_panel( $settings );
		$frame = $this->frame( $settings, $node->type );
		$tag   = $settings->text( $is_nested ? 'title_tag' : 'title_html_tag', 'div' );
		$level = preg_match( '/^h([1-6])$/', $tag, $match ) ? (int) $match[1] : 3;
		if ( ! isset( $match[1] ) ) {
			$context->note( 'close', 'the titles are headings now' );
		}
		$gap    = Css::size( $settings->get( $is_toggle ? 'space_between' : 'accordion_item_title_space_between' ) ) ?? '0px';
		$right  = $is_nested ? in_array( $settings->text( 'accordion_item_title_icon_position' ), array( 'end', 'right' ), true ) : 'right' === $settings->text( 'icon_align', 'left' );
		$blocks = array();
		foreach ( $items as $index => $item ) {
			$opens    = $is_open && 0 === $index;
			$blocks[] = $this->item( $item, $opens, $level, $right ? 'right' : 'left', array( $title, $panel, $frame ), $context );
		}
		$style = Style::of( array( 'row-gap' => $gap ) );
		$attrs = array(
			'iconPosition' => $right ? 'right' : 'left',
			'headingLevel' => $level,
		);
		if ( $is_single ) {
			$attrs['autoclose'] = true;
		}
		return array( $context->style( $context->blocks()->block( 'core/accordion', $attrs, array(), $blocks ), $style ) );
	}

	/**
	 * One part.
	 *
	 * @param array{0: string, 1: Block[], 2: string} $item     Title, content, anchor.
	 * @param bool                                    $is_open  Whether it is open at first.
	 * @param int                                     $level    Heading level.
	 * @param string                                  $position Side of the icon.
	 * @param Style[]                                 $looks    Looks of the title, the panel and the item.
	 * @param Context                                 $context  Context.
	 */
	private function item( array $item, bool $is_open, int $level, string $position, array $looks, Context $context ): Block {
		$factory = $context->blocks();
		$shared  = $is_open ? array( 'openByDefault' => true ) : array();
		$heading = $context->style(
			$factory->block(
				'core/accordion-heading',
				$shared + array(
					'level'        => $level,
					'iconPosition' => $position,
				),
				array( 'title' => $item[0] )
			),
			$looks[0]
		);
		$panel   = $context->style( $factory->block( 'core/accordion-panel', array(), array(), $item[1] ), $looks[1] );
		$block   = $context->style( $factory->block( 'core/accordion-item', $shared, array(), array( $heading, $panel ) ), $looks[2] );
		if ( '' !== $item[2] ) {
			$heading->content['anchor'] = $item[2];
		}
		return $block;
	}

	/**
	 * Parts of the old widgets.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @return array<int, array{0: string, 1: Block[], 2: string}>
	 */
	private function plain( Node $node, Context $context ): array {
		$settings = $node->settings;
		$text     = Controls::words( $settings, $context->kit, 'content_typography', 'content_color', 'text' );
		$items    = array();
		foreach ( $context->rows( $settings, 'tabs' ) as $row ) {
			$items[] = array( Factory::line( $row->text( 'tab_title' ) ), $context->html( $row->text( 'tab_content' ), $text ), '' );
			$context->leftovers( $row );
		}
		$settings->handled( 'selected_icon', 'selected_active_icon', 'icon', 'icon_active', 'icon_color', 'icon_active_color', 'icon_space*', 'tab_active_color' );
		return $items;
	}

	/**
	 * Parts of the nested widget: each title belongs to one inner container.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @return array<int, array{0: string, 1: Block[], 2: string}>
	 */
	private function nested( Node $node, Context $context ): array {
		$items = array();
		$rows  = $context->rows( $node->settings, 'items' );
		foreach ( $rows as $index => $row ) {
			$child   = $node->children[ $index ] ?? null;
			$items[] = array( Factory::line( $row->text( 'item_title' ) ), $child ? $context->stack( array( $child ) ) : array(), $row->text( 'element_css_id' ) );
			$context->leftovers( $row );
		}
		foreach ( array_slice( $node->children, count( $rows ) ) as $child ) {
			$items[] = array( '', $context->stack( array( $child ) ), '' );
		}
		$node->settings->handled( 'accordion_item_title_icon', 'accordion_item_title_icon_active', 'icon_size*', 'icon_spacing*', 'normal_icon_color', 'active_icon_color', 'accordion_background_active_*', 'accordion_border_active_*', 'active_title_color' );
		return $items;
	}

	/**
	 * Look of the titles of the old widgets.
	 *
	 * @param Settings $settings Settings.
	 * @param Context  $context  Context.
	 */
	private function plain_title( Settings $settings, Context $context ): Style {
		$look = Controls::words( $settings, $context->kit, 'title_typography', 'title_color', 'primary' )->defaults(
			array(
				'font-weight'    => '700',
				'line-height'    => '1',
				'padding-top'    => '15px',
				'padding-right'  => '20px',
				'padding-bottom' => '15px',
				'padding-left'   => '20px',
			)
		);
		Controls::color( $settings, 'title_background', $look, 'background-color' );
		Controls::sides( $settings, 'title_padding', $look, 'padding' );
		return $look;
	}

	/**
	 * Look of the content of the old widgets.
	 *
	 * @param Settings $settings Settings.
	 */
	private function plain_panel( Settings $settings ): Style {
		$look = Style::of(
			array(
				'padding-top'    => '15px',
				'padding-right'  => '20px',
				'padding-bottom' => '15px',
				'padding-left'   => '20px',
			)
		);
		Controls::color( $settings, 'content_background_color', $look, 'background-color' );
		Controls::sides( $settings, 'content_padding', $look, 'padding' );
		return $look;
	}

	/**
	 * Look of the titles of the nested widget.
	 *
	 * @param Settings $settings Settings.
	 * @param Context  $context  Context.
	 */
	private function nested_title( Settings $settings, Context $context ): Style {
		$look = Style::of(
			array(
				'font-size'      => '16px',
				'padding-top'    => '10px',
				'padding-right'  => '10px',
				'padding-bottom' => '10px',
				'padding-left'   => '10px',
			)
		);
		Controls::typography( $settings, $context->kit, 'title_typography', $look );
		Controls::color( $settings, 'normal_title_color', $look, 'color', '#1f2124' );
		Controls::background( $settings, 'accordion_background_normal', $look );
		Controls::sides( $settings, 'accordion_padding', $look, 'padding' );
		return $look;
	}

	/**
	 * Lines around each part.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $type     Widget.
	 */
	private function frame( Settings $settings, string $type ): Style {
		$look = Style::of(
			array(
				'border-style' => 'solid',
				'border-color' => '#d5d8dc',
			)
		);
		$name = 'nested-accordion' === $type ? 'accordion_border_normal_color' : 'border_color';
		Controls::color( $settings, $name, $look, 'border-color', '#d5d8dc' );
		$width = 'nested-accordion' === $type ? null : Css::size( $settings->get( 'border_width' ) );
		foreach ( 'toggle' === $type ? array( 'bottom' ) : Style::SIDES as $side ) {
			$look->set( 'border-' . $side . '-width', $width ?? '1px' );
		}
		if ( 'nested-accordion' === $type ) {
			if ( 'none' === $settings->text( 'accordion_border_normal_border' ) ) {
				return new Style();
			}
			Controls::sides( $settings, 'accordion_border_normal_width', $look, 'border-width' );
			Controls::sides( $settings, 'accordion_border_radius', $look, 'border-radius' );
		}
		return $look;
	}
}
