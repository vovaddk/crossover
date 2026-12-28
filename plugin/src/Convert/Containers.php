<?php
/**
 * Turns sections, columns, containers and V4 boxes into groups and columns.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Three layouts are enough: children below each other, a grid of equal columns, and a flexible row.
 */
final class Containers {

	/**
	 * Screen widths used to work out how many items fit into a row.
	 */
	const SCREENS = array(
		'desktop' => 1140,
		'tablet'  => 768,
		'mobile'  => 360,
	);

	const SIDEWAYS = array(
		'flex-start'    => 'left',
		'center'        => 'center',
		'flex-end'      => 'right',
		'space-between' => 'space-between',
		'space-around'  => 'space-between',
		'space-evenly'  => 'space-between',
		'stretch'       => 'stretch',
	);

	const UPRIGHT = array(
		'flex-start'    => 'top',
		'center'        => 'center',
		'flex-end'      => 'bottom',
		'space-between' => 'space-between',
		'space-around'  => 'space-between',
		'space-evenly'  => 'space-between',
		'stretch'       => 'stretch',
	);

	/**
	 * Context.
	 *
	 * @var Context
	 */
	private $context;

	/**
	 * Builds the converter.
	 *
	 * @param Context $context Context.
	 */
	public function __construct( Context $context ) {
		$this->context = $context;
	}

	/**
	 * Top level of a page.
	 *
	 * @param Node[] $nodes   Nodes.
	 * @param bool   $is_wide Whether the template leaves the full width to the content.
	 * @return Block[]
	 */
	public function page( array $nodes, bool $is_wide ): array {
		$lists = $this->context->convert( $nodes );
		foreach ( array_values( $nodes ) as $index => $node ) {
			foreach ( $node->style( 'layout' )->get( 'stretch' ) ? $lists[ $index ] : array() as $block ) {
				if ( in_array( $block->name, array( 'core/group', 'core/cover' ), true ) ) {
					$block->attrs['align'] = 'full';
				}
			}
		}
		$blocks = $this->stack( $lists, Style::of( array( 'row-gap' => '0px' ) ), true );
		foreach ( $blocks as $block ) {
			if ( $is_wide && in_array( $block->name, array( 'core/group', 'core/cover' ), true ) ) {
				$block->attrs['align'] = 'full';
			}
		}
		return $blocks;
	}

	/**
	 * Blocks for a container.
	 *
	 * @param Node $node Node.
	 * @return Block[]
	 */
	public function convert( Node $node ): array {
		$layout   = $node->style( 'layout' );
		$children = $node->children;
		$merged   = null;
		if ( 'section' === $node->type && 1 === count( $children ) && $this->is_merely_a_box( $children[0] ) ) {
			// A section with one plain column is just a stack of widgets.
			$merged   = $children[0];
			$children = $merged->children;
			$layout   = $merged->style( 'layout' )->merge( $layout->only( 'max-width', 'tag' ) );
			if ( $node->style( 'layout' )->get( 'align-items' ) && null === $layout->get( 'justify-content' ) ) {
				$layout->set( 'justify-content', $node->style( 'layout' )->get( 'align-items' ) );
			}
			$this->context->open( $merged );
			$this->context->note( 'merged' );
		}
		$lists = $this->context->convert( $children );
		if ( $merged ) {
			$this->context->close( $merged );
		}

		$direction = $layout->get( 'flex-direction' ) ?? 'row';
		$display   = $layout->get( 'display' ) ?? 'flex';
		$tag       = (string) $layout->get( 'tag' );
		if ( 'a' === $tag || ( 'v4' === $node->format && $node->settings->has( 'link' ) ) ) {
			$link = Factory::link( $node->settings->get( 'link' ) );
			if ( $link ) {
				$this->context->note( 'link', $link['href'] );
			}
		}

		if ( 'grid' === $display ) {
			$block = $this->grid( $lists, $layout );
		} elseif ( 'block' === $display || 0 === strpos( $direction, 'column' ) ) {
			$block = $this->column( $lists, $layout, $display, null !== $layout->get( 'max-width' ) );
		} else {
			$block = $this->row( $lists, $layout );
		}

		$box    = $node->style( 'box' )->without( 'margin-' );
		$width  = $layout->get( 'max-width' );
		$is_box = 'constrained' === $block->attrs['layout']['type'] || ( 'default' === $block->attrs['layout']['type'] );
		if ( $width && ! $is_box ) {
			// The box keeps the background and the padding, the row inside keeps the width of the content.
			$block = $this->context->blocks()->group( array( $block ), null, array( 'type' => 'default' ) );
		}
		if ( $width ) {
			foreach ( $block->children as $index => $child ) {
				if ( 'core/separator' === $child->name ) {
					// Themes let a wide line grow out of the content; inside a group it stays as wide as the text.
					$block->children[ $index ] = $this->context->blocks()->group( array( $child ) );
				}
			}
			$block->attrs['layout'] = array(
				'type'        => 'constrained',
				'contentSize' => $width,
			);
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				$narrow = $layout->get( 'max-width', $device );
				if ( $narrow ) {
					$this->context->blocks()->responsive( $block, $device, array( 'contentSize' => $narrow ) );
				}
			}
		}
		if ( in_array( $tag, Factory::TAGS, true ) ) {
			$block->attrs = array( 'tagName' => $tag ) + $block->attrs;
		}
		$is_upright = $this->is_upright( $layout );
		$upright    = self::UPRIGHT[ $layout->get( $is_upright ? 'justify-content' : 'align-items' ) ?? 'flex-start' ] ?? 'top';
		if ( $width && ! in_array( $upright, array( 'top', 'stretch' ), true ) && ( $is_upright || $box->has( 'min-height' ) ) ) {
			// Only a flex box can move its content down, so the width limit goes one level deeper.
			$inner = $this->context->blocks()->block( 'core/group', array( 'layout' => $block->attrs['layout'] ) + $block->attrs, array(), $block->children );
			unset( $inner->attrs['tagName'] );
			$block = $this->context->blocks()->group(
				array( $inner ),
				null,
				array(
					'type'              => 'flex',
					'orientation'       => 'vertical',
					'justifyContent'    => 'stretch',
					'verticalAlignment' => $upright,
				),
				$tag
			);
		}

