<?php
/**
 * Writes blocks the way the editor would save them.
 *
 * @package Crossover
 */

namespace Crossover\Block;

defined( 'ABSPATH' ) || exit;

/**
 * The editor compares stored HTML with the HTML it would write itself and complains about any difference.
 * So this class follows the `save` function of every block it knows, and the editor test checks each of them.
 */
final class Markup {

	/**
	 * What this WordPress can do.
	 *
	 * @var Features
	 */
	private $features;

	/**
	 * Builds the writer.
	 *
	 * @param Features $features What this WordPress can do.
	 */
	public function __construct( Features $features ) {
		$this->features = $features;
	}

	/**
	 * Post content for a list of blocks.
	 *
	 * @param Block[] $blocks Blocks.
	 */
	public function write( array $blocks ): string {
		$parsed = array();
		foreach ( $blocks as $block ) {
			$parsed[] = $this->parsed( $block );
		}
		return implode( "\n\n", array_map( 'serialize_block', $parsed ) );
	}

	/**
	 * Block in the shape that WordPress uses for parsed blocks.
	 *
	 * @param Block $block Block.
	 * @return array<string, mixed>
	 */
	private function parsed( Block $block ): array {
		$anchor = preg_replace( '/[\s"\'<>&]+/', '-', trim( (string) ( $block->content['anchor'] ?? '' ) ) );
		if ( '' !== $anchor ) {
			$block->content['anchor'] = $anchor;
			$block->attrs['anchor']   = $anchor;
		}
		list( $before, $after ) = $this->save( $block );

		$inner_content = array( "\n" . $before );
		$inner_blocks  = array();
		foreach ( $block->children as $index => $child ) {
			if ( $index > 0 ) {
				$inner_content[] = "\n\n";
			}
			$inner_content[] = null;
			$inner_blocks[]  = $this->parsed( $child );
		}
		$inner_content[] = $after . "\n";
		if ( ! $inner_blocks ) {
			$inner_content = array( "\n" . $before . $after . "\n" );
		}
		if ( '' === $before . $after ) {
			$inner_content = $inner_blocks ? array_slice( $inner_content, 1, -1 ) : array();
		}
		return array(
			'blockName'    => $block->name,
			'attrs'        => self::without_defaults( $block ),
			'innerBlocks'  => $inner_blocks,
			'innerHTML'    => implode( '', array_filter( $inner_content, 'is_string' ) ),
			'innerContent' => $inner_content,
		);
	}

