<?php
/**
 * One block before it is written.
 *
 * @package Crossover
 */

namespace Crossover\Block;

use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Attributes stay editable until the very end; Markup writes the HTML that belongs to them.
 */
final class Block {

	/**
	 * Block name.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Attributes kept in the block comment.
	 *
	 * @var array<string, mixed>
	 */
	public $attrs;

	/**
	 * Attributes kept in the HTML, for example the text of a paragraph.
	 *
	 * @var array<string, mixed>
	 */
	public $content;

	/**
	 * Inner blocks.
	 *
	 * @var Block[]
	 */
	public $children;

	/**
	 * How the block sits in its parent: margins, width, order. The parent container turns this into attributes.
	 *
	 * @var Style
	 */
	public $place;

	/**
	 * Builds a block.
	 *
	 * @param string               $name     Block name.
	 * @param array<string, mixed> $attrs    Attributes of the comment.
	 * @param array<string, mixed> $content  Attributes of the HTML.
	 * @param Block[]              $children Inner blocks.
	 */
	public function __construct( string $name, array $attrs = array(), array $content = array(), array $children = array() ) {
		$this->name     = $name;
		$this->attrs    = $attrs;
		$this->content  = $content;
		$this->children = $children;
		$this->place    = new Style();
	}

	/**
	 * Sets a nested attribute.
	 *
	 * @param string[] $path  Path of keys.
	 * @param mixed    $value Value.
	 */
	public function set( array $path, $value ): Block {
		_wp_array_set( $this->attrs, $path, $value );
		return $this;
	}

	/**
	 * Reads a nested attribute.
	 *
	 * @param string[] $path Path of keys.
	 * @return mixed
	 */
	public function get( array $path ) {
		return _wp_array_get( $this->attrs, $path );
	}

	/**
	 * Adds a CSS class.
	 *
	 * @param string $class_name One or more classes.
	 */
	public function add_class( string $class_name ): Block {
		$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', ( $this->attrs['className'] ?? '' ) . ' ' . $class_name ) ) );
		if ( $classes ) {
			$this->attrs['className'] = implode( ' ', array_unique( $classes ) );
		}
		return $this;
	}

	/**
	 * Name shown in the list view of the editor.
	 *
	 * @param string $label Name.
	 */
	public function label( string $label ): Block {
		if ( '' !== $label ) {
			$this->set( array( 'metadata', 'name' ), $label );
		}
		return $this;
	}

	/**
	 * Calls a function for this block and everything inside it.
	 *
	 * @param callable $visit Receives the block.
	 */
	public function walk( callable $visit ): void {
		$visit( $this );
		foreach ( $this->children as $child ) {
			$child->walk( $visit );
		}
	}
}
