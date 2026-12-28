<?php
/**
 * Google Maps widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress has no map block, so the frame stays as HTML. Users who may not save frames get a link.
 */
final class GoogleMaps implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$address  = $settings->text( 'address' );
		if ( '' === trim( $address ) ) {
			return array();
		}
		$zoom   = $settings->items( 'zoom' )['size'] ?? 10;
		$height = Css::size( $settings->get( 'height' ) ) ?? '300px';
		$url    = 'https://maps.google.com/maps?q=' . rawurlencode( $address ) . '&t=m&z=' . ( is_numeric( $zoom ) ? (int) $zoom : 10 );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$context->note( 'close', 'map as a link' );
			return array( $context->blocks()->paragraph( Factory::linked( esc_html( $address ), Factory::link( array( 'url' => $url ) ) ) ) );
		}
		$html = sprintf(
			'<iframe src="%s" title="%s" loading="lazy" style="display:block;width:100%%;height:%s;border:0"></iframe>',
			esc_url( $url . '&output=embed&iwloc=near' ),
			esc_attr( $address ),
			esc_attr( $height )
		);
		return array( $context->blocks()->raw( $html, 'map' ) );
	}
}
