<?php
/**
 * Puts a look on a block.
 *
 * @package Crossover
 */

namespace Crossover\Block;

use Crossover\Elementor\Css;
use Crossover\Style\Style;
use Crossover\Style\Tokens;

defined( 'ABSPATH' ) || exit;

/**
 * Translates CSS properties into block attributes. What a block cannot show is returned to the caller,
 * who has to report it.
 */
final class Appearance {

	/**
	 * Attributes that hold the name of a preset. Other places refer to it as `var:preset|kind|name`.
	 */
	const PRESET = array(
		'color'            => 'textColor',
		'background-color' => 'backgroundColor',
		'border-color'     => 'borderColor',
		'font-size'        => 'fontSize',
		'font-family'      => 'fontFamily',
	);

	/**
	 * CSS property => path in the `style` attribute, path in the block supports.
	 */
	const MAP = array(
		'color'                 => array( array( 'color', 'text' ), array( 'color', 'text' ) ),
		'link-color'            => array( array( 'elements', 'link', 'color', 'text' ), array( 'color', 'link' ) ),
		'background-color'      => array( array( 'color', 'background' ), array( 'color', 'background' ) ),
		'background-gradient'   => array( array( 'color', 'gradient' ), array( 'color', 'gradients' ) ),
		'background-size'       => array( array( 'background', 'backgroundSize' ), array( 'background', 'backgroundSize' ) ),
		'background-position'   => array( array( 'background', 'backgroundPosition' ), array( 'background', 'backgroundImage' ) ),
		'background-repeat'     => array( array( 'background', 'backgroundRepeat' ), array( 'background', 'backgroundImage' ) ),
		'background-attachment' => array( array( 'background', 'backgroundAttachment' ), array( 'background', 'backgroundImage' ) ),
		'font-size'             => array( array( 'typography', 'fontSize' ), array( 'typography', 'fontSize' ) ),
		'font-family'           => array( array( 'typography', 'fontFamily' ), array( 'typography', 'fontFamily' ) ),
		'font-weight'           => array( array( 'typography', 'fontWeight' ), array( 'typography', 'fontWeight' ) ),
		'font-style'            => array( array( 'typography', 'fontStyle' ), array( 'typography', 'fontStyle' ) ),
		'line-height'           => array( array( 'typography', 'lineHeight' ), array( 'typography', 'lineHeight' ) ),
		'letter-spacing'        => array( array( 'typography', 'letterSpacing' ), array( 'typography', 'letterSpacing' ) ),
		'text-transform'        => array( array( 'typography', 'textTransform' ), array( 'typography', 'textTransform' ) ),
		'text-decoration'       => array( array( 'typography', 'textDecoration' ), array( 'typography', 'textDecoration' ) ),
		'column-count'          => array( array( 'typography', 'textColumns' ), array( 'typography', 'textColumns' ) ),
		'padding-top'           => array( array( 'spacing', 'padding', 'top' ), array( 'spacing', 'padding' ) ),
		'padding-right'         => array( array( 'spacing', 'padding', 'right' ), array( 'spacing', 'padding' ) ),
		'padding-bottom'        => array( array( 'spacing', 'padding', 'bottom' ), array( 'spacing', 'padding' ) ),
		'padding-left'          => array( array( 'spacing', 'padding', 'left' ), array( 'spacing', 'padding' ) ),
		'margin-top'            => array( array( 'spacing', 'margin', 'top' ), array( 'spacing', 'margin' ) ),
		'margin-right'          => array( array( 'spacing', 'margin', 'right' ), array( 'spacing', 'margin' ) ),
		'margin-bottom'         => array( array( 'spacing', 'margin', 'bottom' ), array( 'spacing', 'margin' ) ),
		'margin-left'           => array( array( 'spacing', 'margin', 'left' ), array( 'spacing', 'margin' ) ),
		'min-height'            => array( array( 'dimensions', 'minHeight' ), array( 'dimensions', 'minHeight' ) ),
		'box-shadow'            => array( array( 'shadow' ), array( 'shadow' ) ),
		'border-style'          => array( array( 'border', 'style' ), array( 'border', 'style' ) ),
		'border-color'          => array( array( 'border', 'color' ), array( 'border', 'color' ) ),
	);

