<?php
/**
 * Reads elements of Elementor 4 ("atomic" elements).
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * In V4 every value is wrapped as `{ $$type, value }` and the look lives in classes: `styles` of the
 * element itself and global classes of the site. Both hold real CSS properties, so they map directly.
 */
final class Atomic {

	const ITEM   = array( 'align-self', 'order', 'flex-grow', 'flex-shrink', 'width', 'max-width', 'column-span', 'row-span' );
	const LAYOUT = array( 'display', 'flex-direction', 'flex-wrap', 'justify-content', 'align-items', 'align-content', 'justify-items', 'row-gap', 'column-gap', 'columns', 'grid-auto-flow' );
	const TEXT   = array( 'color', 'font-family', 'font-size', 'font-style', 'font-weight', 'letter-spacing', 'line-height', 'text-align', 'text-decoration', 'text-transform', 'column-count' );

	/**
	 * Key of a value that Elementor fills from another place, such as the post title.
	 */
	const DYNAMIC = '@dynamic';

	/**
	 * Look an element has before anybody styles it.
	 */
	const BASE = array(
		'e-flexbox'   => array(
			'display'        => 'flex',
			'flex-direction' => 'row',
			'padding'        => '10px',
		),
		'e-div-block' => array(
			'display' => 'block',
			'padding' => '10px',
		),
		'e-grid'      => array(
			'display'    => 'grid',
			'columns'    => '3',
			'row-gap'    => '20px',
			'column-gap' => '20px',
			'padding'    => '10px',
		),
	);

	/**
	 * Whether an element is stored in the V4 format.
	 *
	 * @param string               $type    Element name.
	 * @param array<string, mixed> $element Raw element.
	 */
	public static function is_atomic( string $type, array $element ): bool {
		return 0 === strpos( $type, 'e-' ) && ( isset( $element['styles'] ) || isset( $element['version'] ) || isset( $element['editor_settings'] ) || false !== strpos( (string) wp_json_encode( $element['settings'] ?? '' ), '$$type' ) || in_array( $type, Parser::V4_CONTAINERS, true ) );
	}

	/**
	 * Takes the wrappers off a value. References to variables become `@var/<id>`.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function plain( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( ! array_key_exists( '$$type', $value ) ) {
			return array_map( array( self::class, 'plain' ), $value );
		}
		$inner = $value['value'] ?? null;
		if ( ! empty( $value['disabled'] ) ) {
			return null;
		}
		switch ( $value['$$type'] ) {
			case 'global-color-variable':
			case 'global-font-variable':
			case 'global-size-variable':
			case 'global-custom-size-variable':
				return is_string( $inner ) && preg_match( '/^[\w-]+$/', $inner ) ? '@var/' . $inner : null;
			case 'html-v3':
			case 'html-v2':
				return is_array( $inner ) ? self::plain( $inner['content'] ?? '' ) : $inner;
			case 'dynamic':
				return array(
					self::DYNAMIC => is_array( $inner ) && is_string( $inner['name'] ?? null ) ? $inner['name'] : 'unknown',
					'settings'    => is_array( $inner ) ? self::plain( $inner['settings'] ?? array() ) : array(),
				);
		}
		return self::plain( $inner );
	}

	/**
	 * Fills the looks of a node.
	 *
	 * @param Node $node Node.
	 * @param Kit  $kit  Site design.
	 */
	public static function read( Node $node, Kit $kit ): void {
		$all = new Style();
		foreach ( self::BASE[ $node->type ] ?? array() as $name => $value ) {
			self::put( $node, $all, $name, $value, 'desktop', $kit );
		}
		if ( 'e-grid' === $node->type ) {
			$all->set( 'columns', '1', 'mobile' );
		}
		$local  = is_array( $node->raw['styles'] ?? null ) ? $node->raw['styles'] : array();
		$ids    = $node->settings->items( 'classes' );
		$global = array_filter( array_map( static fn( $id ) => is_string( $id ) ? $kit->global_class( $id ) : null, $ids ) );
		$own    = array();
		foreach ( $ids as $id ) {
			if ( is_string( $id ) && isset( $local[ $id ] ) ) {
				$own[] = $local[ $id ];
			} elseif ( is_string( $id ) && ! $kit->global_class( $id ) ) {
				// A class typed by hand, or one that no longer exists.
				$node->classes[] = $id;
			}
		}
		foreach ( array_merge( array_values( $global ), $own ) as $class ) {
			self::variants( $node, $all, is_array( $class['variants'] ?? null ) ? $class['variants'] : array(), $kit );
		}

		foreach ( $all->scopes() as $scope ) {
			foreach ( $all->all( $scope ) as $name => $value ) {
				$part = 'box';
				if ( in_array( $name, self::ITEM, true ) ) {
					$part = 'item';
				} elseif ( in_array( $name, self::LAYOUT, true ) ) {
					$part = 'layout';
				} elseif ( in_array( $name, self::TEXT, true ) ) {
					$part = 'text';
				}
				$node->style( $part )->set( $name, $value, $scope );
			}
		}
		self::limit( $node );
		$node->style( 'layout' )->set( 'tag', $node->settings->text( 'tag' ) );
		$attributes = $node->settings->items( 'attributes' );
		if ( $attributes ) {
			$node->lost[] = array( 'attributes', implode( ', ', array_filter( array_column( $attributes, 'key' ), 'is_string' ) ) );
		}
		if ( ! empty( $node->raw['interactions'] ) && ! in_array( $node->raw['interactions'], array( '[]', '{}', '{"items":[],"version":1}' ), true ) ) {
			$node->lost[] = array( 'animation', '' );
		}
	}

