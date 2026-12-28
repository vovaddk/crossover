<?php
/**
 * One element of a page in the intermediate tree.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * The same shape for old sections, containers and V4 elements: what it is, what it says, how it looks.
 */
final class Node {

	const CONTAINER = 'container';
	const WIDGET    = 'widget';

	/**
	 * Elementor element id.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Either CONTAINER or WIDGET.
	 *
	 * @var string
	 */
	public $kind;

	/**
	 * Widget name, or `section`, `column`, `container`, `e-flexbox`, `e-div-block`, `e-grid`.
	 *
	 * @var string
	 */
	public $type;

	/**
	 * Data format: `v3` or `v4`.
	 *
	 * @var string
	 */
	public $format;

	/**
	 * Settings with a record of what was read.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Child nodes.
	 *
	 * @var Node[]
	 */
	public $children = array();

	/**
	 * The element as Elementor stores it.
	 *
	 * @var array<string, mixed>
	 */
	public $raw;

	/**
	 * What was already found to have no equivalent: reason and detail.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public $lost = array();

	/**
	 * CSS classes the author typed.
	 *
	 * @var string[]
	 */
	public $classes = array();

	/**
	 * Looks by part, for example `box`, `text`, `button`.
	 *
	 * @var array<string, Style>
	 */
	private $styles = array();

	/**
	 * Builds a node.
	 *
	 * @param string               $kind     CONTAINER or WIDGET.
	 * @param string               $type     Element name.
	 * @param string               $format   `v3` or `v4`.
	 * @param Settings             $settings Settings.
	 * @param array<string, mixed> $raw      Source element.
	 */
	public function __construct( string $kind, string $type, string $format, Settings $settings, array $raw ) {
		$this->id       = isset( $raw['id'] ) && is_scalar( $raw['id'] ) ? (string) $raw['id'] : '';
		$this->kind     = $kind;
		$this->type     = $type;
		$this->format   = $format;
		$this->settings = $settings;
		$this->raw      = $raw;
	}

	/**
	 * Look of one part. Created empty when it is asked for the first time.
	 *
	 * @param string $part Part name.
	 */
	public function style( string $part = 'box' ): Style {
		if ( ! isset( $this->styles[ $part ] ) ) {
			$this->styles[ $part ] = new Style();
		}
		return $this->styles[ $part ];
	}

	/**
	 * Forgets the look of one part.
	 *
	 * @param string $part Part name.
	 */
	public function reset( string $part ): void {
		unset( $this->styles[ $part ] );
	}

	/**
	 * All looks that exist.
	 *
	 * @return array<string, Style>
	 */
	public function styles(): array {
		return $this->styles;
	}

	/**
	 * Name the author gave to the element in the Elementor navigator.
	 */
	public function title(): string {
		$title = $this->raw['settings']['_title'] ?? ( $this->raw['editor_settings']['title'] ?? '' );
		return is_string( $title ) ? trim( $title ) : '';
	}

	/**
	 * Calls a function for this node and everything below it.
	 *
	 * @param callable $visit Receives the node.
	 */
	public function walk( callable $visit ): void {
		$visit( $this );
		foreach ( $this->children as $child ) {
			$child->walk( $visit );
		}
	}
}