		if ( 'v4' === $node->format ) {
			// What is written here is inherited by everything inside.
			$box = $box->merge( $node->style( 'text' ) );
		}
		$block = $this->paint( $block, $box, $node );
		$block->label( $node->title() );
		$this->identify( $block, $node );
		$block->place = $node->style( 'item' )->merge( $node->style( 'box' )->only( 'margin-' ) );
		if ( null === $block->place->get( 'width' ) ) {
			$block->place->set( 'width', 'block' === $display ? 'auto' : '100%' );
		}
		if ( 'v3' === $node->format && null === $block->place->get( 'width', 'mobile' ) ) {
			$block->place->set( 'width', '100%', 'mobile' );
		}
		return array( $block );
	}

	/**
	 * Puts the "Advanced" settings of a widget on its blocks.
	 *
	 * @param Block[] $blocks Blocks of the widget.
	 * @param Node    $node   Node.
	 * @return Block[]
	 */
	public function frame( array $blocks, Node $node ): array {
		if ( ! $blocks ) {
			return array();
		}
		$box    = $node->style( 'box' );
		$look   = $box->without( 'margin-' );
		$margin = $box->only( 'margin-' );
		$item   = $node->style( 'item' );
		$id     = 'v3' === $node->format ? $node->settings->text( '_element_id' ) : $node->settings->text( '_cssid' );
		$names  = $node->settings->text( '_css_classes' ) . implode( ' ', $node->classes );

		if ( ! $look->is_empty() ) {
			if ( 1 !== count( $blocks ) || ! $this->takes_look( $blocks[0] ) ) {
				$blocks = array( $this->context->blocks()->group( $this->stack( array( $blocks ), new Style() ) ) );
			}
			$this->paint( $blocks[0], $look, $node );
		}
		$needs_one = '' !== $id || '' !== trim( $names ) || $item->has( 'width', 'hidden', 'align-self', 'flex-', 'order', 'column-span', 'row-span' );
		if ( $needs_one && count( $blocks ) > 1 ) {
			$blocks = array( $this->context->blocks()->group( $this->stack( array( $blocks ), new Style() ) ) );
		}
		if ( 1 === count( $blocks ) ) {
			$block = $blocks[0];
			if ( '' === ( $block->attrs['metadata']['name'] ?? '' ) ) {
				$block->label( $node->title() );
			}
			$this->identify( $block, $node );
			$block->place = $block->place->merge( $item )->merge( $margin );
			return $blocks;
		}
		$first        = $blocks[0];
		$last         = $blocks[ count( $blocks ) - 1 ];
		$first->place = $first->place->merge( $margin->only( 'margin-top' ) );
		$last->place  = $last->place->merge( $margin->only( 'margin-bottom' ) );
		foreach ( $blocks as $block ) {
			$block->place = $block->place->merge( $margin->only( 'margin-left', 'margin-right' ) );
		}
		return $blocks;
	}

	/**
	 * Puts lists of blocks below each other. In Elementor margins add to the gap, in a block layout they
	 * replace it, so the sum is written wherever an element has a margin.
	 *
	 * @param array<int, Block[]> $lists  Blocks of each element.
	 * @param Style               $gap    Look with `row-gap`.
	 * @param bool                $always Whether to write the space even without a margin.
	 * @param string              $align  Position of elements that are narrower than the container.
	 * @return Block[]
	 */
	public function stack( array $lists, Style $gap, bool $always = false, string $align = 'left' ): array {
		$blocks = array();
		$before = new Style();
		foreach ( $lists as $list ) {
			foreach ( $list as $block ) {
				$place = $block->place;
				$block = $this->sideways( $block, $align );
				$first = ! $blocks;
				if ( $always || $place->has( 'margin-top' ) || $before->has( 'margin-bottom' ) ) {
					$block = $this->push( $block, 'margin-top', $this->sum( $first ? new Style() : $gap, $before, $place, $always ) );
				}
				$before   = $place->only( 'margin-bottom' );
				$blocks[] = $block;
			}
		}
		if ( $blocks && ( $before->has( 'margin-bottom' ) || $always ) ) {
			$last            = count( $blocks ) - 1;
			$blocks[ $last ] = $this->push( $blocks[ $last ], 'margin-bottom', $this->sum( new Style(), $before, new Style(), $always ) );
		}
		return $blocks;
	}

	/**
	 * Children below each other.
	 *
	 * @param array<int, Block[]> $lists   Blocks of each child.
	 * @param Style               $layout  Layout.
	 * @param string              $display CSS display.
	 * @param bool                $limited Whether the content has a width limit; the caller then moves it down.
	 */
	private function column( array $lists, Style $layout, string $display, bool $limited ): Block {
		if ( 'column-reverse' === $layout->get( 'flex-direction' ) ) {
			$lists = array_reverse( $lists );
		}
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$direction = $layout->get( 'flex-direction', $device );
			if ( $direction && $direction !== $layout->get( 'flex-direction' ) ) {
				$this->context->note( 'column' === $direction || 'column-reverse' === $direction ? 'order' : 'responsive', 'column' === $direction || 'column-reverse' === $direction ? '' : 'flex-direction' );
			}
		}
		$this->reorder_note( $lists );
		$this->device_note( $layout, 'align-items', 'justify-content' );
		$gap     = 'block' === $display ? Style::of( array( 'row-gap' => '0px' ) ) : $layout->only( 'row-gap' );
		$align   = 'block' === $display ? 'flex-start' : ( $layout->get( 'align-items' ) ?? 'stretch' );
		$side    = array(
			'center'   => 'center',
			'flex-end' => 'right',
		)[ $align ] ?? 'left';
		$upright = 'block' === $display ? 'top' : ( self::UPRIGHT[ $layout->get( 'justify-content' ) ?? 'flex-start' ] ?? 'top' );
		if ( 'left' !== $side ) {
			foreach ( $lists as $list ) {
				foreach ( $list as $block ) {
					$this->lean( $block, $side );
				}
			}
		}
		$blocks = $this->context->blocks();
		if ( 'top' === $upright || $limited ) {
			return $blocks->group( $this->stack( $lists, $gap, false, $side ), $gap );
		}
		$children = array();
		foreach ( array_merge( ...( $lists ? $lists : array( array() ) ) ) as $block ) {
			$children[] = $this->push( $this->sideways( $block, $side ), '', $block->place->only( 'margin-top', 'margin-bottom' ) );
		}
		return $blocks->group(
			$children,
			$gap,
			array(
				'type'              => 'flex',
				'orientation'       => 'vertical',
				'justifyContent'    => 'stretch',
				'verticalAlignment' => $upright,
			)
		);
	}

	/**
	 * Reports values that are different on small screens.
	 *
	 * @param Style  $layout Layout.
	 * @param string ...$names Properties.
	 */
	private function device_note( Style $layout, string ...$names ): void {
		foreach ( $names as $name ) {
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				$own = $layout->get( $name, $device );
				if ( null !== $own && $own !== $layout->get( $name ) ) {
					$this->context->note( 'responsive', $name );
				}
			}
		}
	}

	/**
	 * Whether the order of the children is the other way round on a small screen.
	 *
	 * @param Style  $layout Layout.
	 * @param string $device `tablet` or `mobile`.
	 */
	private static function turns( Style $layout, string $device ): bool {
		$own = (string) $layout->get( 'flex-direction', $device );
		return '' !== $own && ( false !== strpos( $own, 'reverse' ) ) !== ( 'row-reverse' === $layout->get( 'flex-direction' ) );
	}

	/**
	 * Grid container.
	 *
	 * @param array<int, Block[]> $lists    Blocks of each child.
	 * @param Style               $layout   Layout.
	 */
	private function grid( array $lists, Style $layout ): Block {
		$items = $this->singles( $lists );
		$this->reorder_note( $lists );
		$counts = array();
		foreach ( Style::DEVICES as $device ) {
			$tracks = $layout->get( 'columns', $device );
			if ( null === $tracks ) {
				continue;
			}
			if ( is_numeric( $tracks ) ) {
				$counts[ $device ] = (int) $tracks;
				continue;
			}
			$counts[ $device ] = self::count_tracks( $tracks );
			$this->context->note( 'close', 'grid-template-columns: ' . $tracks );
		}
		foreach ( array( 'justify-items', 'justify-content', 'align-content', 'grid-auto-flow' ) as $name ) {
			if ( ! in_array( $layout->get( $name ), array( null, 'stretch', 'flex-start' ), true ) ) {
				$this->context->note( 'design', $name );
			}
		}
		$this->device_note( $layout, 'justify-items', 'justify-content', 'align-content', 'align-items', 'grid-auto-flow' );
		$align = $layout->get( 'align-items' );
		if ( $align && 'stretch' !== $align ) {
			$this->context->note( 'design', 'align-items' );
		}
		foreach ( $items as $block ) {
			foreach ( array( 'column', 'row' ) as $axis ) {
				$span = $block->place->get( $axis . '-span' );
				if ( $span && '1' !== $span ) {
					$block->set( array( 'style', 'layout', $axis . 'Span' ), (int) $span );
				}
				foreach ( array( 'tablet', 'mobile' ) as $device ) {
					$other = $block->place->get( $axis . '-span', $device );
					if ( $other ) {
						$this->context->blocks()->responsive( $block, $device, array( $axis . 'Span' => (int) $other ) );
					} elseif ( 'column' === $axis && $span && (int) $span > ( $counts[ $device ] ?? $counts['desktop'] ?? 3 ) ) {
						$this->context->blocks()->responsive( $block, $device, array( 'columnSpan' => 1 ) );
					}
				}
			}
		}
		return $this->equal( $items, $counts['desktop'] ?? 3, $counts['tablet'] ?? null, $counts['mobile'] ?? ( $counts['tablet'] ?? null ), $layout );
	}

	/**
	 * Children side by side.
	 *
	 * @param array<int, Block[]> $lists    Blocks of each child.
	 * @param Style               $layout   Layout.
	 */
	private function row( array $lists, Style $layout ): Block {
		$this->reorder_note( $lists );
		$items = $this->singles( $lists );
		if ( 'row-reverse' === $layout->get( 'flex-direction' ) ) {
			$items = array_reverse( $items );
		}
		$count  = count( $items );
		$widths = array();
		foreach ( Style::DEVICES as $device ) {
			foreach ( $items as $block ) {
				$widths[ $device ][] = $block->place->effective( 'width', $device ) ?? 'auto';
			}
		}
		$gap      = (float) Css::pixels( $layout->get( 'column-gap' ) );
		$wraps    = 'wrap' === $layout->get( 'flex-wrap' );
		$align    = $layout->get( 'align-items' ) ?? 'stretch';
		$justify  = $layout->get( 'justify-content' );
		$is_equal = $count > 1 && 1 === count( array_unique( $widths['desktop'] ) ) && 'auto' !== $widths['desktop'][0];
		$has_grow = (bool) array_filter( $items, static fn( Block $block ) => $block->place->has( 'flex-', 'align-self' ) );
		if ( in_array( $justify, array( 'space-around', 'space-evenly' ), true ) ) {
			$this->context->note( 'close', 'justify-content: ' . $justify );
		}

		if ( $is_equal && ! $has_grow && 'stretch' === $align ) {
			$per_row = self::fits( $widths['desktop'][0], $count, $gap, self::SCREENS['desktop'], $wraps );
			$filled  = 1 === count( array_unique( $widths['tablet'] ) ) && 1 === count( array_unique( $widths['mobile'] ) );
			$share   = self::percent( $widths['desktop'][0], self::SCREENS['desktop'] );
			if ( $filled && $per_row * $share > 90 && $per_row <= 8 ) {
				$tablet = self::fits( $widths['tablet'][0], $count, $gap, self::SCREENS['tablet'], $wraps );
				$mobile = 'column' === $layout->effective( 'flex-direction', 'mobile' ) ? 1 : self::fits( $widths['mobile'][0], $count, $gap, self::SCREENS['mobile'], true );
				$tablet = 'column' === $layout->effective( 'flex-direction', 'tablet' ) ? 1 : $tablet;
				return $this->equal( $items, $per_row, $tablet === $per_row ? null : $tablet, $mobile === $per_row ? null : $mobile, $layout );
			}
		}
		$has_boxes = (bool) array_filter( $widths['desktop'], static fn( $width ) => 'auto' !== $width );
		return $this->flexible( $items, $widths, $layout, $has_boxes, $wraps );
	}

	/**
	 * Equal columns: a grid.
	 *
	 * @param Block[]  $items   Children.
	 * @param int      $desktop Columns on desktops.
	 * @param int|null $tablet  Columns on tablets when different.
	 * @param int|null $mobile  Columns on phones when different.
	 * @param Style    $layout  Layout.
	 */
	private function equal( array $items, int $desktop, ?int $tablet, ?int $mobile, Style $layout ): Block {
		$gap = $layout->only( 'row-gap', 'column-gap' );
		foreach ( $items as $index => $block ) {
			$items[ $index ] = $this->push( $block, '', $block->place->only( 'margin-top', 'margin-bottom' ) );
		}
		$attrs = array(
			'type'        => 'grid',
			'columnCount' => $desktop,
		);
		$block = $this->context->blocks()->group( $items, $gap, $attrs );
		if ( null !== $tablet ) {
			$this->context->blocks()->responsive( $block, 'tablet', array( 'columnCount' => $tablet ) );
		}
		if ( null !== $mobile || null !== $tablet ) {
			$this->context->blocks()->responsive( $block, 'mobile', array( 'columnCount' => $mobile ?? $desktop ) );
		}
		return $block;
	}

	/**
	 * Row with items of different widths.
	 *
	 * @param Block[]                 $items     Children.
	 * @param array<string, string[]> $widths    Widths by device.
	 * @param Style                   $layout    Layout.
	 * @param bool                    $has_boxes Whether some children have a width.
	 * @param bool                    $wraps     Whether children may move to the next line.
	 */
	private function flexible( array $items, array $widths, Style $layout, bool $has_boxes, bool $wraps ): Block {
		$has_text = (bool) array_filter( $items, static fn( Block $block ) => Factory::length( $block ) > 60 );
		$nowrap   = ! $wraps && ( $has_boxes || $has_text );
		$factory  = $this->context->blocks();
		$stacks   = $nowrap;
		foreach ( $items as $index => $block ) {
			$place = $block->place;
			$width = $widths['desktop'][ $index ];
			$grow  = $place->get( 'flex-grow' );
			if ( 'auto' !== $width ) {
				$block->set(
					array( 'style', 'layout' ),
					array(
						'selfStretch' => '0' === $place->get( 'flex-shrink' ) ? 'fixedNoShrink' : 'fixed',
						'flexSize'    => $width,
					)
				);
				if ( null !== $grow && '0' !== $grow ) {
					$this->context->note( 'close', 'flex-grow' );
				}
			} elseif ( ( null !== $grow && '0' !== $grow ) || ( null === $grow && in_array( $block->name, array( 'core/separator', 'core/embed', 'core/video', 'core/accordion' ), true ) ) ) {
				$block->set( array( 'style', 'layout' ), array( 'selfStretch' => 'fill' ) );
			}
			if ( ! in_array( $place->get( 'align-self' ), array( null, $layout->get( 'align-items' ) ?? 'stretch' ), true ) ) {
				$this->context->note( 'design', 'align-self' );
			}
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				$other = $widths[ $device ][ $index ];
				if ( 'auto' === $width || $other === $width || ( 'mobile' === $device && $stacks ) ) {
					continue;
				}
				$factory->responsive(
					$block,
					$device,
					'auto' === $other ? array( 'selfStretch' => 'fit' ) : array(
						'selfStretch' => 'fixed',
						'flexSize'    => $other,
					)
				);
			}
			if ( $stacks && 'auto' !== $width ) {
				// In a vertical row the size would become a height.
				$factory->responsive( $block, 'mobile', array( 'selfStretch' => 'fit' ) );
			}
			$items[ $index ] = $this->push( $block, '', $place->only( 'margin-' ) );
		}
		$attrs = array(
			'type'              => 'flex',
			'flexWrap'          => $nowrap ? 'nowrap' : 'wrap',
			'justifyContent'    => self::SIDEWAYS[ $layout->get( 'justify-content' ) ?? 'flex-start' ] ?? 'left',
			'verticalAlignment' => self::UPRIGHT[ $layout->get( 'align-items' ) ?? 'stretch' ] ?? 'stretch',
		);
		$block = $factory->group( $items, $layout->only( 'row-gap', 'column-gap' ), $attrs );
		if ( $stacks ) {
			$factory->responsive(
				$block,
				'mobile',
				array(
					'orientation'    => 'vertical',
					'justifyContent' => 'stretch',
				)
			);
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				if ( self::turns( $layout, $device ) ) {
					$this->context->note( 'order' );
				}
			}
			if ( 0 === strpos( (string) $layout->get( 'flex-direction', 'tablet' ), 'column' ) ) {
				$factory->responsive(
					$block,
					'tablet',
					array(
						'orientation'    => 'vertical',
						'justifyContent' => 'stretch',
					)
				);
			}
		} else {
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				$own = $layout->get( 'justify-content', $device );
				if ( $own && $own !== $layout->get( 'justify-content' ) ) {
					$factory->responsive( $block, $device, array( 'justifyContent' => self::SIDEWAYS[ $own ] ?? 'left' ) );
				}
				$direction = (string) $layout->get( 'flex-direction', $device );
				if ( self::turns( $layout, $device ) ) {
					$this->context->note( 'order' );
				}
				if ( 0 === strpos( $direction, 'column' ) ) {
					$factory->responsive(
						$block,
						$device,
						array(
							'orientation'    => 'vertical',
							'justifyContent' => self::SIDEWAYS[ $layout->effective( 'align-items', $device ) ?? 'stretch' ] ?? 'stretch',
						)
					);
				}
			}
		}
		return $block;
	}

	/**
	 * Writes background, border, padding and the overlay of a box.
	 *
	 * @param Block $block Block.
	 * @param Style $box   Look.
	 * @param Node  $node  Node.
	 */
	private function paint( Block $block, Style $box, Node $node ): Block {
		$context = $this->context;
		if ( $box->has( 'background-' ) ) {
			// Themes add padding to everything with a background; Elementor does not.
			foreach ( Style::SIDES as $side ) {
				if ( null === $box->get( 'padding-' . $side ) ) {
					$box->set( 'padding-' . $side, '0px' );
				}
			}
		}
		$overlay = $node->style( 'overlay' );
		$opacity = (float) ( $overlay->get( 'opacity' ) ?? 1 );
		$layer   = null;
		if ( $overlay->has( 'background-image' ) ) {
			$context->note( 'background' );
		} elseif ( $overlay->get( 'background-gradient' ) ) {
			$layer = preg_replace_callback(
				'/#[0-9a-f]{6,8}|rgba?\([^)]+\)/',
				static fn( $found ) => Factory::fade( $found[0], $opacity ),
				$context->css( $overlay->get( 'background-gradient' ) )
			);
		} elseif ( $overlay->get( 'background-color' ) ) {
			$color = Factory::fade( $context->css( $overlay->get( 'background-color' ) ), $opacity );
			$layer = "linear-gradient(180deg,$color 0%,$color 100%)";
		}
		$hides_overlay = null !== $layer && ! $context->features->supports( $block->name, array( 'background', 'gradient' ) );
		if ( $hides_overlay && $box->get( 'background-image' ) ) {
			return $this->cover( $block, $box, $layer );
		}
		$context->style( $block, $box );
		if ( $hides_overlay || ( null !== $layer && $box->get( 'background-gradient' ) ) ) {
			$context->note( 'background' );
		} elseif ( null !== $layer ) {
			$block->set( array( 'style', 'background', 'gradient' ), $layer );
		}
		return $block;
	}

	/**
	 * Cover block for an image with an overlay in versions where a group cannot have both.
	 *
	 * @param Block  $block Group.
	 * @param Style  $box   Look.
	 * @param string $layer Overlay as a gradient.
	 */
	private function cover( Block $block, Style $box, string $layer ): Block {
		$attrs = array(
			'url'                => $box->get( 'background-image' ),
			'dimRatio'           => 100,
			'customGradient'     => $layer,
			'isUserOverlayColor' => true,
			'minHeight'          => 50,
		);
		$id    = $box->get( 'background-image-id' );
		if ( $id ) {
			$attrs['id'] = (int) $id;
		}
		if ( 'fixed' === $box->get( 'background-attachment' ) ) {
			$attrs['hasParallax'] = true;
		}
		if ( ! in_array( $box->get( 'background-size' ), array( null, 'cover' ), true ) ) {
			$this->context->note( 'close', 'background-size: cover' );
		}
		$height = $box->get( 'min-height' );
		if ( $height && preg_match( '/^([\d.]+)(px|em|rem|vw|vh)$/', $height, $match ) ) {
			$attrs['minHeight']     = floor( (float) $match[1] ) === (float) $match[1] ? (int) $match[1] : (float) $match[1];
			$attrs['minHeightUnit'] = $match[2];
		}
		$cover = $this->context->blocks()->block( 'core/cover', $attrs + $block->attrs, array(), $block->children );
		return $this->context->style( $cover, $box->without( 'background-', 'min-height' ) );
	}

	/**
	 * Id, classes and visibility.
	 *
	 * @param Block $block Block.
	 * @param Node  $node  Node.
	 */
	private function identify( Block $block, Node $node ): void {
		$settings = $node->settings;
		$id       = 'v3' === $node->format ? $settings->text( '_element_id' ) : $settings->text( '_cssid' );
		if ( '' !== $id && $this->context->features->supports( $block->name, array( 'anchor' ) ) ) {
			$block->content['anchor'] = $id;
		} elseif ( '' !== $id ) {
			$this->context->note( 'design', 'id "' . $id . '"' );
		}
		$names = Node::WIDGET === $node->kind ? $settings->text( '_css_classes' ) : $settings->text( 'css_classes' );
		$block->add_class( $names . ' ' . implode( ' ', $node->classes ) );

		$hidden = array();
		foreach ( Style::DEVICES as $device ) {
			if ( $node->style( 'item' )->get( 'hidden', $device ) ) {
				$hidden[ $device ] = false;
			}
		}
		if ( ! $hidden ) {
			return;
		}
		$block->set( array( 'metadata', 'blockVisibility' ), 3 === count( $hidden ) ? false : array( 'viewport' => $hidden ) );
	}

	/**
	 * Width and side margins of a stacked block.
	 *
	 * @param Block  $block Block.
	 * @param string $align Position of narrow blocks.
	 */
	private function sideways( Block $block, string $align ): Block {
		$place = $block->place;
		$own   = array(
			'flex-start' => 'left',
			'center'     => 'center',
			'flex-end'   => 'right',
		)[ $place->get( 'align-self' ) ?? '' ] ?? $align;
		$width = $place->get( 'width' );
		if ( $width && ! in_array( $width, array( 'auto', '100%', '100vw' ), true ) ) {
			$block = $this->context->blocks()->narrow( $block, $width, $own );
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				$other = 'mobile' === $device ? $place->effective( 'width', $device ) : $place->get( 'width', $device );
				if ( $other && $other !== $width ) {
					$this->context->blocks()->responsive( $block, $device, array( 'contentSize' => 'auto' === $other ? '100%' : $other ) );
				}
			}
			$block->place = $place->without( 'width' );
		} elseif ( $place->get( 'align-self' ) && 'stretch' !== $place->get( 'align-self' ) ) {
			$this->lean( $block, $own );
		}
		if ( ! $place->has( 'margin-left', 'margin-right' ) ) {
			return $block;
		}
		$padding = new Style();
		foreach ( Style::DEVICES as $device ) {
			foreach ( array( 'left', 'right' ) as $side ) {
				$size = $place->get( 'margin-' . $side, $device );
				if ( null === $size || Css::is_zero( $size ) || 'auto' === $size ) {
					continue;
				}
				if ( '-' === $size[0] ) {
					$this->context->note( 'design', 'negative margin-' . $side );
					continue;
				}
				$padding->set( 'padding-' . $side, $size, $device );
			}
		}
		if ( $padding->is_empty() ) {
			return $block;
		}
		$wrapped        = $this->context->blocks()->group( array( $block ), $padding );
		$wrapped->place = $place->without( 'margin-left', 'margin-right', 'width' );
		return $wrapped;
	}

	/**
	 * Moves the content of a block to the middle or to the right.
	 *
	 * @param Block  $block Block.
	 * @param string $side  `center` or `right`.
	 */
	private function lean( Block $block, string $side ): void {
		if ( 'left' === $side || $block->place->get( 'width' ) ) {
			return;
		}
		if ( 'core/buttons' === $block->name || 'core/social-links' === $block->name ) {
			if ( empty( $block->attrs['layout']['justifyContent'] ) ) {
				$block->attrs['layout'] = array(
					'type'           => 'flex',
					'justifyContent' => $side,
				);
			}
			return;
		}
		if ( in_array( $block->name, array( 'core/heading', 'core/paragraph' ), true ) ) {
			$set = $block->get( array( 'style', 'typography', 'textAlign' ) ) ?? ( $block->attrs['textAlign'] ?? ( $block->attrs['align'] ?? null ) );
			if ( null === $set ) {
				$this->context->style( $block, Style::of( array( 'text-align' => $side ) ) );
			}
			if ( Factory::length( $block ) > 60 && $set !== $side ) {
				$this->context->note( 'close', 'align-items' );
			}
			return;
		}
		if ( 'core/image' === $block->name ) {
			$block->attrs['align'] = $block->attrs['align'] ?? $side;
			return;
		}
		if ( ! in_array( $block->name, array( 'core/group', 'core/separator', 'core/spacer', 'core/html', 'core/shortcode', 'core/embed', 'core/video' ), true ) ) {
			$this->context->note( 'close', 'align-items' );
		}
	}

	/**
	 * Writes margins on a block, with a group around blocks that have none.
	 *
	 * @param Block  $block  Block.
	 * @param string $name   Property for a sum, or an empty string when the look is complete.
	 * @param Style  $margin Look with `row-gap` sums or with margins.
	 */
	private function push( Block $block, string $name, Style $margin ): Block {
		if ( '' !== $name ) {
			$named = new Style();
			foreach ( $margin->scopes() as $scope ) {
				$named->set( $name, $margin->get( 'sum', $scope ), $scope );
			}
			$margin = $named;
		}
		if ( $margin->is_empty() ) {
			return $block;
		}
		if ( ! $this->context->features->supports( $block->name, array( 'spacing', 'margin' ) ) ) {
			$place        = $block->place;
			$block        = $this->context->blocks()->group( array( $block ) );
			$block->place = $place;
		}
		$this->context->style( $block, $margin );
		return $block;
	}

	/**
	 * Gap plus the margin of the block before plus the margin of this block, by device.
	 *
	 * @param Style $gap    Look with `row-gap`.
	 * @param Style $before Look with `margin-bottom`.
	 * @param Style $place  Look with `margin-top`.
	 * @param bool  $always Whether to keep a zero.
	 */
	private function sum( Style $gap, Style $before, Style $place, bool $always ): Style {
		$sum  = new Style();
		$last = null;
		foreach ( Style::DEVICES as $device ) {
			$value = Css::add(
				Css::add( $gap->effective( 'row-gap', $device ) ?? '0', self::length( $before->effective( 'margin-bottom', $device ) ) ),
				self::length( $place->effective( 'margin-top', $device ) )
			);
			$value = Css::is_zero( $value ) ? '0px' : $value;
			// The first block starts at the edge anyway.
			if ( $value !== $last && ( $always || '0px' !== $value || null !== $last || ! $gap->is_empty() ) ) {
				$sum->set( 'sum', $value, $device );
			}
			$last = $value;
		}
		return $sum;
	}

	/**
	 * Margin as a length that can be added.
	 *
	 * @param string|null $value CSS value.
	 */
	private static function length( ?string $value ): string {
		return null === $value || 'auto' === $value ? '0' : $value;
	}

	/**
	 * One block for each child.
	 *
	 * @param array<int, Block[]> $lists Blocks of each child.
	 * @return Block[]
	 */
	private function singles( array $lists ): array {
		$items = array();
		foreach ( $lists as $list ) {
			if ( ! $list ) {
				continue;
			}
			if ( 1 === count( $list ) ) {
				$items[] = $list[0];
				continue;
			}
			$items[] = $this->context->blocks()->group( $this->stack( array( $list ), new Style() ) );
		}
		return $items;
	}

	/**
	 * Mentions a different order on some screens; a different order everywhere is applied by nobody else either.
	 *
	 * @param array<int, Block[]> $lists Blocks of each child.
	 */
	private function reorder_note( array $lists ): void {
		foreach ( $lists as $list ) {
			foreach ( $list as $block ) {
				if ( $block->place->has( 'order' ) ) {
					$this->context->note( 'order' );
					return;
				}
			}
		}
	}

	/**
	 * Whether a column has nothing of its own to draw.
	 *
	 * @param Node $column Column.
	 */
	private function is_merely_a_box( Node $column ): bool {
		$width = $column->style( 'item' )->get( 'width' );
		return ! $column->style( 'box' )->has( 'background-', 'border-', 'box-shadow', 'padding-', 'margin-' )
			&& $column->style( 'overlay' )->is_empty()
			&& ! $column->style( 'item' )->has( 'hidden' )
			&& in_array( $width, array( null, '100%' ), true )
			&& ! $column->settings->has( 'css_classes' ) && ! $column->settings->has( '_element_id' )
			&& '' === $column->title();
	}

	/**
	 * Whether a widget box can be drawn by the block itself.
	 *
	 * @param Block $block Block.
	 */
	private function takes_look( Block $block ): bool {
		if ( 'core/group' === $block->name ) {
			return ! isset( $block->attrs['style']['spacing']['padding'] ) && ! isset( $block->attrs['style']['border'] ) && ! isset( $block->attrs['backgroundColor'] ) && ! isset( $block->attrs['style']['color'] ) && ! isset( $block->attrs['style']['background'] );
		}
		return in_array( $block->name, array( 'core/heading', 'core/paragraph', 'core/list', 'core/quote' ), true )
			&& $this->context->features->supports( $block->name, array( '__experimentalBorder', 'width' ) )
			&& $this->context->features->supports( $block->name, array( 'spacing', 'padding' ) );
	}

	/**
	 * Whether children go from top to bottom.
	 *
	 * @param Style $layout Layout.
	 */
	private function is_upright( Style $layout ): bool {
		return 0 === strpos( (string) $layout->get( 'flex-direction' ), 'column' );
	}

	/**
	 * How many items of one width fit into a row.
	 *
	 * @param string $width  CSS width.
	 * @param int    $count  Number of items.
	 * @param float  $gap    Space between them.
	 * @param int    $screen Width of the row.
	 * @param bool   $wraps  Whether items may move to the next line.
	 */
	private static function fits( string $width, int $count, float $gap, int $screen, bool $wraps ): int {
		if ( ! $wraps ) {
			return $count;
		}
		$pixels = self::percent( $width, $screen ) / 100 * $screen;
		if ( $pixels <= 0 ) {
			return $count;
		}
		return max( 1, min( $count, (int) floor( ( $screen + $gap + 0.5 ) / ( $pixels + $gap ) ) ) );
	}

	/**
	 * Width as a share of a row.
	 *
	 * @param string $width  CSS width.
	 * @param int    $screen Width of the row.
	 */
	private static function percent( string $width, int $screen ): float {
		if ( preg_match( '/^([\d.]+)%$/', $width, $match ) ) {
			return (float) $match[1];
		}
		$pixels = Css::pixels( $width );
		return null === $pixels ? 100.0 : $pixels / $screen * 100;
	}

	/**
	 * Number of columns in a CSS template.
	 *
	 * @param string $template Value of `grid-template-columns`.
	 */
	private static function count_tracks( string $template ): int {
		if ( preg_match( '/repeat\(\s*(\d+)/', $template, $match ) ) {
			return max( 1, min( 16, (int) $match[1] ) );
		}
		$flat = preg_replace( '/\([^()]*\)/', '', $template );
		return max( 1, min( 16, count( preg_split( '/\s+/', trim( $flat ) ) ) ) );
	}
}
