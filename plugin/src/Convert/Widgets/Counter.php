<?php
/**
 * Counter widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a big number with its title.
 */
final class Counter implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$number   = $settings->text( 'ending_number' );
		if ( is_numeric( $number ) && $settings->on( 'thousand_separator' ) ) {
			$decimals = strlen( (string) strrchr( $number, '.' ) );
			$mark     = $settings->text( 'thousand_separator_char' );
			$number   = number_format( (float) $number, max( 0, $decimals - 1 ), '.', '' === $mark ? ',' : $mark );
		}
		$settings->handled( 'starting_number', 'duration', 'title_horizontal_alignment*', 'title_vertical_alignment*', 'number_alignment*', 'number_gap*' );
		$context->note( 'behaviour', 'the number does not count up' );

		$center = array( 'text-align' => 'center' );
		$look   = Controls::words( $settings, $context->kit, 'typography_number', 'number_color', 'primary' )->defaults(
			$center + array(
				'font-size'   => '69px',
				'font-weight' => '600',
				'line-height' => '1',
			)
		);
		$blocks = array( $context->blocks()->paragraph( esc_html( $settings->text( 'prefix' ) ) . $number . esc_html( $settings->text( 'suffix' ) ), $look ) );
		$place  = $settings->text( 'title_position' );
		if ( $settings->has( 'number_position' ) || in_array( $place, array( 'start', 'end' ), true ) ) {
			$context->note( 'close', 'position of number and title' );
		}
		$title = $settings->text( 'title' );
		if ( '' !== trim( $title ) ) {
			$words = Controls::words( $settings, $context->kit, 'typography_title', 'title_color', 'secondary' )->defaults(
				$center + array(
					'font-size'   => '19px',
					'font-weight' => '400',
					'line-height' => '2.5',
				)
			);
			$text  = $context->blocks()->heading( $title, $settings->text( 'title_tag', 'div' ), $words );
			if ( 'before' === $place ) {
				array_unshift( $blocks, $text );
			} else {
				$blocks[] = $text;
			}
		}
		return array( $context->blocks()->pile( $blocks, array( null, Css::size( $settings->get( 'title_gap' ) ) ) ) );
	}
}
