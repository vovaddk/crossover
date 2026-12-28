<?php
/**
 * Image widget.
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
 * Becomes an Image block with its link, caption, size and border.
 */
final class Image implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$media    = $settings->get( 'image' );
		$id       = is_array( $media ) && is_numeric( $media['id'] ?? null ) ? (int) $media['id'] : 0;
		$options  = array(
			'size'    => $settings->text( 'image_size', 'large' ),
			'caption' => self::caption( $node, $id, $context ),
		);
		if ( 'custom' === $options['size'] ) {
			$options['size'] = 'full';
			$wanted          = $settings->items( 'image_custom_dimension' );
			if ( is_numeric( $wanted['width'] ?? null ) ) {
				$options['width'] = (int) $wanted['width'] . 'px';
			}
			if ( is_numeric( $wanted['height'] ?? null ) ) {
				$options['height'] = (int) $wanted['height'] . 'px';
				$options['fit']    = 'cover';
			}
		}
		$options += self::target( $node, $media );

		$place = new Style();
		Heading::align( $settings, 'align', $place );
		$align = $place->get( 'text-align' ) ?? 'center';
		if ( $place->has( 'text-align' ) && count( $place->scopes() ) > 1 ) {
			$context->note( 'responsive', 'align' );
		}

		$size = new Style();
		Controls::size( $settings, 'width', $size, 'width' );
		Controls::size( $settings, 'space', $size, 'max-width' );
		Controls::size( $settings, 'height', $size, 'height' );
		$width = $size->get( 'width' );
		$limit = $size->get( 'max-width' );
		if ( $size->get( 'height' ) ) {
			$options['height'] = $size->get( 'height' );
			$options['fit']    = Css::keyword( $settings->get( 'object-fit' ), array( 'cover', 'contain' ) );
			if ( $settings->has( 'object-fit' ) && ! $options['fit'] ) {
				$context->note( 'design', 'object-fit' );
			}
			if ( ! in_array( $settings->text( 'object-position', 'center center' ), array( '', 'center center' ), true ) ) {
				$context->note( 'design', 'object-position' );
			}
			// The block needs a width as soon as it has a height, or the image is stretched.
			$options['width'] = $width ? null : ( $options['width'] ?? null );
		}
		if ( $size->has( 'height' ) && ( $size->get( 'height', 'tablet' ) || $size->get( 'height', 'mobile' ) ) ) {
			$context->note( 'responsive', 'height' );
		}
		$shares = false;
		if ( $width && '%' === substr( $width, -1 ) ) {
			$options['width'] = '100%';
			$shares           = true;
		} elseif ( $width ) {
			$options['width'] = $width;
		}
		if ( ! $shares ) {
			$options['align'] = 'left' === $align ? null : $align;
		}

		$look = new Style();
		Controls::border( $settings, 'image_border', $look );
		Controls::sides( $settings, 'image_border_radius', $look, 'border-radius' );
		Controls::shadow( $settings, 'image_box_shadow', $look );
		$opacity = Css::size( $settings->get( 'opacity' ) );
		if ( null !== $opacity && '1px' !== $opacity ) {
			$context->note( 'design', 'opacity' );
		}

		$block = $context->blocks()->image( $media, $options, $look );
		if ( ! $block ) {
			return array();
		}
		if ( $limit && ! in_array( $limit, array( '100%', $width ), true ) ) {
			$block = $context->blocks()->narrow( $block, $limit, $align );
			$this->limits( $block, $size, 'max-width', $context );
		} elseif ( $shares && '100%' !== $width ) {
			$block = $context->blocks()->narrow( $block, $width, $align );
			$this->limits( $block, $size, 'width', $context );
		} elseif ( $size->get( 'width', 'tablet' ) || $size->get( 'width', 'mobile' ) ) {
			$context->note( 'responsive', 'width' );
		}
		return array( $block );
	}

	/**
	 * Caption text.
	 *
	 * @param Node    $node Widget.
	 * @param int     $id      Attachment.
	 * @param Context $context Context.
	 */
	private static function caption( Node $node, int $id, Context $context ): string {
		$settings = $node->settings;
		$source   = $settings->text( 'caption_source', 'none' );
		if ( 'none' === $source || '' === $source ) {
			$settings->handled( 'caption*', 'text_color' );
			return '';
		}
		$caption = 'custom' === $source ? $settings->text( 'caption' ) : (string) wp_get_attachment_caption( $id );
		if ( '' !== $caption ) {
			$context->note( 'close', 'the caption looks like the theme wants' );
		}
		return $caption;
	}

	/**
	 * Link or lightbox.
	 *
	 * @param Node  $node  Widget.
	 * @param mixed $media Image.
	 * @return array<string, mixed>
	 */
	private static function target( Node $node, $media ): array {
		$settings = $node->settings;
		switch ( $settings->text( 'link_to', 'none' ) ) {
			case 'custom':
				return array( 'link' => Factory::link( $settings->get( 'link' ) ) );
			case 'file':
				if ( 'no' !== $settings->text( 'open_lightbox', 'default' ) ) {
					return array( 'lightbox' => true );
				}
				return array( 'link' => Factory::link( array( 'url' => Controls::image_url( $media ) ) ) );
		}
		$settings->handled( 'link', 'open_lightbox' );
		return array();
	}

	/**
	 * Width limits on small screens.
	 *
	 * @param \Crossover\Block\Block $block   Group around the image.
	 * @param Style                  $size    Sizes.
	 * @param string                 $name    Property.
	 * @param Context                $context Context.
	 */
	private function limits( $block, Style $size, string $name, Context $context ): void {
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$value = 'mobile' === $device ? $size->effective( $name, $device ) : $size->get( $name, $device );
			if ( $value && $value !== $size->get( $name ) ) {
				$context->blocks()->responsive( $block, $device, array( 'contentSize' => $value ) );
			}
		}
	}
}