	/**
	 * Uses a largest width as the width. Blocks that are narrower than their container are made with a width limit
	 * anyway, so this comes out right unless the content alone would be narrower still.
	 *
	 * @param Node $node Node.
	 */
	private static function limit( Node $node ): void {
		$item = $node->style( 'item' );
		if ( ! $item->has( 'max-width' ) ) {
			return;
		}
		if ( $item->has( 'width' ) ) {
			$node->lost[] = array( 'design', 'max-width' );
			return;
		}
		foreach ( Style::DEVICES as $device ) {
			$item->set( 'width', $item->get( 'max-width', $device ), $device );
		}
		$node->lost[] = array( 'close', 'max-width' );
	}

	/**
	 * Applies the variants of one class.
	 *
	 * @param Node              $node     Node.
	 * @param Style             $all      Receives the values.
	 * @param array<int, mixed> $variants Variants.
	 * @param Kit               $kit      Site design.
	 */
	private static function variants( Node $node, Style $all, array $variants, Kit $kit ): void {
		foreach ( $variants as $variant ) {
			$device = $variant['meta']['breakpoint'] ?? null;
			$device = null === $device ? 'desktop' : $device;
			$state  = $variant['meta']['state'] ?? null;
			$props  = is_array( $variant['props'] ?? null ) ? $variant['props'] : array();
			if ( ! empty( $variant['custom_css']['raw'] ) ) {
				$node->lost[] = array( 'custom-css', '' );
			}
			if ( ! $props ) {
				continue;
			}
			if ( ! in_array( $device, Style::DEVICES, true ) ) {
				$node->lost[] = array( 'breakpoints', (string) $device );
				continue;
			}
			if ( null !== $state && ( 'hover' !== $state || 'desktop' !== $device ) ) {
				$node->lost[] = array( 'hover', implode( ', ', array_keys( $props ) ) . ' (' . $state . ')' );
				continue;
			}
			foreach ( $props as $name => $value ) {
				self::put( $node, $all, (string) $name, self::plain( $value ), null === $state ? $device : ':hover', $kit );
			}
		}
	}