	/**
	 * Attributes without those that say what the block does anyway; the editor leaves them out as well.
	 *
	 * @param Block $block Block.
	 * @return array<string, mixed>
	 */
	private static function without_defaults( Block $block ): array {
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $block->name );
		$known = $type ? $type->get_attributes() : array();
		return array_filter(
			$block->attrs,
			static fn( $value, $name ) => ! isset( $known[ $name ]['default'] ) || $known[ $name ]['default'] !== $value,
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * HTML before and after the inner blocks.
	 *
	 * @param Block $block Block.
	 * @return array{0: string, 1: string}
	 */
	private function save( Block $block ): array {
		$attrs   = $block->attrs;
		$content = $block->content;
		$text    = (string) ( $content['content'] ?? '' );

		switch ( $block->name ) {
			case 'core/paragraph':
				$classes = array();
				if ( ! empty( $attrs['align'] ) && ! in_array( $attrs['align'], array( 'wide', 'full' ), true ) ) {
					$classes[] = 'has-text-align-' . $attrs['align'];
				}
				if ( ! empty( $attrs['dropCap'] ) && ! in_array( $attrs['align'] ?? '', array( 'center', 'right' ), true ) ) {
					$classes[] = 'has-drop-cap';
				}
				return array( '<p' . $this->props( $block, $classes ) . '>' . $text, '</p>' );

			case 'core/heading':
				$tag     = 'h' . (int) ( $attrs['level'] ?? 2 );
				$classes = empty( $attrs['textAlign'] ) ? array() : array( 'has-text-align-' . $attrs['textAlign'] );
				return array( "<$tag" . $this->props( $block, $classes ) . '>' . $text, "</$tag>" );

			case 'core/list':
				$tag   = empty( $attrs['ordered'] ) ? 'ul' : 'ol';
				$extra = array();
				if ( ! empty( $attrs['ordered'] ) && ! empty( $attrs['type'] ) && 'decimal' !== $attrs['type'] ) {
					$extra['list-style-type'] = $attrs['type'];
				}
				$other = array(
					'reversed' => ! empty( $attrs['reversed'] ),
					'start'    => $attrs['start'] ?? null,
				);
				return array( "<$tag" . $this->attributes( $other ) . $this->props( $block, array(), $extra ) . '>', "</$tag>" );

			case 'core/list-item':
				return array( '<li' . $this->props( $block ) . '>' . $text, '</li>' );

			case 'core/quote':
				$cite    = (string) ( $content['citation'] ?? '' );
				$classes = empty( $attrs['textAlign'] ) ? array() : array( 'has-text-align-' . $attrs['textAlign'] );
				return array( '<blockquote' . $this->props( $block, $classes ) . '>', ( '' === $cite ? '' : '<cite>' . $cite . '</cite>' ) . '</blockquote>' );

			case 'core/code':
				return array( '<pre' . $this->props( $block ) . '><code>' . $text . '</code>', '</pre>' );

			case 'core/preformatted':
				return array( '<pre' . $this->props( $block ) . '>' . $text, '</pre>' );

			case 'core/group':
				$tag = $attrs['tagName'] ?? 'div';
				return array( "<$tag" . $this->props( $block ) . '>', "</$tag>" );

			case 'core/columns':
				$classes = array();
				if ( ! empty( $attrs['verticalAlignment'] ) ) {
					$classes[] = 'are-vertically-aligned-' . $attrs['verticalAlignment'];
				}
				if ( isset( $attrs['isStackedOnMobile'] ) && ! $attrs['isStackedOnMobile'] ) {
					$classes[] = 'is-not-stacked-on-mobile';
				}
				return array( '<div' . $this->props( $block, $classes ) . '>', '</div>' );

			case 'core/column':
				$classes = empty( $attrs['verticalAlignment'] ) ? array() : array( 'is-vertically-aligned-' . $attrs['verticalAlignment'] );
				$extra   = empty( $attrs['width'] ) ? array() : array( 'flex-basis' => $attrs['width'] );
				return array( '<div' . $this->props( $block, $classes, $extra ) . '>', '</div>' );

			case 'core/buttons':
				$classes = empty( $attrs['fontSize'] ) && empty( $attrs['style']['typography']['fontSize'] ) ? array() : array( 'has-custom-font-size' );
				return array( '<div' . $this->props( $block, $classes ) . '>', '</div>' );

			case 'core/button':
				return array( $this->button( $block ), '' );

			case 'core/image':
				return array( $this->image( $block ), '' );

			case 'core/gallery':
				$classes = array( 'has-nested-images', isset( $attrs['columns'] ) ? 'columns-' . (int) $attrs['columns'] : 'columns-default' );
				if ( $attrs['imageCrop'] ?? true ) {
					$classes[] = 'is-cropped';
				}
				return array( '<figure' . $this->props( $block, $classes ) . '>', '</figure>' );

			case 'core/cover':
				return $this->cover( $block );

			case 'core/media-text':
				return $this->media_text( $block );

			case 'core/separator':
				return array( $this->separator( $block ), '' );

			case 'core/spacer':
				// In a row the space may come from the layout. The editor leaves the height out then.
				$height = in_array( $attrs['style']['layout']['selfStretch'] ?? '', array( 'fill', 'fit' ), true ) ? array() : array( 'height' => $attrs['height'] ?? '100px' );
				return array( '<div' . $this->props( $block, array(), $height, array( 'aria-hidden' => 'true' ) ) . '>', '</div>' );

			case 'core/video':
				$video = array(
					'autoplay'    => ! empty( $content['autoplay'] ),
					'controls'    => $content['controls'] ?? true,
					'loop'        => ! empty( $content['loop'] ),
					'muted'       => ! empty( $content['muted'] ),
					'poster'      => $content['poster'] ?? null,
					'src'         => $content['src'] ?? null,
					'playsinline' => ! empty( $content['playsInline'] ),
				);
				return array( '<figure' . $this->props( $block ) . '><video' . $this->attributes( $video ) . '></video>', '</figure>' );

			case 'core/embed':
				$type     = $attrs['type'] ?? '';
				$provider = $attrs['providerNameSlug'] ?? '';
				$classes  = array_filter( array( $type ? "is-type-$type" : '', $provider ? "is-provider-$provider" : '', $provider ? "wp-block-embed-$provider" : '' ) );
				return array( '<figure' . $this->props( $block, $classes ) . '><div class="wp-block-embed__wrapper">' . "\n" . esc_html( $attrs['url'] ?? '' ) . "\n" . '</div>', '</figure>' );

			case 'core/table':
				// Colours and borders go to the table itself.
				list( $classes, $css ) = $this->design( $block, 'inner' );

				$look = $this->attributes(
					array(
						'class' => implode( ' ', $classes ),
						'style' => $this->css( $css ),
					)
				);
				return array( '<figure' . $this->props( $block ) . '>' . preg_replace( '/^<table>/', '<table' . addcslashes( $look, '\\$' ) . '>', $text ), '</figure>' );

			case 'core/details':
				$open = array( 'open' => ! empty( $attrs['showContent'] ) );
				return array( '<details' . $this->props( $block, array(), array(), $open ) . '><summary>' . ( $content['summary'] ?? '' ) . '</summary>', '</details>' );

			case 'core/accordion':
				return array( '<div' . $this->props( $block, array(), array(), array( 'role' => 'group' ) ) . '>', '</div>' );

			case 'core/accordion-item':
				return array( '<div' . $this->props( $block, empty( $attrs['openByDefault'] ) ? array() : array( 'is-open' ) ) . '>', '</div>' );

			case 'core/accordion-heading':
				return array( $this->accordion_heading( $block ), '' );

			case 'core/accordion-panel':
				return array( '<div' . $this->props( $block, array(), array(), array( 'role' => 'region' ) ) . '>', '</div>' );

			case 'core/tabs':
			case 'core/tab-panels':
				return array( '<div' . $this->props( $block ) . '>', '</div>' );

			case 'core/tab-list':
				return array( $this->tab_list( $block ), '' );

			case 'core/tab-panel':
				$role = array(
					'role'     => 'tabpanel',
					'tabindex' => '0',
				);
				return array( '<section' . $this->props( $block, array(), array(), $role ) . '>', '</section>' );

			case 'core/social-links':
				$classes = array();
				if ( ! empty( $attrs['size'] ) ) {
					$classes[] = $attrs['size'];
				}
				if ( ! empty( $attrs['showLabels'] ) ) {
					$classes[] = 'has-visible-labels';
				}
				if ( ! empty( $attrs['iconColorValue'] ) ) {
					$classes[] = 'has-icon-color';
				}
				if ( ! empty( $attrs['iconBackgroundColorValue'] ) ) {
					$classes[] = 'has-icon-background-color';
				}
				return array( '<ul' . $this->props( $block, $classes ) . '>', '</ul>' );

			case 'core/html':
			case 'core/shortcode':
				return array( $text, '' );
		}
		// Blocks rendered by the server keep nothing in the HTML.
		return array( (string) ( $content['html'] ?? '' ), '' );
	}

	/**
	 * Class, style and id that WordPress adds for the design attributes of a block.
	 *
	 * @param Block                $block   Block.
	 * @param string[]             $classes Classes the block adds itself.
	 * @param array<string, mixed> $css     Styles the block adds itself.
	 * @param array<string, mixed> $other   Other HTML attributes.
	 */
	private function props( Block $block, array $classes = array(), array $css = array(), array $other = array() ): string {
		$attrs = $block->attrs;
		if ( ! in_array( $block->name, array( 'core/paragraph', 'core/list-item' ), true ) ) {
			array_unshift( $classes, 'wp-block-' . str_replace( 'core/', '', $block->name ) );
		}
		if ( ! empty( $attrs['align'] ) && ( 'core/paragraph' !== $block->name || in_array( $attrs['align'], array( 'wide', 'full' ), true ) ) ) {
			$classes[] = 'align' . $attrs['align'];
		}
		list( $design_classes, $design_css ) = $this->design( $block, 'outer' );
		$classes                             = array_merge( $classes, $design_classes );
		$css                                 = array_merge( $design_css, $css );
		if ( ! empty( $attrs['className'] ) ) {
			$classes[] = $attrs['className'];
		}
		$other['class'] = implode( ' ', array_unique( $classes ) );
		$other['id']    = $block->content['anchor'] ?? null;
		$other['style'] = $this->css( $css );
		return $this->attributes( $other );
	}

	/**
	 * Classes and styles for design attributes.
	 *
	 * @param Block  $block Block.
	 * @param string $where `outer` for the block element, `inner` for the element a block styles itself.
	 * @return array{0: string[], 1: array<string, string>}
	 */
	private function design( Block $block, string $where ): array {
		$attrs   = $block->attrs;
		$name    = $block->name;
		$classes = array();
		$style   = array();
		$wanted  = function ( string $group, string $feature ) use ( $name, $where ) {
			return $this->features->skips( $name, $group, $feature ) === ( 'inner' === $where );
		};

		if ( $wanted( 'color', 'text' ) ) {
			$classes = $this->color_classes( $attrs );
			if ( isset( $attrs['style']['color'] ) ) {
				$style['color'] = $attrs['style']['color'];
			}
		}
		if ( 'outer' === $where && $wanted( 'color', 'link' ) && isset( $attrs['style']['elements']['link']['color'] ) ) {
			$classes[] = 'has-link-color';
		}
		if ( $wanted( 'border', 'color' ) && isset( $attrs['style']['border'] ) ) {
			$style['border'] = $attrs['style']['border'];
		}
		if ( $wanted( 'border', 'color' ) && ( ! empty( $attrs['borderColor'] ) || ! empty( $attrs['style']['border']['color'] ) ) ) {
			$classes[] = 'has-border-color';
			if ( ! empty( $attrs['borderColor'] ) ) {
				$classes[] = 'has-' . $attrs['borderColor'] . '-border-color';
			}
		}
		foreach ( $attrs['style']['typography'] ?? array() as $feature => $value ) {
			if ( 'textAlign' === $feature ) {
				if ( $wanted( 'typography', 'textAlign' ) ) {
					array_unshift( $classes, 'has-text-align-' . $value );
				}
			} elseif ( $wanted( 'typography', $feature ) ) {
				$style['typography'][ $feature ] = $value;
			}
		}
		if ( ! empty( $attrs['fontFamily'] ) && $wanted( 'typography', 'fontFamily' ) ) {
			$classes[] = 'has-' . $attrs['fontFamily'] . '-font-family';
		}
		if ( ! empty( $attrs['fontSize'] ) && $wanted( 'typography', 'fontSize' ) ) {
			$classes[] = 'has-' . $attrs['fontSize'] . '-font-size';
		}
		foreach ( array( 'padding', 'margin' ) as $feature ) {
			if ( isset( $attrs['style']['spacing'][ $feature ] ) && $wanted( 'spacing', $feature ) ) {
				$style['spacing'][ $feature ] = $attrs['style']['spacing'][ $feature ];
			}
		}
		foreach ( $attrs['style']['dimensions'] ?? array() as $feature => $value ) {
			if ( 'aspectRatio' !== $feature && $wanted( 'dimensions', $feature ) ) {
				$style['dimensions'][ $feature ] = $value;
			}
		}
		if ( isset( $attrs['style']['shadow'] ) && $wanted( 'shadow', '' ) ) {
			$style['shadow'] = $attrs['style']['shadow'];
		}
		// WordPress leaves out the parts that are empty.
		$engine = array_merge( array( 'declarations' => array() ), wp_style_engine_get_styles( $style ) );
		return array( $classes, self::in_order( $engine['declarations'] ) );
	}

	/**
	 * Puts CSS properties in the order the editor uses, so that saving a page without a change really changes nothing.
	 *
	 * @param array<string, string> $css Declarations.
	 * @return array<string, string>
	 */
	private static function in_order( array $css ): array {
		$groups = array( '/^border/', '/^(color|background|background-color)$/', '/(?<!line-)height$|width$|^aspect|^object/', '/^margin/', '/^padding/', '/^(font|line|letter|text|writing)/', '/shadow$/', '/./' );
		$sorted = array_fill( 0, count( $groups ), array() );
		foreach ( $css as $name => $value ) {
			foreach ( $groups as $index => $pattern ) {
				if ( preg_match( $pattern, $name ) ) {
					$sorted[ $index ][ $name ] = $value;
					break;
				}
			}
		}
		// Within the text group the editor goes by the alphabet.
		ksort( $sorted[5] );
		return array_merge( ...$sorted );
	}

	/**
	 * Classes for text and background colours.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return string[]
	 */
	private function color_classes( array $attrs ): array {
		$classes = array();
		$color   = $attrs['style']['color'] ?? array();
		if ( ! empty( $attrs['textColor'] ) ) {
			$classes[] = 'has-' . $attrs['textColor'] . '-color';
		}
		if ( ! empty( $attrs['gradient'] ) ) {
			$classes[] = 'has-' . $attrs['gradient'] . '-gradient-background';
		}
		if ( ! empty( $attrs['textColor'] ) || ! empty( $color['text'] ) ) {
			$classes[] = 'has-text-color';
		}
		if ( ! empty( $attrs['backgroundColor'] ) && empty( $attrs['gradient'] ) && empty( $color['gradient'] ) ) {
			$classes[] = 'has-' . $attrs['backgroundColor'] . '-background-color';
		}
		if ( ! empty( $attrs['backgroundColor'] ) || ! empty( $attrs['gradient'] ) || ! empty( $color['background'] ) || ! empty( $color['gradient'] ) ) {
			$classes[] = 'has-background';
		}
		return $classes;
	}

	/**
	 * Button.
	 *
	 * @param Block $block Block.
	 */
	private function button( Block $block ): string {
		$attrs                 = $block->attrs;
		list( $classes, $css ) = $this->design( $block, 'inner' );
		$outer                 = array();
		// WordPress adds the width itself when it prints the page.
		unset( $css['width'] );
		array_unshift( $classes, 'wp-block-button__link' );
		if ( ! empty( $attrs['fontSize'] ) || ! empty( $attrs['style']['typography']['fontSize'] ) ) {
			$classes[] = 'has-custom-font-size';
			if ( ! $this->features->skips( 'core/button', 'typography', 'fontSize' ) ) {
				$outer[] = 'has-custom-font-size';
			}
		}
		if ( ! empty( $attrs['width'] ) ) {
			$outer[] = 'has-custom-width';
			$outer[] = 'wp-block-button__width-' . (int) $attrs['width'];
		}
		$classes[] = 'wp-element-button';
		$link      = array(
			'class'  => implode( ' ', $classes ),
			'href'   => $block->content['url'] ?? null,
			'style'  => $this->css( $css ),
			'target' => $block->content['linkTarget'] ?? null,
			'rel'    => $block->content['rel'] ?? null,
		);
		return '<div' . $this->props( $block, $outer ) . '><a' . $this->attributes( $link ) . '>' . $block->content['text'] . '</a></div>';
	}

	/**
	 * Image with an optional link and caption.
	 *
	 * @param Block $block Block.
	 */
	private function image( Block $block ): string {
		$attrs                = $block->attrs;
		$content              = $block->content;
		list( $border, $css ) = $this->design( $block, 'inner' );
		$classes              = array();
		if ( ! empty( $attrs['sizeSlug'] ) ) {
			$classes[] = 'size-' . $attrs['sizeSlug'];
		}
		if ( ! empty( $attrs['width'] ) || ! empty( $attrs['height'] ) ) {
			$classes[] = 'is-resized';
		}
		if ( ! empty( $attrs['style']['border'] ) || ! empty( $attrs['borderColor'] ) ) {
			$classes[] = 'has-custom-border';
		}
		if ( ! empty( $attrs['aspectRatio'] ) ) {
			$css['aspect-ratio'] = $attrs['aspectRatio'];
		}
		if ( ! empty( $attrs['scale'] ) ) {
			$css['object-fit'] = $attrs['scale'];
		}
		if ( ! empty( $attrs['width'] ) || ! empty( $attrs['height'] ) ) {
			if ( ! empty( $attrs['width'] ) ) {
				$css['width'] = $attrs['width'];
			}
			$css['height'] = $attrs['height'] ?? 'auto';
		}
		if ( ! empty( $attrs['id'] ) ) {
			$border[] = 'wp-image-' . (int) $attrs['id'];
		}
		$image = '<img' . $this->attributes(
			array(
				'src'   => $content['url'] ?? '',
				'alt'   => (string) ( $content['alt'] ?? '' ),
				'class' => implode( ' ', $border ),
				'style' => $this->css( $css ),
			),
			array( 'alt' )
		) . '/>';
		if ( ! empty( $content['href'] ) ) {
			$image = '<a' . $this->attributes(
				array(
					'href'   => $content['href'],
					'target' => $content['linkTarget'] ?? null,
					'rel'    => $content['rel'] ?? null,
				)
			) . '>' . $image . '</a>';
		}
		$caption = (string) ( $content['caption'] ?? '' );
		return '<figure' . $this->props( $block, $classes ) . '>' . $image . ( '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' ) . '</figure>';
	}

	/**
	 * Cover: an image with an overlay and content on top.
	 *
	 * @param Block $block Block.
	 * @return array{0: string, 1: string}
	 */
	private function cover( Block $block ): array {
		$attrs   = $block->attrs;
		$classes = array();
		if ( isset( $attrs['isDark'] ) && ! $attrs['isDark'] ) {
			$classes[] = 'is-light';
		}
		$parallax = ! empty( $attrs['hasParallax'] );
		$repeated = ! empty( $attrs['isRepeated'] );
		if ( $parallax ) {
			$classes[] = 'has-parallax';
		}
		if ( $repeated ) {
			$classes[] = 'is-repeated';
		}
		$css = empty( $attrs['minHeight'] ) ? array() : array( 'min-height' => $attrs['minHeight'] . ( $attrs['minHeightUnit'] ?? 'px' ) );
		$tag = $attrs['tagName'] ?? 'div';

		$position = null;
		if ( isset( $attrs['focalPoint'] ) ) {
			$position = round( $attrs['focalPoint']['x'] * 100 ) . '% ' . round( $attrs['focalPoint']['y'] * 100 ) . '%';
		}
		$media_classes = array_filter(
			array(
				'wp-block-cover__image-background',
				empty( $attrs['id'] ) ? '' : 'wp-image-' . (int) $attrs['id'],
				empty( $attrs['sizeSlug'] ) ? '' : 'size-' . $attrs['sizeSlug'],
				$parallax ? 'has-parallax' : '',
				$repeated ? 'is-repeated' : '',
			)
		);
		if ( $parallax || $repeated ) {
			$media = '<div' . $this->attributes(
				array(
					'class' => implode( ' ', $media_classes ),
					'style' => $this->css(
						array(
							'background-position' => $position ?? '50% 50%',
							'background-image'    => 'url(' . $attrs['url'] . ')',
						)
					),
				)
			) . '></div>';
		} else {
			$media = '<img' . $this->attributes(
				array(
					'class'                => implode( ' ', $media_classes ),
					'alt'                  => $attrs['alt'] ?? '',
					'src'                  => $attrs['url'],
					'style'                => $position ? 'object-position:' . $position : null,
					'data-object-fit'      => 'cover',
					'data-object-position' => $position,
				),
				array( 'alt' )
			) . '/>';
		}
		$dim     = (int) ( $attrs['dimRatio'] ?? 100 );
		$overlay = array( 'wp-block-cover__background' );
		if ( ! empty( $attrs['overlayColor'] ) ) {
			$overlay[] = 'has-' . $attrs['overlayColor'] . '-background-color';
		}
		if ( 50 !== $dim ) {
			$overlay[] = 'has-background-dim-' . ( 10 * (int) round( $dim / 10 ) );
		}
		$overlay[] = 'has-background-dim';
		$look      = array();
		if ( empty( $attrs['overlayColor'] ) && ! empty( $attrs['customOverlayColor'] ) ) {
			$look['background-color'] = $attrs['customOverlayColor'];
		}
		if ( ! empty( $attrs['customGradient'] ) ) {
			$look['background'] = $attrs['customGradient'];
			if ( 0 !== $dim ) {
				$overlay[] = 'wp-block-cover__gradient-background';
			}
			$overlay[] = 'has-background-gradient';
		}
		$span = '<span' . $this->attributes(
			array(
				'aria-hidden' => 'true',
				'class'       => implode( ' ', $overlay ),
				'style'       => $this->css( $look ),
			)
		) . '></span>';
		return array(
			"<$tag" . $this->props( $block, $classes, $css ) . '>' . $media . $span . '<div class="wp-block-cover__inner-container">',
			"</div></$tag>",
		);
	}

	/**
	 * Image beside text.
	 *
	 * @param Block $block Block.
	 * @return array{0: string, 1: string}
	 */
	private function media_text( Block $block ): array {
		$attrs   = $block->attrs;
		$content = $block->content;
		$right   = 'right' === ( $attrs['mediaPosition'] ?? 'left' );
		$classes = array();
		if ( $right ) {
			$classes[] = 'has-media-on-the-right';
		}
		if ( $attrs['isStackedOnMobile'] ?? true ) {
			$classes[] = 'is-stacked-on-mobile';
		}
		if ( ! empty( $attrs['verticalAlignment'] ) ) {
			$classes[] = 'is-vertically-aligned-' . $attrs['verticalAlignment'];
		}
		$width = (int) ( $attrs['mediaWidth'] ?? 50 );
		$css   = 50 === $width ? array() : array( 'grid-template-columns' => $right ? "auto $width%" : "$width% auto" );
		$size  = $attrs['mediaSizeSlug'] ?? 'full';
		$image = '<img' . $this->attributes(
			array(
				'src'   => $content['mediaUrl'],
				'alt'   => (string) ( $content['mediaAlt'] ?? '' ),
				'class' => empty( $attrs['mediaId'] ) ? null : 'wp-image-' . (int) $attrs['mediaId'] . ' size-' . $size,
			),
			array( 'alt' )
		) . '/>';
		if ( ! empty( $content['href'] ) ) {
			$image = '<a' . $this->attributes(
				array(
					'href'   => $content['href'],
					'target' => $content['linkTarget'] ?? null,
					'rel'    => $content['rel'] ?? null,
				)
			) . '>' . $image . '</a>';
		}
		$media = '<figure class="wp-block-media-text__media">' . $image . '</figure>';
		$open  = '<div' . $this->props( $block, $classes, $css ) . '>';
		if ( $right ) {
			return array( $open . '<div class="wp-block-media-text__content">', '</div>' . $media . '</div>' );
		}
		return array( $open . $media . '<div class="wp-block-media-text__content">', '</div></div>' );
	}

	/**
	 * Horizontal line. Its colour is written as text and background colour at once.
	 *
	 * @param Block $block Block.
	 */
	private function separator( Block $block ): string {
		$attrs   = $block->attrs;
		$custom  = $attrs['style']['color']['background'] ?? null;
		$classes = array();
		$css     = array();
		if ( ! empty( $attrs['backgroundColor'] ) || $custom ) {
			$classes[] = 'has-text-color';
		}
		if ( ! empty( $attrs['backgroundColor'] ) ) {
			$classes[] = 'has-' . $attrs['backgroundColor'] . '-color';
		}
		$classes[] = 'css' === ( $attrs['opacity'] ?? 'alpha-channel' ) ? 'has-css-opacity' : 'has-alpha-channel-opacity';
		if ( ! empty( $attrs['backgroundColor'] ) ) {
			$classes[] = 'has-' . $attrs['backgroundColor'] . '-background-color';
		}
		if ( ! empty( $attrs['backgroundColor'] ) || $custom ) {
			$classes[] = 'has-background';
		}
		if ( $custom ) {
			$css['background-color'] = $custom;
			$css['color']            = $custom;
		}
		return '<hr' . $this->props( $block, $classes, $css ) . '/>';
	}

	/**
	 * Title of an accordion item.
	 *
	 * @param Block $block Block.
	 */
	private function accordion_heading( Block $block ): string {
		$attrs    = $block->attrs;
		$position = $attrs['iconPosition'] ?? 'right';
		$has_icon = $attrs['showIcon'] ?? true;
		$classes  = $has_icon ? array( 'has-icon', 'has-icon-' . $position ) : array();
		$icon     = $has_icon ? '<span class="wp-block-accordion-heading__toggle-icon" aria-hidden="true">+</span>' : '';
		$tag      = 'h' . (int) ( $attrs['level'] ?? 3 );

		list( , $css ) = $this->design( $block, 'inner' );
		$words         = $this->css( array_intersect_key( $css, array_flip( array( 'letter-spacing', 'text-decoration' ) ) ) );
		$title         = '<span class="wp-block-accordion-heading__toggle-title"' . ( $words ? ' style="' . esc_attr( $words ) . '"' : '' ) . '>' . $block->content['title'] . '</span>';
		$css           = $this->css( array_filter( $css, static fn( $name ) => 0 === strpos( $name, 'padding' ), ARRAY_FILTER_USE_KEY ) );
		$button        = '<button type="button" class="wp-block-accordion-heading__toggle"' . ( $css ? ' style="' . esc_attr( $css ) . '"' : '' ) . '>';
		return "<$tag" . $this->props( $block, $classes ) . '>' . $button . ( 'left' === $position ? $icon . $title : $title . $icon ) . "</button></$tag>";
	}

	/**
	 * Row of tab buttons.
	 *
	 * @param Block $block Block.
	 */
	private function tab_list( Block $block ): string {
		list( $classes, $css ) = $this->design( $block, 'inner' );
		$buttons               = '';
		foreach ( $block->content['tabs'] as $label ) {
			$buttons .= '<button' . $this->attributes(
				array(
					'class' => implode( ' ', $classes ),
					'style' => $this->css( $css ),
					'type'  => 'button',
					'role'  => 'tab',
				)
			) . '>' . $label . '</button>';
		}
		return '<div' . $this->props( $block, array(), array(), array( 'role' => 'tablist' ) ) . '>' . $buttons . '</div>';
	}

	/**
	 * Style attribute.
	 *
	 * @param array<string, mixed> $declarations CSS declarations.
	 */
	private function css( array $declarations ): string {
		$css = array();
		foreach ( $declarations as $name => $value ) {
			if ( null !== $value && '' !== $value ) {
				$css[] = $name . ':' . $value;
			}
		}
		return implode( ';', $css );
	}

	/**
	 * HTML attributes. Empty ones are left out.
	 *
	 * @param array<string, mixed> $attributes Names and values.
	 * @param string[]             $keep_empty Names to write even when they are empty.
	 */
	private function attributes( array $attributes, array $keep_empty = array() ): string {
		$html = '';
		foreach ( $attributes as $name => $value ) {
			if ( true === $value ) {
				$html .= ' ' . $name;
			} elseif ( null !== $value && false !== $value && ( '' !== $value || in_array( $name, $keep_empty, true ) ) ) {
				$is_url = in_array( $name, array( 'href', 'src', 'poster' ), true );
				$html  .= ' ' . $name . '="' . ( $is_url ? esc_url( $value ) : esc_attr( $value ) ) . '"';
			}
		}
		return $html;
	}
}
