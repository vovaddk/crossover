<?php
/**
 * Turns one kind of widget into blocks.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;
use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Implement this for a widget and register it on `crossover_register_converters`.
 */
interface Converter {

	/**
	 * Blocks for a widget. Read settings only through `$node->settings`: whatever stays unread is reported.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Factory for blocks, notes and nested elements.
	 * @return Block[]
	 */
	public function convert( Node $node, Context $context ): array;
}
