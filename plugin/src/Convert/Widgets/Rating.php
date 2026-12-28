<?php
/**
 * Rating widgets.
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
 * Becomes a row of icons with a spoken label.
 */
final class Rating implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$is_old   = 'star-rating' === $node->type;
		$scale    = $is_old ? $settings->text( 'rating_scale', '5' ) : ( $settings->items( 'rating_scale' )['size'] ?? 5 );
		$scale    = max( 1, min( 10, is_numeric( $scale ) ? (int) $scale : 5 ) );
		$rating   = $settings->text( $is_old ? 'rating' : 'rating_value', (string) $scale );
		$rating   = max( 0, min( $scale, is_numeric( $rating ) ? (float) $rating : $scale ) );
		$halves   = (int) round( $rating * 2 );
		if ( abs( $halves / 2 - $rating ) > 0.001 ) {
			$context->note( 'close', 'rating rounded to a half' );
		}
		$settings->handled( 'star_style', 'unmarked_star_style', 'rating_icon' );
		if ( ! $is_old && $settings->has( 'rating_icon' ) && 'eicon-star' !== ( $settings->items( 'rating_icon' )['value'] ?? '' ) ) {
			$context->note( 'close', 'stars instead of another icon' );
		}

		$colors = array(
			'full'  => new Style(),
			'empty' => new Style(),
		);
		Controls::color( $settings, $is_old ? 'stars_color' : 'icon_color', $colors['full'], 'color', '#f0ad4e' );
		Controls::color( $settings, $is_old ? 'stars_unmarked_color' : 'icon_unmarked_color', $colors['empty'], 'color', '#ccd6df' );
		$size  = Css::size( $settings->get( 'icon_size' ) ) ?? '16px';
		$gap   = Css::size( $settings->get( $is_old ? 'icon_space' : 'icon_gap' ) ) ?? '0px';
		$align = new Style();
		Heading::align( $settings, $is_old ? 'align' : 'icon_alignment', $align );
		/* translators: 1: rating, 2: highest possible rating. */
		$label   = sprintf( __( 'Rated %1$s out of %2$s', 'crossover' ), Css::number( $rating ), $scale );
		$factory = $context->blocks();
		$blocks  = array();

		$title = $is_old ? $settings->text( 'title' ) : '';
		if ( '' !== trim( $title ) ) {
			$blocks[] = $factory->paragraph( $title, Controls::words( $settings, $context->kit, 'title_typography', 'title_color', 'text' ) );
		}
		$stars = array();
		for ( $star = 1; $star <= $scale; $star++ ) {
			$kind = 'star-empty';
			if ( $halves >= $star * 2 ) {
				$kind = 'star-filled';
			} elseif ( $halves === $star * 2 - 1 ) {
				$kind = 'star-half';
			}
			$icon = $factory->block( 'core/icon', array( 'icon' => 'core/' . $kind ) + ( 1 === $star ? array( 'ariaLabel' => $label ) : array() ) );
			$icon->set( array( 'style', 'dimensions', 'width' ), $size );
			$stars[] = $context->style( $icon, 'star-empty' === $kind ? $colors['empty'] : $colors['full'] );
		}
		$context->note( 'close', 'stars of WordPress' );
		$blocks[] = $factory->group(
			$stars,
			Style::of( array( 'column-gap' => $gap ) ),
			array(
				'type'     => 'flex',
				'flexWrap' => 'nowrap',
			)
		)->label( $label );
		$row      = $factory->group( $blocks, Style::of( array( 'column-gap' => Css::size( $settings->get( 'title_gap' ) ) ?? '10px' ) ), array( 'type' => 'flex' ) );
		$factory->justify( $row, $align );
		return array( $row );
	}
}
