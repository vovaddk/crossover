<?php
/**
 * Widgets of WordPress itself.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Fallback;
use Crossover\Elementor\Node;
use Crossover\Elementor\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor shows every classic widget as `wp-widget-…`. Most of them have a block with the same job.
 */
final class ClassicWidget implements Converter {

	const PREFIX = 'wp-widget-';

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		// All values of a classic widget are stored in one setting.
		$values   = new Settings( $node->settings->get( 'wp', array() ) );
		$factory  = $context->blocks();
		$heading  = $values->text( 'title' );
		$blocks   = '' === trim( $heading ) ? array() : array( $factory->heading( esc_html( $heading ), 'h5' ) );
		$dropdown = $values->on( 'dropdown' );
		$counts   = $values->on( 'count' );

		switch ( substr( $node->type, strlen( self::PREFIX ) ) ) {
			case 'archives':
				$blocks[] = $factory->block(
					'core/archives',
					array(
						'displayAsDropdown' => $dropdown,
						'showPostCounts'    => $counts,
					)
				);
				break;

			case 'categories':
				$blocks[] = $factory->block(
					'core/categories',
					array(
						'displayAsDropdown' => $dropdown,
						'showPostCounts'    => $counts,
						'showHierarchy'     => $values->on( 'hierarchical' ),
					)
				);
				break;

			case 'calendar':
			case 'search':
			case 'tag_cloud':
				$names    = array(
					'calendar'  => array( 'core/calendar', array() ),
					'search'    => array(
						'core/search',
						array(
							// Only screen readers get this label, as before.
							'label'      => __( 'Search for:', 'crossover' ),
							'showLabel'  => false,
							'buttonText' => __( 'Search', 'crossover' ),
						),
					),
					'tag_cloud' => array( 'core/tag-cloud', array( 'taxonomy' => $values->text( 'taxonomy', 'post_tag' ) ) ),
				);
				$found    = $names[ substr( $node->type, strlen( self::PREFIX ) ) ];
				$blocks[] = $factory->block( $found[0], $found[1] );
				break;

			case 'pages':
				$blocks[] = $factory->block( 'core/page-list' );
				break;

			case 'recent-posts':
				$blocks[] = $factory->block(
					'core/latest-posts',
					array(
						'postsToShow'     => max( 1, (int) $values->text( 'number', '5' ) ),
						'displayPostDate' => $values->on( 'show_date' ),
					)
				);
				break;

			case 'recent-comments':
				$blocks[] = $factory->block( 'core/latest-comments', array( 'commentsToShow' => max( 1, (int) $values->text( 'number', '5' ) ) ) );
				break;

			case 'text':
				array_push( $blocks, ...$context->html( wpautop( $values->text( 'text' ) ) ) );
				break;

			case 'custom_html':
				$blocks[] = $factory->raw( $values->text( 'content' ) );
				break;

			default:
				return ( new Fallback() )->convert( $node, $context );
		}
		$context->note( 'close', 'the block with the same job' );
		return $blocks;
	}
}
