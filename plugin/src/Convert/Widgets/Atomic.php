<?php
/**
 * Elements of Elementor V4.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Embeds;
use Crossover\Convert\Factory;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * The atomic elements hold only content; their look was already read from their classes.
 */
final class Atomic implements Converter {

	/**
	 * Blocks for the element.
	 *
	 * @param Node    $node    Element.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$factory  = $context->blocks();
		$text     = $node->style( 'text' );
		$link     = Factory::link( $settings->get( 'link' ) );
		$settings->handled( 'classes', 'attributes', '_cssid', 'tag' );
		if ( $link && 'e-button' !== $node->type && $text->get( 'color' ) ) {
			$text->set( 'link-color', $text->get( 'color' ) );
		}
		switch ( $node->type ) {
			case 'e-heading':
				$title = $settings->text( 'title' );
				return '' === trim( $title ) ? array() : array( $factory->heading( $title, $settings->text( 'tag', 'h2' ), $text, $link ) );

			case 'e-paragraph':
				$html = $settings->text( 'paragraph' );
				if ( '' === trim( $html ) ) {
					return array();
				}
				return preg_match( '~<(ul|ol|blockquote|p|h[1-6])\b~i', $html ) ? $context->html( $html, $text ) : array( $factory->paragraph( Factory::linked( Factory::line( $html ), $link ), $text ) );

			case 'e-button':
				return $this->button( $node, $context, $link );

			case 'e-image':
				$image = $settings->items( 'image' );
				$look  = $node->style( 'box' )->only( 'border-', 'box-shadow' );
				$size  = $node->style( 'item' )->get( 'width' );
				$block = $factory->image(
					$image['src'] ?? array(),
					array(
						'size'   => is_string( $image['size'] ?? null ) ? $image['size'] : 'full',
						'link'   => $link,
						'width'  => $size,
						'height' => $node->style( 'box' )->get( 'height' ),
						'fit'    => 'cover' === $node->style( 'box' )->get( 'object-fit' ) ? 'cover' : null,
					),
					$look
				);
				if ( $node->style( 'item' )->has( 'width' ) && count( $node->style( 'item' )->only( 'width' )->scopes() ) > 1 ) {
					$context->note( 'responsive', 'width' );
				}
				$rest = $node->style( 'box' )->without( 'border-', 'box-shadow', 'height' );
				$node->reset( 'box' );
				$node->style( 'box' );
				$this->put_back( $node->style( 'box' ), $rest );
				$item = $node->style( 'item' )->without( 'width' );
				$node->reset( 'item' );
				$this->put_back( $node->style( 'item' ), $item );
				return $block ? array( $block ) : array();

			case 'e-svg':
				$svg   = $settings->items( 'svg' );
				$block = $factory->image(
					$svg,
					array(
						'width' => $node->style( 'item' )->get( 'width' ) ?? '65px',
						'link'  => $link,
					)
				);
				if ( $text->get( 'color' ) ) {
					$context->note( 'design', 'icon colour' );
				}
				return $block ? array( $block ) : array( $factory->missing( 'SVG' ) );

			case 'e-divider':
				$color = $node->style( 'box' )->get( 'background-color' ) ?? '#000000';
				$tall  = $node->style( 'box' )->get( 'height' );
				if ( null !== $tall && '1px' !== $tall ) {
					$context->note( 'design', 'height ' . $tall );
				}
				$margins = $node->style( 'box' )->only( 'margin-' );
				$node->reset( 'box' );
				$this->put_back( $node->style( 'box' ), $margins );
				return array( $context->style( $factory->block( 'core/separator', array( 'className' => 'is-style-wide' ) ), Style::of( array( 'background-color' => $color ) ) ) );

			case 'e-youtube':
				$block = Embeds::block( $settings->text( 'source' ), $context );
				$context->note( 'behaviour', 'player options' );
				$settings->handled( 'autoplay', 'mute', 'loop', 'lazyload', 'player_controls', 'captions', 'privacy_mode', 'rel', 'start', 'end' );
				return $block ? array( $block ) : array( $factory->missing( 'YouTube' ) );

			case 'e-self-hosted-video':
				return $this->video( $node, $context );
		}
		return array();
	}

	/**
	 * Button.
	 *
	 * @param Node                  $node    Element.
	 * @param Context               $context Context.
	 * @param array<string, string> $link    Link.
	 * @return \Crossover\Block\Block[]
	 */
	private function button( Node $node, Context $context, array $link ): array {
		$text = $node->settings->text( 'text' );
		if ( '' === trim( $text ) ) {
			return array();
		}
		$look = Style::of(
			array(
				'background-color'           => '#375efb',
				'color'                      => 'inherit',
				'font-size'                  => 'inherit',
				'padding-top'                => '12px',
				'padding-right'              => '24px',
				'padding-bottom'             => '12px',
				'padding-left'               => '24px',
				'border-top-left-radius'     => '2px',
				'border-top-right-radius'    => '2px',
				'border-bottom-right-radius' => '2px',
				'border-bottom-left-radius'  => '2px',
			)
		);
		$box  = $node->style( 'box' );
		$look = $look->merge( $node->style( 'text' ) )->merge( $box->without( 'margin-' ) );
		$rest = $box->only( 'margin-' );
		$node->reset( 'box' );
		$this->put_back( $node->style( 'box' ), $rest );
		return array( $context->blocks()->buttons( array( $context->blocks()->button( $text, $link, $look ) ) ) );
	}

	/**
	 * Video file.
	 *
	 * @param Node    $node    Element.
	 * @param Context $context Context.
	 * @return \Crossover\Block\Block[]
	 */
	private function video( Node $node, Context $context ): array {
		$settings = $node->settings;
		$source   = $settings->items( 'source' );
		$id       = is_numeric( $source['id'] ?? null ) ? (int) $source['id'] : 0;
		$url      = $id ? (string) wp_get_attachment_url( $id ) : Controls::image_url( $source );
		if ( '' === $url ) {
			return array( $context->blocks()->missing( 'video' ) );
		}
		$content = array(
			'src'      => $url,
			'controls' => ! $settings->has( 'controls' ) || $settings->on( 'controls' ),
			'autoplay' => $settings->on( 'autoplay' ),
			'loop'     => $settings->on( 'loop' ),
			'muted'    => $settings->on( 'mute' ),
		);
		$settings->handled( 'controls' );
		return array( $context->blocks()->block( 'core/video', $id ? array( 'id' => $id ) : array(), $content ) );
	}

	/**
	 * Copies a look into the (empty) look of a node, which cannot be replaced from outside.
	 *
	 * @param Style $target Receives the values.
	 * @param Style $source Look.
	 */
	private function put_back( Style $target, Style $source ): void {
		foreach ( $source->scopes() as $scope ) {
			foreach ( $source->all( $scope ) as $name => $value ) {
				$target->set( $name, $value, $scope );
			}
		}
	}
}