	/**
	 * What this WordPress can do.
	 *
	 * @var Features
	 */
	private $features;

	/**
	 * Presets.
	 *
	 * @var Tokens
	 */
	private $tokens;

	/**
	 * Builds the translator.
	 *
	 * @param Features $features What this WordPress can do.
	 * @param Tokens   $tokens   Presets.
	 */
	public function __construct( Features $features, Tokens $tokens ) {
		$this->features = $features;
		$this->tokens   = $tokens;
	}

	/**
	 * Applies a look.
	 *
	 * @param Block $block Block.
	 * @param Style $style Look.
	 * @return string[] What could not be applied: `property` or `property@scope`.
	 */
	public function apply( Block $block, Style $style ): array {
		$missed = $this->write( $block, $style->all(), array(), $block->name );

		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$values = $style->all( $device );
			if ( 'mobile' === $device ) {
				// In WordPress the tablet look does not reach phones, in Elementor it does.
				$values += $style->all( 'tablet' );
			}
			$values = array_filter(
				$values,
				static fn( $value, $name ) => $value !== $style->get( $name ),
				ARRAY_FILTER_USE_BOTH
			);
			if ( ! $values ) {
				continue;
			}
			foreach ( $this->write( $block, $values, array( '@' . $device ), $block->name ) as $name ) {
				$missed[] = $name . '@' . $device;
			}
		}

