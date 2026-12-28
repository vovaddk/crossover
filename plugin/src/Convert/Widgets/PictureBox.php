<?php
/**
 * Image Box and Icon Box widgets.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Block\Block;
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
 * A picture or an icon with a heading and a text becomes a group of exactly these blocks.
 */
final class PictureBox implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$factory  = $context->blocks();
		$is_icon  = 'icon-box' === $node->type;
		$link     = Factory::link( $settings->get( 'link' ) );
		$place    = $this->position( $settings, $is_icon, $context );
		$is_side  = in_array( $place, array( 'left', 'right' ), true );

		$align = Style::of( array( 'text-align' => $is_side ? ( 'right' === $place ? 'right' : 'left' ) : 'center' ) );
		Heading::align( $settings, 'text_align', $align );

		$texts = array();
		$title = $settings->text( 'title_text' );
		$words = Controls::words( $settings, $context->kit, 'title_typography', 'title_color', 'primary' )->merge( $align );
		if ( $link ) {
			$words->set( 'link-color', $words->get( 'color' ) );
		}
		if ( '' !== trim( $title ) ) {
			$texts[] = $factory->heading( $title, $settings->text( 'title_size', 'h3' ), $words, $link );
		}
		$description = $settings->text( 'description_text' );
		if ( '' !== trim( $description ) ) {
			$texts[] = $factory->paragraph( $description, Controls::words( $settings, $context->kit, 'description_typography', 'description_color', 'text' )->merge( $align ) );
		}
		$below = Css::size( $settings->get( 'title_bottom_space' ) ) ?? '0px';
		$space = Css::size( $settings->get( $is_icon ? 'icon_space' : 'image_space' ) ) ?? '15px';
		if ( $settings->has( 'image_space_tablet' ) || $settings->has( 'image_space_mobile' ) || $settings->has( 'icon_space_tablet' ) || $settings->has( 'icon_space_mobile' ) ) {
			$settings->handled( 'image_space_*', 'icon_space_*' );
			$context->note( 'responsive', 'space' );
		}
		$settings->handled( 'title_bottom_space_*' );

		$width   = null;
		$picture = $is_icon ? $this->icon( $settings, $context ) : $this->image( $settings, $context, $link, $is_side, $width );
		if ( $picture && $is_side && $texts ) {
			$upright = array(
				'middle' => 'center',
				'center' => 'center',
				'bottom' => 'bottom',
			)[ $settings->text( 'content_vertical_alignment', 'top' ) ] ?? 'top';
			return array( $factory->beside( $picture, $factory->pile( $texts, array( null, $below ) ), $space, $upright, $width, 'right' === $place, ! $is_icon ) );
		}
		$settings->handled( 'content_vertical_alignment*' );
		$blocks = $texts;
		$spaces = array( null, $below );
		if ( $picture ) {
			$side                    = $align->get( 'text-align' );
			$picture->attrs['align'] = in_array( $side, array( 'left', 'right' ), true ) ? $side : 'center';
			if ( 'bottom' === $place ) {
				$blocks[]                  = $picture;
				$spaces[ count( $texts ) ] = $space;
			} else {
				array_unshift( $blocks, $picture );
				$spaces = array( null, $space, $below );
			}
		}
		if ( ! $blocks ) {
			return array();
		}
		return array( 1 === count( $blocks ) ? $blocks[0] : $factory->pile( $blocks, $spaces ) );
	}

	/**
	 * Where the picture stands: `top`, `bottom`, `left` or `right`.
	 *
	 * @param Settings $settings Settings.
	 * @param bool     $is_icon  Whether it is an icon box.
	 * @param Context  $context  Context.
	 */
	private function position( Settings $settings, bool $is_icon, Context $context ): string {
		$words = array(
			'inline-start' => 'left',
			'inline-end'   => 'right',
			'block-start'  => 'top',
			'block-end'    => 'bottom',
		);
		$found = array_map( static fn( $value ) => $words[ $value ] ?? $value, $settings->devices( 'position' ) );
		if ( count( array_unique( $found ) ) > 1 ) {
			$context->note( 'responsive', 'position' );
		}
		return $found['desktop'] ?? 'top';
	}

	/**
	 * Icon.
	 *
	 * @param Settings $settings Settings.
	 * @param Context  $context  Context.
	 */
	private function icon( Settings $settings, Context $context ): ?Block {
		$block = Icons::block( $settings->get( 'selected_icon' ), Css::size( $settings->get( 'icon_size' ) ) ?? '50px', Icon::look( $settings, $context->kit ), $context );
		if ( ! $block ) {
			$settings->handled( 'icon_*', 'primary_color', 'secondary_color', 'rotate', 'view', 'shape' );
		}
		return $block;
	}

	/**
	 * Picture.
	 *
	 * @param Settings             $settings Settings.
	 * @param Context              $context  Context.
	 * @param array<string, mixed> $link     Link.
	 * @param bool                 $is_side  Whether it stands beside the text.
	 * @param string|null          $width    Receives its share of the row.
	 */
	private function image( Settings $settings, Context $context, array $link, bool $is_side, ?string &$width ): ?Block {
		$look = new Style();
		Controls::border( $settings, 'image_border', $look );
		Controls::sides( $settings, 'image_border_radius', $look, 'border-radius' );
		Controls::shadow( $settings, 'image_box_shadow', $look );
		$size   = $settings->text( 'thumbnail_size', 'full' );
		$share  = Css::size( $settings->get( 'image_size' ) ) ?? '30%';
		$height = Css::size( $settings->get( 'image_height' ) );
		if ( $settings->has( 'image_size_tablet' ) || $settings->has( 'image_size_mobile' ) ) {
			$settings->handled( 'image_size_*' );
			$context->note( 'responsive', 'image width' );
		}
		if ( 'custom' === $size ) {
			$context->note( 'close', 'image size' );
			$settings->handled( 'thumbnail_custom_dimension' );
		}
		$options = array(
			'size'   => $size,
			'link'   => $link,
			'height' => $height,
			'fit'    => $height ? Css::keyword( $settings->get( 'image_object_fit' ), array( 'cover', 'contain' ) ) : null,
		);
		if ( $is_side ) {
			// The text beside it asks for the full width too, so the row makes both smaller.
			$width = preg_match( '/^([\d.]+)%$/', $share, $match ) ? Css::number( round( 100 * (float) $match[1] / ( 100 + (float) $match[1] ), 2 ) ) . '%' : $share;
		} else {
			$options['width'] = $share;
		}
		return $context->blocks()->image( $settings->get( 'image' ), $options, $look );
	}
}
