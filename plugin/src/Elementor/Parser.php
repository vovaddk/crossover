<?php
/**
 * Reads the page data of Elementor.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the intermediate tree. Sections, columns, containers and V4 elements all end up as nodes
 * whose `layout`, `box` and `item` looks mean the same.
 */
final class Parser {

	const V4_CONTAINERS = array( 'e-flexbox', 'e-div-block', 'e-grid' );

	/**
	 * Site design.
	 *
	 * @var Kit
	 */
	private $kit;

	/**
	 * Builds the reader.
	 *
	 * @param Kit $kit Site design.
	 */
	public function __construct( Kit $kit ) {
		$this->kit = $kit;
	}

	/**
	 * Raw page data of a post.
	 *
	 * @param int $post_id Post.
	 * @return array<int, mixed>|null Null when the post has no readable Elementor data.
	 */
	public static function load( int $post_id ): ?array {
		$stored = get_post_meta( $post_id, '_elementor_data', true );
		$data   = is_string( $stored ) ? json_decode( $stored, true ) : $stored;
		return is_array( $data ) ? array_values( $data ) : null;
	}

	/**
	 * Tree for a list of elements.
	 *
	 * @param array<int, mixed> $elements Raw elements.
	 * @return Node[]
	 */
	public function parse( array $elements ): array {
		$nodes = array();
		foreach ( $elements as $element ) {
			if ( is_array( $element ) && ! empty( $element['elType'] ) && is_string( $element['elType'] ) ) {
				$nodes[] = $this->node( $element );
			}
		}
		return $nodes;
	}

	/**
	 * One element.
	 *
	 * @param array<string, mixed> $element Raw element.
	 */
	private function node( array $element ): Node {
		$type = $element['elType'];
		$kind = Node::CONTAINER;
		if ( 'widget' === $type ) {
			$kind = Node::WIDGET;
			$type = isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ? $element['widgetType'] : 'unknown';
		} elseif ( ! in_array( $type, array_merge( array( 'section', 'column', 'container' ), self::V4_CONTAINERS ), true ) ) {
			// V4 has elements such as tabs that hold other elements but are widgets for the author.
			$kind = Node::WIDGET;
		}
		$is_v4  = Atomic::is_atomic( $type, $element );
		$values = $element['settings'] ?? array();
		$node   = new Node(
			$kind,
			$type,
			$is_v4 ? 'v4' : 'v3',
			new Settings( $is_v4 ? Atomic::plain( $values ) : $values, $is_v4 ? array() : Defaults::of( $kind, $type ) ),
			$element
		);

		$node->children = $this->parse( is_array( $element['elements'] ?? null ) ? $element['elements'] : array() );
		if ( $is_v4 ) {
			Atomic::read( $node, $this->kit );
			return $node;
		}
		switch ( $type ) {
			case 'container':
				Boxes::container( $node, $this->kit );
				break;
			case 'section':
				Boxes::section( $node, $this->kit );
				break;
			case 'column':
				Boxes::column( $node, $this->kit );
				break;
		}
		Boxes::frame( $node );
		return $node;
	}
}
