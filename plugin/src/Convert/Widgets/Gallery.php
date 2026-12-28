<?php
/**
 * Image Gallery and Image Carousel widgets.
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
 * Both become a Gallery. A carousel loses its movement, not its pictures.
 */
final class Gallery implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings    = $node->settings;
		$is_carousel = 'image-carousel' === $node->type;
		$pictures    = array_filter( $settings->items( $is_carousel ? 'carousel' : 'wp_gallery' ), 'is_array' );
		$size        = $settings->text( 'thumbnail_size', 'thumbnail' );
		$target      = $settings->text( $is_carousel ? 'link_to' : 'gallery_link', $is_carousel ? 'none' : 'file' );
		$is_lightbox = 'file' === $target && 'no' !== $settings->text( 'open_lightbox', 'default' );
		$link        = 'custom' === $target ? Factory::link( $settings->get( 'link' ) ) : array();

		$look = new Style();
		Controls::border( $settings, 'image_border', $look );
		Controls::sides( $settings, 'image_border_radius', $look, 'border-radius' );

		$captions = $is_carousel ? $settings->text( 'caption_type' ) : ( 'none' === $settings->text( 'gallery_display_caption' ) ? '' : 'caption' );
		$images   = array();
		$has_text = false;
		foreach ( $pictures as $picture ) {
			$id      = is_numeric( $picture['id'] ?? null ) ? (int) $picture['id'] : 0;
			$options = array(
				'size'     => 'custom' === $size ? 'full' : $size,
				'lightbox' => $is_lightbox,
				'link'     => $link,
				'caption'  => $this->caption( $id, $captions ),
			);
			if ( 'attachment' === $target && $id ) {
				$options['link'] = array( 'href' => (string) get_attachment_link( $id ) );
			} elseif ( 'file' === $target && ! $is_lightbox ) {
				$options['link'] = Factory::link( array( 'url' => $id ? wp_get_attachment_url( $id ) : Controls::image_url( $picture ) ) );
			}
			$has_text = $has_text || '' !== $options['caption'];
			$images[] = $context->blocks()->image( $picture, $options, $look );
		}
		$images = array_values( array_filter( $images ) );
		if ( ! $images ) {
			return array();
		}
		if ( $has_text ) {
			$context->note( 'close', 'captions lie on the pictures' );
			$settings->handled( 'caption_*', 'text_color', 'typography_*', 'align*' );
		}
		if ( 'custom' === $size ) {
			$context->note( 'close', 'image size' );
			$settings->handled( 'thumbnail_custom_dimension' );
		}

		$attrs = array(
			'linkTo'    => 'none',
			'sizeSlug'  => 'custom' === $size ? 'full' : $size,
			'imageCrop' => false,
		);
		$count = $settings->devices( $is_carousel ? 'slides_to_show' : 'gallery_columns' );
		$shown = isset( $count['desktop'] ) && is_numeric( $count['desktop'] ) ? (int) $count['desktop'] : ( $is_carousel ? 3 : 4 );
		if ( $is_carousel ) {
			$context->note( 'behaviour', 'the pictures stand in a gallery and do not slide' );
			$settings->handled( 'slides_*', 'autoplay*', 'pause_on_*', 'infinite', 'effect', 'speed', 'direction', 'navigation*', 'arrows_*', 'dots_*', 'image_stretch', 'gallery_vertical_align*', 'lazyload', 'image_spacing' );
		} elseif ( count( $count ) > 1 ) {
			$context->note( 'responsive', 'columns' );
		}
		if ( $is_carousel && count( $images ) <= 8 && count( $images ) % $shown ) {
			// A single picture in the last row would be as wide as the page.
			$shown = count( $images );
		}
		$attrs['columns'] = max( 1, min( 8, $shown, count( $images ) ) );
		if ( 'rand' === $settings->text( 'gallery_rand' ) ) {
			$attrs['randomOrder'] = true;
		}
		$gap     = 'custom' === $settings->text( 'image_spacing' ) ? Css::size( $settings->get( 'image_spacing_custom' ) ) : ( $is_carousel ? '20px' : '10px' );
		$gallery = $context->blocks()->block( 'core/gallery', $attrs, array(), $images );
		return array(
			$context->style(
				$gallery,
				Style::of(
					array(
						'row-gap'    => $gap,
						'column-gap' => $gap,
					)
				)
			),
		);
	}

	/**
	 * Caption of a picture.
	 *
	 * @param int    $id     Attachment.
	 * @param string $source `caption`, `title`, `description` or empty.
	 */
	private function caption( int $id, string $source ): string {
		$fields = array(
			'caption'     => 'post_excerpt',
			'title'       => 'post_title',
			'description' => 'post_content',
		);
		return $id && isset( $fields[ $source ] ) ? (string) get_post_field( $fields[ $source ], $id, 'raw' ) : '';
	}
}
