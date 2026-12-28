<?php
/**
 * Spacer widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a Spacer.
 */
final class Spacer implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$sizes = array_map( array( Css::class, 'size' ), $node->settings->devices( 'space' ) );
		if ( count( array_unique( $sizes ) ) > 1 ) {
			$context->note( 'responsive', 'height' );
		}
		return array( $context->blocks()->spacer( $sizes['desktop'] ?? '50px' ) );
	}
}