	/**
	 * Writes one V4 property as CSS properties.
	 *
	 * @param Node   $node  Node.
	 * @param Style  $all   Receives the values.
	 * @param string $name  Property.
	 * @param mixed  $value Plain value.
	 * @param string $scope Device or state.
	 * @param Kit    $kit   Site design.
	 */
	private static function put( Node $node, Style $all, string $name, $value, string $scope, Kit $kit ): void {
		if ( null === $value || '' === $value ) {
			return;
		}
		if ( is_array( $value ) && false !== strpos( (string) wp_json_encode( $value ), '"' . self::DYNAMIC . '"' ) ) {
			$node->lost[] = array( 'empty', $name );
			return;
		}
		preg_match_all( '~@var/([\w-]+)~', (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES ), $variables );
		foreach ( $variables[1] as $id ) {
			if ( ! $kit->variable( $id ) ) {
				$node->lost[] = array( 'empty', $name );
			}
		}
		if ( 'opacity' === $name && is_array( $value ) && isset( $value['size'] ) && 100.0 === (float) $value['size'] ) {
			return;
		}
		switch ( $name ) {
			case 'color':
			case 'border-color':
				$all->set( $name, self::color( $value, $kit ), $scope );
				return;

			case 'font-family':
				$all->set( $name, self::font( $value, $kit ), $scope );
				return;

			case 'font-size':
			case 'letter-spacing':
			case 'line-height':
			case 'min-height':
			case 'width':
			case 'max-width':
			case 'height':
				$all->set( $name, self::size( $value, $kit ), $scope );
				return;

			case 'padding':
			case 'margin':
			case 'border-width':
			case 'border-radius':
				self::sides( $all, $name, $value, $scope, $kit );
				return;

			case 'gap':
				$row    = is_array( $value ) && ! isset( $value['size'] ) ? self::size( $value['row'] ?? null, $kit ) : self::size( $value, $kit );
				$column = is_array( $value ) && ! isset( $value['size'] ) ? self::size( $value['column'] ?? null, $kit ) : $row;
				$all->set( 'row-gap', $row, $scope )->set( 'column-gap', $column, $scope );
				return;

			case 'row-gap':
			case 'column-gap':
				$all->set( $name, self::size( $value, $kit ), $scope );
				return;

			case 'grid-template-columns':
				$size = is_array( $value ) ? ( $value['size'] ?? '' ) : $value;
				$all->set( 'columns', is_numeric( $size ) ? (string) (int) $size : ( is_string( $size ) && preg_match( '/^[\w\s.,%()-]+$/', $size ) ? $size : null ), $scope );
				return;

			case 'grid-column':
			case 'grid-row':
				$span = is_scalar( $value ) && preg_match( '/^(?:span\s*)?(\d{1,2})$/', (string) $value, $match ) ? $match[1] : null;
				$all->set( substr( $name, 5 ) . '-span', $span, $scope );
				return;

			case 'flex':
				$grow   = $value['flexGrow'] ?? null;
				$shrink = $value['flexShrink'] ?? null;
				$all->set( 'flex-grow', is_numeric( $grow ) ? (string) $grow : null, $scope );
				$all->set( 'flex-shrink', is_numeric( $shrink ) ? (string) $shrink : null, $scope );
				if ( ! empty( $value['flexBasis'] ) ) {
					$all->set( 'width', self::size( $value['flexBasis'], $kit ), $scope );
				}
				return;

			case 'background':
				self::background( $node, $all, is_array( $value ) ? $value : array(), $scope, $kit );
				return;

			case 'box-shadow':
				$shadows = array();
				foreach ( is_array( $value ) ? $value : array() as $shadow ) {
					$parts = array();
					foreach ( array( 'hOffset', 'vOffset', 'blur', 'spread' ) as $part ) {
						$parts[] = self::size( $shadow[ $part ] ?? null, $kit ) ?? '0';
					}
					$shadows[] = implode( ' ', array_map( static fn( $size ) => '0' === $size ? '0px' : $size, $parts ) ) . ' ' . ( self::color( $shadow['color'] ?? null, $kit ) ?? '#000' ) . ( 'inset' === ( $shadow['position'] ?? '' ) ? ' inset' : '' );
				}
				$all->set( 'box-shadow', implode( ', ', $shadows ), $scope );
				return;

			case 'display':
				if ( 'none' === $value ) {
					$node->style( 'item' )->set( 'hidden', '1', $scope );
					return;
				}
				$all->set( 'display', Css::keyword( $value, array( 'block', 'flex', 'grid', 'inline-block', 'inline-flex', 'inline', 'flow-root', 'contents' ) ), $scope );
				return;

			case 'justify-content':
			case 'align-items':
			case 'align-content':
			case 'align-self':
			case 'justify-items':
				$words = array(
					'start' => 'flex-start',
					'end'   => 'flex-end',
				);
				$all->set( $name, Css::keyword( $words[ $value ] ?? $value, array( 'flex-start', 'center', 'flex-end', 'stretch', 'baseline', 'space-between', 'space-around', 'space-evenly' ) ), $scope );
				return;

			case 'flex-direction':
			case 'flex-wrap':
			case 'grid-auto-flow':
			case 'border-style':
			case 'font-style':
			case 'font-weight':
			case 'text-align':
			case 'text-decoration':
			case 'text-transform':
				$all->set( $name, is_scalar( $value ) && preg_match( '/^[\w -]{1,30}$/', (string) $value ) ? (string) $value : null, $scope );
				return;

			case 'order':
			case 'column-count':
				$all->set( $name, is_numeric( $value ) ? (string) (int) $value : null, $scope );
				return;

			case 'content':
				// Only pseudo-elements show it, and those are reported as custom CSS.
				return;
		}
		$node->lost[] = array( 'desktop' === $scope || ':hover' === $scope ? 'design' : 'responsive', $name );
	}

