<?php
/**
 * Testimonial widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a group: the words, the portrait, the name and the job.
 */
final class Testimonial implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$factory  = $context->blocks();
		$link     = Factory::link( $settings->get( 'link' ) );
		$align    = Style::of( array( 'text-align' => 'center' ) );
		Heading::align( $settings, 'testimonial_alignment', $align );
		$is_aside = 'top' !== $settings->text( 'testimonial_image_position', 'aside' );

		$blocks  = array();
		$content = $settings->text( 'testimonial_content' );
		if ( '' !== trim( $content ) ) {
			$words = Controls::words( $settings, $context->kit, 'content_typography', 'content_content_color', 'text' )->defaults( array( 'font-size' => '1.3em' ) );
			array_push( $blocks, ...$context->html( wpautop( $content ), $words->merge( $align ) ) );
		}

		$size  = Css::size( $settings->get( 'image_size' ) ) ?? '60px';
		$frame = new Style();
		foreach ( Style::CORNERS as $corner ) {
			$frame->set( 'border-' . $corner . '-radius', '50%' );
		}
		Controls::border( $settings, 'image_border', $frame );
		Controls::sides( $settings, 'image_border_radius', $frame, 'border-radius' );
		$settings->handled( 'testimonial_image_custom_dimension', 'image_size_*' );
		$photo = $factory->image(
			$settings->get( 'testimonial_image' ),
			array(
				'size'   => 'custom' === $settings->text( 'testimonial_image_size', 'full' ) ? 'full' : $settings->text( 'testimonial_image_size', 'full' ),
				'width'  => $size,
				'height' => $size,
				'fit'    => 'cover',
				'link'   => $link,
			),
			$frame
		);

		$side  = $photo && $is_aside ? Style::of( array( 'text-align' => 'left' ) ) : $align;
		$names = array();
		foreach ( array(
			array( 'testimonial_name', 'name_typography', 'name_text_color', 'primary', array( 'line-height' => '1.5' ) ),
			array( 'testimonial_job', 'job_typography', 'job_text_color', 'secondary', array( 'font-size' => '0.85em' ) ),
		) as list( $key, $typography, $color, $role, $defaults ) ) {
			$text = $settings->text( $key );
			if ( '' === trim( $text ) ) {
				$settings->handled( $typography . '_*', $color );
				continue;
			}
			$words = Controls::words( $settings, $context->kit, $typography, $color, $role )->defaults( $defaults )->merge( $side );
			if ( $link ) {
				$words->set( 'link-color', $words->get( 'color' ) );
			}
			$names[] = $factory->paragraph( Factory::linked( Factory::line( $text ), $link ), $words );
		}

		$spaces = array_fill( 0, count( $blocks ) + 1, '20px' );
		if ( $photo && $is_aside && $names ) {
			$row = $factory->beside( $photo, $factory->pile( $names, array() ), '15px', 'center' );
			$row->children[1]->set( array( 'style', 'layout' ), array( 'selfStretch' => 'fit' ) );
			$factory->justify( $row, $align );
			$row->attrs['layout'] += array(
				'flexWrap'          => 'nowrap',
				'verticalAlignment' => 'center',
			);
			$blocks[]              = $row;
		} else {
			if ( $photo ) {
				$photo->attrs['align'] = 'left' === $align->get( 'text-align' ) ? 'left' : ( 'right' === $align->get( 'text-align' ) ? 'right' : 'center' );
				$blocks[]              = $photo;
			}
			foreach ( $names as $index => $name ) {
				$blocks[]                       = $name;
				$spaces[ count( $blocks ) - 1 ] = 0 === $index ? '20px' : '0px';
			}
		}
		return $blocks ? array( $factory->pile( $blocks, $spaces ) ) : array();
	}
}
