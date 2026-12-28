<?php
/**
 * Saved templates and global widgets.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Fallback;
use Crossover\Elementor\Node;
use Crossover\Report\Reasons;
use Crossover\Run\Migrator;
use Crossover\Run\Patterns;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a synced pattern, so that one change still reaches every page.
 */
final class Template implements Converter {

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$template = Patterns::template_of( $node->raw );
		$node->settings->handled( 'template_id', 'component_instance' );
		if ( ! $template || ! array_key_exists( $template, $context->patterns ) ) {
			$context->note( 'template', (string) ( $template ? $template : 'none' ) );
			return ( new Fallback() )->convert( $node, $context );
		}
		$context->note( 'pattern', get_the_title( $template ) );
		if ( $context->patterns[ $template ] && Patterns::is_behind( $context->patterns[ $template ], $template ) ) {
			$context->note( 'outdated', get_the_title( $template ) );
		}
		$this->losses( $context->patterns[ $template ], $context );
		return array( $context->blocks()->block( 'core/block', array( 'ref' => $context->patterns[ $template ] ) ) );
	}

	/**
	 * Repeats on this page what was lost inside the template.
	 *
	 * @param int     $pattern Pattern, 0 while it is only planned.
	 * @param Context $context Context.
	 */
	private function losses( int $pattern, Context $context ): void {
		$report = $pattern ? Migrator::report( $pattern ) : null;
		foreach ( $report['elements'] ?? array() as $element ) {
			if ( 'exact' === $element['status'] ) {
				continue;
			}
			$reasons = array_map( static fn( $note ) => Reasons::text( (string) $note[0], (string) $note[1] ), $element['notes'] );
			$context->note( 'inside', $element['type'] . ': ' . implode( ' ', $reasons ) );
			if ( 'none' === $element['status'] ) {
				$context->fail();
			}
		}
	}
}
