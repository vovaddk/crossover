<?php
/**
 * Widgets that are one small block.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Block\Block;
use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Convert\Fallback;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * SoundCloud, Shortcode, HTML, Menu Anchor, Sidebar, Read More and Text Path.
 */
final class Small implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$factory  = $context->blocks();
		switch ( $node->type ) {
			case 'audio':
				return $this->sound( $node, $context );

			case 'shortcode':
				$code = trim( $settings->text( 'shortcode' ) );
				return '' === $code ? array() : array( $factory->block( 'core/shortcode', array(), array( 'content' => $code ) ) );

			case 'html':
				$html = $settings->text( 'html' );
				return '' === trim( $html ) ? array() : array( $factory->raw( $html ) );

			case 'menu-anchor':
				$anchor = sanitize_html_class( $settings->text( 'anchor' ) );
				if ( '' === $anchor ) {
					return array();
				}
				$block                    = $factory->spacer( '0px' );
				$block->content['anchor'] = $anchor;
				return array( $block->label( '#' . $anchor ) );

			case 'sidebar':
				$settings->get( 'sidebar' );
				return $this->copy( $node, $context, 'widget area' );

			case 'read-more':
				$settings->get( 'link_text' );
				$context->note( 'close', 'the text of the link comes from the theme' );
				return array( $factory->missing( 'read more' ) );

			case 'text-path':
				$words = Controls::words( $settings, $context->kit, 'text_typography', 'text_color_normal', 'text' );
				$context->note( 'design', 'text on a curve' );
				$settings->handled( 'path*', 'show_path', 'size*', 'rotation*', 'text_path_direction', 'start_point*', 'word_spacing*', 'stroke_*', 'svg*', 'align*' );
				$text = $settings->text( 'text' );
				return '' === trim( $text ) ? array() : array( $factory->paragraph( Factory::linked( esc_html( $text ), Factory::link( $settings->get( 'link' ) ) ), $words ) );
		}
		return array();
	}

	/**
	 * What the site shows now, as blocks that stay as they are.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @param string  $what    Where it comes from.
	 * @return Block[]
	 */
	private function copy( Node $node, Context $context, string $what ): array {
		$html   = Fallback::rendered( $node );
		$blocks = null === $html ? array() : $context->html( $html );
		$context->note( 'copied', $what );
		return $blocks ? $blocks : array( $context->blocks()->missing( $what ) );
	}

	/**
	 * SoundCloud.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @return Block[]
	 */
	private function sound( Node $node, Context $context ): array {
		$settings = $node->settings;
		$link     = Factory::link( $settings->get( 'link' ) );
		if ( ! $link ) {
			return array();
		}
		$settings->handled( 'visual', 'sc_*', 'color' );
		$context->note( 'behaviour', 'player options' );
		return array(
			$context->blocks()->block(
				'core/embed',
				array(
					'url'              => $link['href'],
					'type'             => 'rich',
					'providerNameSlug' => 'soundcloud',
				)
			),
		);
	}
}
