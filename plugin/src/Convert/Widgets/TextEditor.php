<?php
/**
 * Text editor widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Every paragraph, list and heading of the text becomes its own block.
 */
final class TextEditor implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$text     = $node->style( 'text' );
		Controls::typography( $settings, $context->kit, 'typography', $text, 'text' );
		Controls::color( $settings, 'text_color', $text, 'color', $context->kit->default_color( 'text' ) );
		Controls::color( $settings, 'link_color', $text, 'link-color' );
		Controls::color( $settings, 'link_hover_color', $text, 'link-color', null, ':hover' );
		Heading::align( $settings, 'align', $text );
		$columns = (int) $settings->text( 'text_columns' );
		if ( $columns > 1 ) {
			$text->set( 'column-count', (string) $columns );
		}

		$blocks  = $context->html( $settings->text( 'editor' ), $text );
		$spacing = Css::size( $settings->get( 'paragraph_spacing' ) );
		if ( null !== $spacing && count( $blocks ) > 1 ) {
			$blocks = array( $context->blocks()->group( $blocks, Style::of( array( 'row-gap' => $spacing ) ) ) );
		}
		if ( $settings->on( 'drop_cap' ) ) {
			if ( isset( $blocks[0] ) && 'core/paragraph' === $blocks[0]->name ) {
				$blocks[0]->attrs['dropCap'] = true;
				$context->note( 'close', 'drop cap' );
			}
			$settings->handled( 'drop_cap*' );
		}
		return $blocks;
	}
}
