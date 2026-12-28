<?php
/**
 * Reads how elements are placed and framed.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * `layout` says how an element arranges its children, `box` how its own box looks,
 * `item` how it sits in its parent. All three are CSS properties by device.
 */
final class Boxes {

	/**
	 * Inner space of a column for each value of "Columns Gap" of a section.
	 */
	const COLUMN_GAPS = array(
		'no'       => '0',
		'narrow'   => '5px',
		'default'  => '10px',
		'extended' => '15px',
		'wide'     => '20px',
		'wider'    => '30px',
	);

	/**
	 * Flex or grid container.
	 *
	 * @param Node $node Node.
	 * @param Kit  $kit  Site design.
	 */
	public static function container( Node $node, Kit $kit ): void {
		$settings = $node->settings;
		$layout   = $node->style( 'layout' );
		$box      = $node->style( 'box' );
		$is_grid  = 'grid' === $settings->text( 'container_type', 'flex' );
		$layout->set( 'display', $is_grid ? 'grid' : 'flex' );

		if ( 'full' !== $settings->text( 'content_width', 'boxed' ) ) {
			$layout->set( 'max-width', $kit->content_width() );
			Controls::size( $settings, 'boxed_width', $layout, 'max-width' );
			$settings->handled( 'width*' );
		} else {
			Controls::size( $settings, 'width', $node->style( 'item' ), 'width' );
			$settings->handled( 'boxed_width*' );
		}

		$prefix               = $is_grid ? 'grid' : 'flex';
		$gap                  = $is_grid ? 'grid_gaps' : 'flex_gap';
		list( $row, $column ) = $kit->gap();
		$layout->set( 'row-gap', $row )->set( 'column-gap', $column );
		foreach ( Settings::DEVICES as $device => $suffix ) {
			self::gap( $settings->get( $gap . $suffix ), $layout, $device );
			$layout->set( 'justify-content', self::word( $settings->text( $prefix . '_justify_content' . $suffix ) ), $device );
			$layout->set( 'align-items', self::word( $settings->text( $prefix . '_align_items' . $suffix ) ), $device );
			$layout->set( 'align-content', self::word( $settings->text( $prefix . '_align_content' . $suffix ) ), $device );
			if ( $is_grid ) {
				$layout->set( 'justify-items', self::word( $settings->text( 'grid_justify_items' . $suffix ) ), $device );
				$layout->set( 'columns', self::tracks( $settings->get( 'grid_columns_grid' . $suffix, 'desktop' === $device ? array( 'size' => 3 ) : null ) ), $device );
				$settings->handled( 'grid_rows_grid' . $suffix );
			} else {
				$direction = Css::keyword( $settings->get( 'flex_direction' . $suffix ), array( 'row', 'column', 'row-reverse', 'column-reverse' ) );
				$layout->set( 'flex-direction', $direction, $device );
				$layout->set( 'flex-wrap', Css::keyword( $settings->get( 'flex_wrap' . $suffix ), array( 'wrap', 'nowrap' ) ), $device );
			}
		}
		if ( $is_grid ) {
			$settings->handled( 'flex_*' );
			if ( null === $layout->get( 'columns', 'mobile' ) ) {
				$layout->set( 'columns', '1', 'mobile' );
			}
			$layout->set( 'grid-auto-flow', 'column' === $settings->text( 'grid_auto_flow' ) ? 'column' : null );
		} else {
			$settings->handled( 'grid_*' );
			$layout->set( 'flex-direction', $layout->get( 'flex-direction' ) ?? 'column' );
		}

		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
			foreach ( $kit->container_padding( $device ) as $side => $size ) {
				$box->set( 'padding-' . $side, $size, $device );
			}
		}
		Controls::size( $settings, 'min_height', $box, 'min-height' );
		$layout->set( 'tag', $settings->text( 'html_tag' ) );
		self::look( $node, '' );
	}

	/**
	 * Old section: a row of columns.
	 *
	 * @param Node $node Node.
	 * @param Kit  $kit  Site design.
	 */
	public static function section( Node $node, Kit $kit ): void {
		$settings = $node->settings;
		$layout   = $node->style( 'layout' );
		$box      = $node->style( 'box' );
		$layout->set( 'display', 'flex' )->set( 'flex-direction', 'row' );
		if ( 'full_width' !== $settings->text( 'layout', 'boxed' ) ) {
			$layout->set( 'max-width', $kit->content_width() );
			Controls::size( $settings, 'content_width', $layout, 'max-width' );
		} else {
			$settings->handled( 'content_width*' );
		}
		$gap = $settings->text( 'gap', 'default' );
		$pad = 'custom' === $gap ? Css::size( $settings->get( 'gap_columns_custom' ) ) : ( self::COLUMN_GAPS[ $gap ] ?? '10px' );
		$pad = $pad ?? '10px';

		// Without own backgrounds the padding of the columns is just space, so it moves to the gap and the edges.
		$is_plain = true;
		foreach ( $node->children as $column ) {
			$is_plain = $is_plain && ! $column->style( 'box' )->has( 'padding-', 'background-', 'border-', 'box-shadow' );
		}
		if ( $is_plain ) {
			$layout->set( 'row-gap', self::doubled( $pad ) )->set( 'column-gap', self::doubled( $pad ) );
			if ( $layout->get( 'max-width' ) && ! Css::is_zero( $pad ) ) {
				$width = Css::pixels( $layout->get( 'max-width' ) );
				$inner = Css::pixels( self::doubled( $pad ) );
				if ( null !== $width && null !== $inner ) {
					$layout->set( 'max-width', Css::number( $width - $inner ) . 'px' );
				}
			}
		} else {
			$layout->set( 'row-gap', '0' )->set( 'column-gap', '0' );
			foreach ( $node->children as $column ) {
				foreach ( Style::SIDES as $side ) {
					if ( null === $column->style( 'box' )->get( 'padding-' . $side ) ) {
						$column->style( 'box' )->set( 'padding-' . $side, $pad );
					}
				}
			}
		}

		$positions = array(
			'top'     => 'flex-start',
			'middle'  => 'center',
			'bottom'  => 'flex-end',
			'stretch' => null,
		);
		if ( 'min-height' === $settings->text( 'height' ) || 'min-height' === $settings->text( 'height_inner' ) ) {
			Controls::size( $settings, 'custom_height', $box, 'min-height' );
			Controls::size( $settings, 'custom_height_inner', $box, 'min-height' );
			$box->set( 'min-height', $box->get( 'min-height' ) ?? '400px' );
			$layout->set( 'align-items', $positions[ $settings->text( 'column_position', 'middle' ) ] ?? null );
		} elseif ( 'full' === $settings->text( 'height' ) ) {
			$box->set( 'min-height', '100vh' );
			$layout->set( 'align-items', $positions[ $settings->text( 'column_position', 'middle' ) ] ?? null );
		} else {
			$settings->handled( 'custom_height*', 'column_position' );
		}
		$content = $positions[ $settings->text( 'content_position' ) ] ?? null;
		foreach ( $node->children as $column ) {
			$style = $column->style( 'layout' );
			$style->set( 'justify-content', $style->get( 'justify-content' ) ?? $content );
		}
		$layout->set( 'tag', $settings->text( 'html_tag' ) );
		$layout->set( 'stretch', $settings->text( 'stretch_section' ) );
		$settings->handled( 'section_layout' );
		self::look( $node, '' );
		if ( $is_plain && ! Css::is_zero( $pad ) ) {
			foreach ( Style::SIDES as $side ) {
				foreach ( Style::DEVICES as $device ) {
					$own = $box->get( 'padding-' . $side, $device );
					if ( null !== $own || 'desktop' === $device ) {
						$box->set( 'padding-' . $side, Css::add( $own ?? '0', $pad ), $device );
					}
				}
			}
		}
	}

	/**
	 * Old column.
	 *
	 * @param Node $node Node.
	 * @param Kit  $kit  Site design.
	 */
	public static function column( Node $node, Kit $kit ): void {
		$settings = $node->settings;
		$layout   = $node->style( 'layout' );
		$item     = $node->style( 'item' );
		$layout->set( 'display', 'flex' )->set( 'flex-direction', 'column' );

		$space = $settings->get( 'space_between_widgets' );
		$gap   = is_numeric( $space ) ? $space . 'px' : ( Css::size( $space ) ?? $kit->gap()[0] );
		$layout->set( 'row-gap', $gap )->set( 'column-gap', $gap );

		$share = $settings->get( '_inline_size' );
		$share = is_numeric( $share ) ? $share : $settings->get( '_column_size' );
		$item->set( 'width', is_numeric( $share ) ? Css::number( round( (float) $share, 3 ) ) . '%' : null );
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$share = $settings->get( '_inline_size_' . $device );
			$item->set( 'width', is_numeric( $share ) ? Css::number( $share ) . '%' : ( 'mobile' === $device ? '100%' : null ), $device );
		}
		$positions = array(
			'top'           => 'flex-start',
			'center'        => 'center',
			'bottom'        => 'flex-end',
			'space-between' => 'space-between',
			'space-around'  => 'space-around',
			'space-evenly'  => 'space-evenly',
		);
		$layout->set( 'justify-content', $positions[ $settings->text( 'content_position' ) ] ?? null );
		$layout->set( 'align-items', self::word( $settings->text( 'align' ) ) );
		$layout->set( 'tag', $settings->text( 'html_tag' ) );
		self::look( $node, '' );
	}

	/**
	 * Settings of the "Advanced" tab, which every element has.
	 *
	 * @param Node $node Node.
	 */
	public static function frame( Node $node ): void {
		$settings = $node->settings;
		$item     = $node->style( 'item' );
		if ( Node::WIDGET === $node->kind ) {
			self::look( $node, '_' );
			$width = $settings->text( '_element_width' );
			if ( 'initial' === $width || $settings->has( '_element_custom_width' ) ) {
				Controls::size( $settings, '_element_custom_width', $item, 'width' );
			}
			foreach ( Settings::DEVICES as $device => $suffix ) {
				$width = $settings->text( '_element_width' . $suffix );
				$item->set(
					'width',
					array(
						'inherit' => '100%',
						'auto'    => 'auto',
					)[ $width ] ?? null,
					$device
				);
			}
		}
		foreach ( Settings::DEVICES as $device => $suffix ) {
			$item->set( 'align-self', self::word( $settings->text( '_flex_align_self' . $suffix ) ), $device );
			$order = $settings->text( '_flex_order' . $suffix );
			$item->set(
				'order',
				array(
					'start' => '-99999',
					'end'   => '99999',
				)[ $order ] ?? ( 'custom' === $order ? $settings->text( '_flex_order_custom' . $suffix ) : null ),
				$device
			);
			$size = $settings->text( '_flex_size' . $suffix );
			if ( 'custom' === $size ) {
				$item->set( 'flex-grow', $settings->text( '_flex_grow' . $suffix, '1' ), $device );
				$item->set( 'flex-shrink', $settings->text( '_flex_shrink' . $suffix, '1' ), $device );
			} else {
				$settings->handled( '_flex_grow' . $suffix, '_flex_shrink' . $suffix );
				$item->set(
					'flex-grow',
					array(
						'none'   => '0',
						'grow'   => '1',
						'shrink' => '0',
					)[ $size ] ?? null,
					$device
				);
				$item->set(
					'flex-shrink',
					array(
						'none'   => '0',
						'grow'   => '0',
						'shrink' => '1',
					)[ $size ] ?? null,
					$device
				);
			}
			foreach ( array( 'column', 'row' ) as $axis ) {
				$span = $settings->text( "_grid_$axis" . $suffix );
				$span = 'custom' === $span ? $settings->text( "_grid_{$axis}_custom" . $suffix ) : $span;
				$item->set( "$axis-span", preg_match( '/^(?:span\s*)?(\d{1,2})$/', trim( $span ), $match ) ? $match[1] : null, $device );
			}
		}
		$hidden = array(
			'desktop' => 'hidden-desktop',
			'tablet'  => 'hidden-tablet',
			'mobile'  => 'hidden-phone',
		);
		foreach ( $hidden as $device => $value ) {
			if ( in_array( $settings->text( 'hide_' . $device ), array( $value, 'hidden-mobile', 'yes' ), true ) ) {
				$item->set( 'hidden', '1', $device );
			}
		}
	}

	/**
	 * Background, border, corners, shadow and spacing of the element box.
	 *
	 * @param Node   $node   Node.
	 * @param string $prefix `_` for widgets, nothing for containers.
	 */
	private static function look( Node $node, string $prefix ): void {
		$settings = $node->settings;
		$box      = $node->style( 'box' );
		Controls::background( $settings, $prefix . 'background', $box );
		Controls::border( $settings, $prefix . 'border', $box );
		Controls::sides( $settings, $prefix . 'border_radius', $box, 'border-radius' );
		Controls::shadow( $settings, $prefix . 'box_shadow', $box );
		Controls::sides( $settings, $prefix . 'padding', $box, 'padding' );
		Controls::sides( $settings, $prefix . 'margin', $box, 'margin' );
		if ( '' === $prefix ) {
			Controls::background( $settings, 'background_overlay', $node->style( 'overlay' ) );
			$opacity = $settings->get( 'background_overlay_opacity' );
			$opacity = is_array( $opacity ) && is_numeric( $opacity['size'] ?? null ) ? $opacity['size'] : '0.5';
			$node->style( 'overlay' )->set( 'opacity', $node->style( 'overlay' )->is_empty() ? null : (string) $opacity );
		}
	}

	/**
	 * Gap value: `{ row, column, unit }`, or `{ size, unit }` in older pages.
	 *
	 * @param mixed  $value  Raw value.
	 * @param Style  $layout Receives the values.
	 * @param string $device Device.
	 */
	private static function gap( $value, Style $layout, string $device ): void {
		if ( ! is_array( $value ) ) {
			return;
		}
		foreach ( array( 'row', 'column' ) as $axis ) {
			$size = $value[ $axis ] ?? '';
			$size = '' === $size ? ( $value['size'] ?? '' ) : $size;
			$layout->set(
				$axis . '-gap',
				Css::size(
					array(
						'size' => $size,
						'unit' => $value['unit'] ?? 'px',
					)
				),
				$device
			);
		}
	}

	/**
	 * Alignment word in its flexbox form.
	 *
	 * @param string $value Setting.
	 */
	private static function word( string $value ): ?string {
		$words = array(
			'start' => 'flex-start',
			'end'   => 'flex-end',
			'left'  => 'flex-start',
			'right' => 'flex-end',
		);
		return Css::keyword( $words[ $value ] ?? $value, array( 'flex-start', 'center', 'flex-end', 'stretch', 'baseline', 'space-between', 'space-around', 'space-evenly' ) );
	}

	/**
	 * Number of grid columns, or the custom template.
	 *
	 * @param mixed $value Slider value.
	 */
	private static function tracks( $value ): ?string {
		$size = is_array( $value ) ? ( $value['size'] ?? '' ) : '';
		if ( is_numeric( $size ) ) {
			return (string) max( 1, min( 16, (int) $size ) );
		}
		return is_string( $size ) && '' !== $size && preg_match( '/^[\w\s.,%()-]+$/', $size ) ? $size : null;
	}

	/**
	 * Twice a length.
	 *
	 * @param string $size CSS length.
	 */
	private static function doubled( string $size ): string {
		return Css::add( $size, $size );
	}
}
