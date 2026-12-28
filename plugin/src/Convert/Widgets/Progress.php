<?php
/**
 * Progress Bar widget.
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
 * Becomes a title and two groups inside each other: the track and the filled part.
 */
final class Progress implements Converter {

	const TYPES = array(
		'info'    => '#5bc0de',
		'success' => '#5cb85c',
		'warning' => '#f0ad4e',
		'danger'  => '#d9534f',
	);

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$factory  = $context->blocks();
		$percent  = $settings->items( 'percent' )['size'] ?? 50;
		$percent  = max( 0, min( 100, is_numeric( $percent ) ? (float) $percent : 50 ) );
		$context->note( 'behaviour', 'the bar does not grow when it comes into view' );

		$blocks = array();
		$title  = $settings->text( 'title' );
		if ( '' !== trim( $title ) ) {
			$blocks[] = $factory->heading( $title, $settings->text( 'title_tag', 'span' ), Controls::words( $settings, $context->kit, 'typography', 'title_color', 'text', 'primary' ) );
		}

		$look = Style::of(
			array(
				'padding-top'    => '0px',
				'padding-right'  => '15px',
				'padding-bottom' => '0px',
				'padding-left'   => '15px',
			)
		);
		Controls::color( $settings, 'bar_color', $look, 'background-color', self::TYPES[ $settings->text( 'progress_type' ) ] ?? $context->kit->default_color( 'primary' ) );
		$height = Css::size( $settings->get( 'bar_height' ) ) ?? '30px';
		$track  = Style::of(
			array(
				'padding-top'    => '0px',
				'padding-right'  => '0px',
				'padding-bottom' => '0px',
				'padding-left'   => '0px',
			)
		);
		Controls::color( $settings, 'bar_bg_color', $track, 'background-color', '#eeeeee' );
		$radius = Css::size( $settings->get( 'bar_border_radius' ) ) ?? '2px';
		foreach ( Style::CORNERS as $corner ) {
			$look->set( 'border-' . $corner . '-radius', $radius );
			$track->set( 'border-' . $corner . '-radius', $radius );
		}

		$words = Style::of(
			array(
				'font-size'   => '11px',
				'line-height' => $height,
			)
		);
		Controls::typography( $settings, $context->kit, 'bar_inner_typography', $words );
		Controls::color( $settings, 'bar_inline_color', $words, 'color', '#ffffff' );
		$inside = array();
		$text   = $settings->text( 'inner_text' );
		if ( '' !== trim( $text ) ) {
			$inside[] = $factory->paragraph( $text, $words );
		}
		if ( 'hide' !== $settings->text( 'display_percentage', 'show' ) ) {
			$inside[] = $factory->paragraph( Css::number( $percent ) . '%', $words );
		}
		if ( ! $inside ) {
			$inside[] = $factory->spacer( $height );
		}
		$bar      = $factory->group(
			$inside,
			$look,
			array(
				'type'           => 'flex',
				'flexWrap'       => 'nowrap',
				'justifyContent' => 'space-between',
			)
		);
		$blocks[] = $factory->group(
			array( $bar ),
			$track,
			array(
				'type'           => 'constrained',
				'contentSize'    => Css::number( $percent ) . '%',
				'justifyContent' => 'left',
			)
		);
		return array( $factory->pile( $blocks, array( null, '0px' ) ) );
	}
}