	/**
	 * Background: colour, images and gradients.
	 *
	 * @param Node                 $node  Node.
	 * @param Style                $all   Receives the values.
	 * @param array<string, mixed> $value Plain value.
	 * @param string               $scope Device or state.
	 * @param Kit                  $kit   Site design.
	 */
	private static function background( Node $node, Style $all, array $value, string $scope, Kit $kit ): void {
		$all->set( 'background-color', self::color( $value['color'] ?? null, $kit ), $scope );
		if ( ! empty( $value['clip'] ) && 'border-box' !== $value['clip'] ) {
			$node->lost[] = array( 'design', 'background-clip' );
		}
		$layers = is_array( $value['background-overlay'] ?? null ) ? array_values( $value['background-overlay'] ) : array();
		$image  = false;
		$over   = false;
		foreach ( $layers as $layer ) {
			if ( isset( $layer['image'] ) ) {
				$source = $layer['image']['src'] ?? array();
				$id     = is_numeric( $source['id'] ?? null ) ? (int) $source['id'] : 0;
				$url    = $id ? (string) wp_get_attachment_image_url( $id, 'full' ) : esc_url_raw( (string) ( $source['url'] ?? '' ), array( 'http', 'https' ) );
				if ( '' === $url || $image ) {
					$node->lost[] = array( 'background', '' );
					continue;
				}
				$image = true;
				$all->set( 'background-image', $url, $scope )->set( 'background-image-id', $id ? (string) $id : null, $scope );
				$all->set( 'background-repeat', $layer['repeat'] ?? null, $scope );
				$all->set( 'background-attachment', $layer['attachment'] ?? null, $scope );
				$size = $layer['size'] ?? null;
				if ( is_array( $size ) ) {
					$size = trim( ( self::size( $size['width'] ?? null, $kit ) ?? 'auto' ) . ' ' . ( self::size( $size['height'] ?? null, $kit ) ?? 'auto' ) );
				}
				$all->set( 'background-size', $size, $scope );
				$position = $layer['position'] ?? null;
				if ( is_array( $position ) ) {
					$position = ( self::size( $position['x'] ?? null, $kit ) ?? '0' ) . ' ' . ( self::size( $position['y'] ?? null, $kit ) ?? '0' );
				}
				$all->set( 'background-position', $position, $scope );
				continue;
			}
			$gradient = null;
			if ( isset( $layer['stops'] ) && is_array( $layer['stops'] ) ) {
				$stops = array();
				foreach ( $layer['stops'] as $stop ) {
					$stops[] = ( self::color( $stop['color'] ?? null, $kit ) ?? 'transparent' ) . ' ' . Css::number( is_numeric( $stop['offset'] ?? null ) ? $stop['offset'] : 0 ) . '%';
				}
				$gradient = 'radial' === ( $layer['type'] ?? '' )
					? 'radial-gradient(circle at ' . ( preg_match( '/^[a-z ]+$/', (string) ( $layer['positions'] ?? '' ) ) ? $layer['positions'] : 'center center' ) . ',' . implode( ',', $stops ) . ')'
					: 'linear-gradient(' . Css::number( is_numeric( $layer['angle'] ?? null ) ? $layer['angle'] : 180 ) . 'deg,' . implode( ',', $stops ) . ')';
			} elseif ( isset( $layer['color'] ) ) {
				$color    = self::color( $layer['color'], $kit );
				$gradient = $color ? "linear-gradient(180deg,$color 0%,$color 100%)" : null;
			}
			if ( null === $gradient ) {
				continue;
			}
			if ( $over || 'desktop' !== $scope || $image ) {
				$node->lost[] = array( 'background', '' );
				continue;
			}
			$over = true;
			// Layers are listed from the top, so this one lies over the image that follows.
			$node->style( 'overlay' )->set( 'background-gradient', $gradient )->set( 'opacity', '1' );
		}
		if ( $over && ! $image ) {
			$all->set( 'background-gradient', $node->style( 'overlay' )->get( 'background-gradient' ), $scope );
			$node->reset( 'overlay' );
		}
	}

