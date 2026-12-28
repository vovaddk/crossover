<?php
/**
 * Public functions for other plugins and themes.
 *
 * @package Crossover
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers a converter for one Elementor widget.
 *
 * Call it on the `crossover_register_converters` action:
 *
 *     add_action( 'crossover_register_converters', function () {
 *         crossover_register_converter( 'my-notice', function ( $node, $context ) {
 *             return array(
 *                 $context->blocks()->paragraph( $node->settings->text( 'message' ), $node->style( 'text' ) ),
 *             );
 *         } );
 *     } );
 *
 * @param string                                $widget    Elementor widget name, for example `my-notice`.
 * @param callable|\Crossover\Convert\Converter $converter Receives the node and the context, returns a list of blocks.
 * @return void
 */
function crossover_register_converter( $widget, $converter ) {
	\Crossover\Plugin::converters()->add( $widget, $converter );
}
