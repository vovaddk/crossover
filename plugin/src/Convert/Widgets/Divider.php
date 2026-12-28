<?php
/**
 * Divider widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Icons;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a Separator, or a row with two separators around a text or an icon.
 */
final class Divider implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$line     = $settings->text( 'style', 'solid' );
		$weight   = Css::size( $settings->get( 'weight' ) ) ?? '1px';
		if ( ! in_array( $line, array( 'solid', '' ), true ) ) {
			$context->note( 'design', $line . ' line' );
			$settings->handled( 'pattern_*' );
		}
		if ( '1px' !== $weight ) {
			$context->note( 'design', 'weight ' . $weight );
		}
		$color = new Style();
		Controls::color( $settings, 'color', $color, 'background-color', $context->kit->default_color( 'secondary' ) );
		$make = static function () use ( $context, $color ) {
			return $context->style( $context->blocks()->block( 'core/separator', array( 'className' => 'is-style-wide' ) ), $color );
		};

		$middle = null;
		$side   = 'center';
		if ( 'line_text' === $settings->text( 'look' ) ) {
			$text   = $settings->text( 'text' );
			$words  = Controls::words( $settings, $context->kit, 'typography', 'text_color', 'secondary' )->defaults( array( 'font-size' => '15px' ) )->set( 'line-height', '1' );
			$middle = '' === trim( $text ) ? null : $context->blocks()->heading( $text, $settings->text( 'html_tag', 'span' ), $words );
			$side   = $settings->text( 'text_align', 'center' );
			$space  = Css::size( $settings->get( 'text_spacing' ) );
		} elseif ( 'line_icon' === $settings->text( 'look' ) ) {
			$look = new Style();
			Controls::color( $settings, 'primary_color', $look, 'color', $context->kit->default_color( 'secondary' ) );
			$middle = Icons::block( $settings->get( 'icon' ), Css::size( $settings->get( 'icon_size' ) ) ?? '20px', $look, $context );
			$side   = $settings->text( 'icon_align', 'center' );
			$space  = Css::size( $settings->get( 'icon_spacing' ) );
		}

		$block = $make();
		if ( $middle ) {
			$row = array( $middle );
			if ( ! in_array( $side, array( 'left', 'start' ), true ) ) {
				array_unshift( $row, $make()->set( array( 'style', 'layout' ), array( 'selfStretch' => 'fill' ) ) );
			}
			if ( ! in_array( $side, array( 'right', 'end' ), true ) ) {
				$row[] = $make()->set( array( 'style', 'layout' ), array( 'selfStretch' => 'fill' ) );
			}
			$block = $context->blocks()->group(
				$row,
				Style::of( array( 'column-gap' => $space ?? '10px' ) ),
				array(
					'type'              => 'flex',
					'flexWrap'          => 'nowrap',
					'verticalAlignment' => 'center',
				)
			);
		}

		$width = Css::size( $settings->get( 'width' ) );
		$align = new Style();
		Heading::align( $settings, 'align', $align );
		if ( $width && '100%' !== $width ) {
			$block = $context->blocks()->narrow( $block, $width, $align->get( 'text-align' ) ?? 'left' );
		}
		if ( $settings->has( 'width_tablet' ) || $settings->has( 'width_mobile' ) ) {
			$settings->handled( 'width_*' );
			$context->note( 'responsive', 'width' );
		}
		foreach ( $settings->devices( 'gap' ) as $device => $value ) {
			$size = Css::size( $value );
			$block->place->set( 'margin-top', $size, $device )->set( 'margin-bottom', $size, $device );
		}
		return array( $block );
	}
}