		$hover = $style->all( ':hover' );
		if ( isset( $hover['link-color'] ) && $this->features->supports( $block->name, array( 'color', 'link' ) ) ) {
			$block->set( array( 'style', 'elements', 'link', ':hover', 'color', 'text' ), $this->value( 'link-color', $hover['link-color'] ) );
			unset( $hover['link-color'] );
		}
		if ( $hover ) {
			$left = $this->features->hover( $block->name ) ? $this->write( $block, $hover, array( ':hover' ), $block->name ) : array_keys( $hover );
			foreach ( $left as $name ) {
				$missed[] = $name . '@hover';
			}
		}
		return $missed;
	}

	/**
	 * CSS value for a place that has no preset support, such as a cover overlay.
	 *
	 * @param string $value Value or reference.
	 */
	public function css( string $value ): string {
		return $this->tokens->css( $value );
	}

	/**
	 * Presets.
	 */
	public function tokens(): Tokens {
		return $this->tokens;
	}

	/**
	 * Value for a spacing attribute: a preset when there is one.
	 *
	 * @param string $value CSS length.
	 */
	public function spacing( string $value ): string {
		$slug = $this->tokens->spacing( $value );
		return $slug ? 'var:preset|spacing|' . $slug : $value;
	}

	/**
	 * Writes one set of values.
	 *
	 * @param Block                 $block  Block.
	 * @param array<string, string> $values CSS properties.
	 * @param string[]              $state  Path of a device or state inside `style`.
	 * @param string                $name   Block name for the support check.
	 * @return string[] Properties that could not be written.
	 */
	private function write( Block $block, array $values, array $state, string $name ): array {
		$missed = array();
		$put    = static function ( array $path, $value ) use ( $block, $state ) {
			$block->set( array_merge( array( 'style' ), $state, $path ), $value );
		};

		$this->write_borders( $values, $name, $put, $missed );
		$this->write_gap( $values, $name, $put, $missed );
		$this->write_background_image( $values, $name, $put, $missed );

		foreach ( $values as $property => $value ) {
			if ( 'text-align' === $property ) {
				if ( ! $this->write_text_align( $block, $value, $state, $name, $put ) ) {
					$missed[] = $property;
				}
				continue;
			}
			if ( ! isset( self::MAP[ $property ] ) ) {
				$missed[] = $property;
				continue;
			}
			list( $path, $support ) = self::MAP[ $property ];
			if ( ! $this->features->supports( $name, $support ) || ( 'spacing' === $support[0] && ! $this->has_side( $name, $support[1], $path[2] ) ) ) {
				if ( ! Css::is_zero( $value ) && 'none' !== $value ) {
					$missed[] = $property;
				}
				continue;
			}
			$value = $this->value( $property, $value );
			if ( ! $state && isset( self::PRESET[ $property ] ) && preg_match( '/^var:preset\|[\w-]+\|(.+)$/', $value, $match ) ) {
				$block->attrs[ self::PRESET[ $property ] ] = $match[1];
				continue;
			}
			$put( $path, $value );
		}
		return $missed;
	}

	/**
	 * Whether a block supports one side of a margin or padding.
	 *
	 * @param string $name    Block name.
	 * @param string $feature `padding` or `margin`.
	 * @param string $side    Side.
	 */
	private function has_side( string $name, string $feature, string $side ): bool {
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$sides = $type ? ( $type->supports['spacing'][ $feature ] ?? false ) : false;
		if ( ! is_array( $sides ) ) {
			return (bool) $sides;
		}
		$axis = in_array( $side, array( 'top', 'bottom' ), true ) ? 'vertical' : 'horizontal';
		return in_array( $side, $sides, true ) || in_array( $axis, $sides, true );
	}

	/**
	 * Value for the `style` attribute, as a preset reference where possible.
	 *
	 * @param string $property CSS property.
	 * @param string $value    Value or reference.
	 */
	private function value( string $property, string $value ): string {
		if ( in_array( $property, array( 'color', 'link-color', 'background-color', 'border-color' ), true ) ) {
			$slug = $this->tokens->color( $value );
			return $slug ? 'var:preset|color|' . $slug : $this->tokens->css( $value );
		}
		if ( 'font-size' === $property ) {
			$slug = $this->tokens->font_size( $value );
			return $slug ? 'var:preset|font-size|' . $slug : $value;
		}
		if ( 'font-family' === $property ) {
			$slug = $this->tokens->font_family( $value );
			return $slug ? 'var:preset|font-family|' . $slug : Tokens::font_stack( $this->tokens->css( $value ) );
		}
		if ( 0 === strpos( $property, 'padding-' ) || 0 === strpos( $property, 'margin-' ) ) {
			return $this->spacing( $value );
		}
		if ( 'line-height' === $property && preg_match( '/^([\d.]+)em$/', $value, $match ) ) {
			return $match[1];
		}
		return $this->tokens->css( $value );
	}

	/**
	 * Text alignment.
	 *
	 * @param Block    $block Block.
	 * @param string   $value Alignment.
	 * @param string[] $state Path of a device or state.
	 * @param string   $name  Block name.
	 * @param callable $put   Writes into `style`.
	 */
	private function write_text_align( Block $block, string $value, array $state, string $name, callable $put ): bool {
		$value = array(
			'start' => 'left',
			'end'   => 'right',
		)[ $value ] ?? $value;
		if ( ! in_array( $value, array( 'left', 'center', 'right' ), true ) ) {
			return false;
		}
		if ( $this->features->supports( $name, array( 'typography', 'textAlign' ) ) ) {
			$put( array( 'typography', 'textAlign' ), $value );
			return true;
		}
		// This block has an attribute of its own for it.
		if ( 'core/quote' === $name && ! $state ) {
			$block->attrs['textAlign'] = $value;
			return true;
		}
		return false;
	}

	/**
	 * Borders: equal sides and corners become one value.
	 *
	 * @param array<string, string> $values CSS properties; handled ones are removed.
	 * @param string                $name   Block name.
	 * @param callable              $put    Writes into `style`.
	 * @param string[]              $missed Receives properties that could not be written.
	 */
	private function write_borders( array &$values, string $name, callable $put, array &$missed ): void {
		$corners = array(
			'topLeft'     => 'border-top-left-radius',
			'topRight'    => 'border-top-right-radius',
			'bottomRight' => 'border-bottom-right-radius',
			'bottomLeft'  => 'border-bottom-left-radius',
		);
		$radius  = array();
		foreach ( $corners as $key => $property ) {
			if ( isset( $values[ $property ] ) ) {
				$radius[ $key ] = $values[ $property ];
				unset( $values[ $property ] );
			}
		}
		if ( array_filter( $radius, static fn( $size ) => ! Css::is_zero( $size ) ) || ( $radius && 'core/button' === $name ) ) {
			if ( $this->features->supports( $name, array( 'border', 'radius' ) ) ) {
				$radius = array_map( static fn( $size ) => '0' === $size ? '0px' : $size, $radius );
				$put( array( 'border', 'radius' ), 4 === count( $radius ) && 1 === count( array_unique( $radius ) ) ? reset( $radius ) : $radius );
			} else {
				$missed[] = 'border-radius';
			}
		}
		$widths = array();
		foreach ( Style::SIDES as $side ) {
			if ( isset( $values[ "border-$side-width" ] ) ) {
				$widths[ $side ] = $values[ "border-$side-width" ];
				unset( $values[ "border-$side-width" ] );
			}
		}
		if ( ! $widths ) {
			return;
		}
		if ( ! $this->features->supports( $name, array( 'border', 'width' ) ) ) {
			if ( array_filter( $widths, static fn( $size ) => ! Css::is_zero( $size ) ) ) {
				$missed[] = 'border';
			}
			unset( $values['border-style'], $values['border-color'] );
			return;
		}
		if ( 4 === count( $widths ) && 1 === count( array_unique( $widths ) ) ) {
			$put( array( 'border', 'width' ), '0' === $widths['top'] ? '0px' : $widths['top'] );
			return;
		}
		$color = isset( $values['border-color'] ) ? $this->value( 'border-color', $values['border-color'] ) : null;
		$line  = $values['border-style'] ?? null;
		unset( $values['border-color'], $values['border-style'] );
		foreach ( $widths as $side => $width ) {
			if ( Css::is_zero( $width ) ) {
				continue;
			}
			$put(
				array( 'border', $side ),
				array_filter(
					array(
						'color' => $color,
						'style' => $line,
						'width' => $width,
					)
				)
			);
		}
	}

	/**
	 * Space between children.
	 *
	 * @param array<string, string> $values CSS properties; handled ones are removed.
	 * @param string                $name   Block name.
	 * @param callable              $put    Writes into `style`.
	 * @param string[]              $missed Receives properties that could not be written.
	 */
	private function write_gap( array &$values, string $name, callable $put, array &$missed ): void {
		$row    = $values['row-gap'] ?? null;
		$column = $values['column-gap'] ?? null;
		unset( $values['row-gap'], $values['column-gap'] );
		if ( null === $row && null === $column ) {
			return;
		}
		if ( ! $this->features->supports( $name, array( 'spacing', 'blockGap' ) ) ) {
			$missed[] = 'gap';
			return;
		}
		$row    = null === $row ? null : $this->spacing( $row );
		$column = null === $column ? null : $this->spacing( $column );
		if ( null === $column || $row === $column ) {
			$put( array( 'spacing', 'blockGap' ), $row );
			return;
		}
		$put(
			array( 'spacing', 'blockGap' ),
			array_filter(
				array(
					'top'  => $row,
					'left' => $column,
				),
				static fn( $size ) => null !== $size
			)
		);
	}

	/**
	 * Background image.
	 *
	 * @param array<string, string> $values CSS properties; handled ones are removed.
	 * @param string                $name   Block name.
	 * @param callable              $put    Writes into `style`.
	 * @param string[]              $missed Receives properties that could not be written.
	 */
	private function write_background_image( array &$values, string $name, callable $put, array &$missed ): void {
		$url = $values['background-image'] ?? null;
		$id  = $values['background-image-id'] ?? null;
		unset( $values['background-image'], $values['background-image-id'] );
		if ( ! $url ) {
			return;
		}
		if ( ! $this->features->supports( $name, array( 'background', 'backgroundImage' ) ) ) {
			$missed[] = 'background-image';
			unset( $values['background-size'], $values['background-position'], $values['background-repeat'], $values['background-attachment'] );
			return;
		}
		$image = array(
			'url'    => $url,
			'source' => 'file',
			'title'  => wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
		);
		if ( $id ) {
			$image['id'] = (int) $id;
		}
		$put( array( 'background', 'backgroundImage' ), $image );
		// Without a size WordPress would stretch the image over the block; Elementor leaves it as it is.
		$values += array(
			'background-size'     => 'auto',
			'background-position' => '0% 0%',
		);
	}
}
