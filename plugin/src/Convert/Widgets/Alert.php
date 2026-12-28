<?php
/**
 * Alert widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a coloured group with a title and a text.
 */
final class Alert implements Converter {

	/**
	 * Background, line and text colour of each type.
	 */
	const TYPES = array(
		'info'    => array( '#d9edf7', '#bcdff1', '#31708f' ),
		'success' => array( '#dff0d8', '#cae6be', '#3c763d' ),
		'warning' => array( '#fcf8e3', '#f9f0c3', '#8a6d3b' ),
		'danger'  => array( '#f2dede', '#e8c4c4', '#a94442' ),
	);

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$colors   = self::TYPES[ $settings->text( 'alert_type', 'info' ) ] ?? self::TYPES['info'];
		if ( 'hide' !== $settings->text( 'show_dismiss', 'show' ) ) {
			$context->note( 'behaviour', 'it cannot be closed' );
		}
		$settings->handled( 'dismiss_*' );

		$blocks = array();
		$title  = $settings->text( 'alert_title' );
		if ( '' !== trim( $title ) ) {
			$words = new Style();
			Controls::typography( $settings, $context->kit, 'alert_title', $words, 'primary' );
			Controls::color( $settings, 'title_color', $words, 'color', $colors[2] );
			$blocks[] = $context->blocks()->paragraph( $title, $words );
		}
		$text = $settings->text( 'alert_description' );
		if ( '' !== trim( $text ) ) {
			$words = Style::of( array( 'font-size' => '13px' ) );
			Controls::typography( $settings, $context->kit, 'alert_description', $words, 'text' );
			Controls::color( $settings, 'description_color', $words, 'color', $colors[2] );
			array_push( $blocks, ...$context->html( $text, $words ) );
		}
		if ( ! $blocks ) {
			return array();
		}
		$look = new Style();
		foreach ( Style::SIDES as $side ) {
			$look->set( 'padding-' . $side, '15px' );
		}
		$look->set( 'border-style', 'solid' )->set( 'border-left-width', Css::size( $settings->get( 'border_left-width' ) ) ?? '5px' );
		Controls::color( $settings, 'background', $look, 'background-color', $colors[0] );
		Controls::color( $settings, 'border_color', $look, 'border-color', $colors[1] );
		return array( $context->blocks()->pile( $blocks, array(), $look ) );
	}
}