	/**
	 * Four sides or corners, given as one size or by logical names.
	 *
	 * @param Style  $all   Receives the values.
	 * @param string $name  Property.
	 * @param mixed  $value Plain value.
	 * @param string $scope Device or state.
	 * @param Kit    $kit   Site design.
	 */
	private static function sides( Style $all, string $name, $value, string $scope, Kit $kit ): void {
		$corners = array(
			'start-start' => 'border-top-left-radius',
			'start-end'   => 'border-top-right-radius',
			'end-end'     => 'border-bottom-right-radius',
			'end-start'   => 'border-bottom-left-radius',
		);
		$sides   = array(
			'block-start'  => 'top',
			'inline-end'   => 'right',
			'block-end'    => 'bottom',
			'inline-start' => 'left',
		);
		$single  = ! is_array( $value ) || isset( $value['size'] ) ? self::size( $value, $kit ) : null;
		foreach ( 'border-radius' === $name ? $corners : $sides as $key => $target ) {
			$size = $single ?? ( is_array( $value ) ? self::size( $value[ $key ] ?? null, $kit ) : null );
			if ( 'border-width' === $name ) {
				$target = "border-$target-width";
			} elseif ( 'border-radius' !== $name ) {
				$target = "$name-$target";
			}
			$all->set( $target, $size, $scope );
		}
	}

	/**
	 * A length; size variables are resolved because WordPress has no presets for every use of them.
	 *
	 * @param mixed $value Plain value.
	 * @param Kit   $kit   Site design.
	 */
	private static function size( $value, Kit $kit ): ?string {
		if ( self::is_reference( $value ) ) {
			$variable = $kit->variable( substr( $value, 5 ) );
			$value    = $variable['value'] ?? null;
		}
		if ( is_string( $value ) ) {
			return Css::expression( $value );
		}
		if ( is_array( $value ) && 'auto' === ( $value['unit'] ?? '' ) ) {
			return 'auto';
		}
		return Css::size( $value );
	}

	/**
	 * A colour or a reference to a colour variable that exists.
	 *
	 * @param mixed $value Plain value.
	 * @param Kit   $kit   Site design.
	 */
	private static function color( $value, Kit $kit ): ?string {
		if ( self::is_reference( $value ) ) {
			return $kit->color( $value ) ? $value : null;
		}
		return Css::color( $value );
	}

	/**
	 * A font; variables are resolved.
	 *
	 * @param mixed $value Plain value.
	 * @param Kit   $kit   Site design.
	 */
	private static function font( $value, Kit $kit ): ?string {
		if ( self::is_reference( $value ) ) {
			$variable = $kit->variable( substr( $value, 5 ) );
			return $variable && 'global-font-variable' === $variable['type'] ? $variable['value'] : null;
		}
		return Css::font( $value );
	}

	/**
	 * Whether a value points to a variable.
	 *
	 * @param mixed $value Plain value.
	 */
	private static function is_reference( $value ): bool {
		return is_string( $value ) && 0 === strpos( $value, '@var/' );
	}
}
