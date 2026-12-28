<?php
/**
 * Makes blocks.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Converters describe what they want; the factory knows which attributes that means.
 */
final class Factory {

	const TAGS = array( 'header', 'main', 'section', 'article', 'aside', 'footer' );

	/**
	 * Tags that may stay inside a line of text.
	 */
	const INLINE = '<a><abbr><b><bdo><br><cite><code><del><em><i><img><ins><kbd><mark><q><s><small><span><strong><sub><sup><u>';

	/**
	 * Context.
	 *
	 * @var Context
	 */
	private $context;

	/**
	 * Builds the factory.
	 *
	 * @param Context $context Context.
	 */
	public function __construct( Context $context ) {
		$this->context = $context;
	}

	/**
	 * Any block.
	 *
	 * @param string               $name     Block name.
	 * @param array<string, mixed> $attrs    Attributes of the comment.
	 * @param array<string, mixed> $content  Attributes of the HTML.
	 * @param Block[]              $children Inner blocks.
	 */
	public function block( string $name, array $attrs = array(), array $content = array(), array $children = array() ): Block {
		return new Block( $name, $attrs, $content, $children );
	}

	/**
	 * Paragraph.
	 *
	 * @param string     $html Text with inline HTML.
	 * @param Style|null $text Look.
	 */
	public function paragraph( string $html, ?Style $text = null ): Block {
		$block = $this->block( 'core/paragraph', array(), array( 'content' => self::line( $html ) ) );
		return $text ? $this->context->style( $block, $text ) : $block;
	}

	/**
	 * Heading, or a paragraph when the tag is not h1 to h6.
	 *
	 * @param string                                                  $html Text with inline HTML.
	 * @param string                                                  $tag  HTML tag.
	 * @param Style|null                                              $text Look.
	 * @param array{href?: string, linkTarget?: string, rel?: string} $link Link around the whole text.
	 */
	public function heading( string $html, string $tag, ?Style $text = null, array $link = array() ): Block {
		$html = self::linked( self::line( $html ), $link );
		if ( ! preg_match( '/^h([1-6])$/i', $tag, $match ) ) {
			return $this->paragraph( $html, $text );
		}
		$level = (int) $match[1];
		$block = $this->block( 'core/heading', 2 === $level ? array() : array( 'level' => $level ), array( 'content' => $html ) );
		return $text ? $this->context->style( $block, $text ) : $block;
	}

	/**
	 * Image.
	 *
	 * @param mixed                $media   `{ id, url, alt }`.
	 * @param array<string, mixed> $options `size`, `link`, `caption`, `lightbox`, `width`, `height`, `fit`, `align`.
	 * @param Style|null           $style   Border, corners and shadow.
	 */
	public function image( $media, array $options = array(), ?Style $style = null ): ?Block {
		$url = Controls::image_url( $media );
		$id  = is_array( $media ) && is_numeric( $media['id'] ?? null ) ? (int) $media['id'] : 0;
		$id  = $id && 'attachment' === get_post_type( $id ) ? $id : 0;
		if ( '' === $url && ! $id ) {
			return null;
		}
		$attrs = array();
		$size  = (string) ( $options['size'] ?? 'full' );
		if ( $id ) {
			$sizes = array_merge( get_intermediate_image_sizes(), array( 'full' ) );
			$size  = in_array( $size, $sizes, true ) ? $size : 'full';
			$found = wp_get_attachment_image_url( $id, $size );
			$url   = $found ? $found : $url;
			$attrs = array(
				'id'       => $id,
				'sizeSlug' => $size,
			);
		}
		if ( ! empty( $options['width'] ) ) {
			$attrs['width'] = $options['width'];
		}
		if ( ! empty( $options['height'] ) ) {
			$attrs['height'] = $options['height'];
		} elseif ( ! empty( $options['width'] ) ) {
			// Newer versions of the block assume it, older ones do not. The editor writes it as well.
			$attrs['height'] = 'auto';
		}
		if ( ! empty( $options['fit'] ) ) {
			$attrs['scale'] = $options['fit'];
		}
		if ( ! empty( $options['align'] ) ) {
			$attrs['align'] = $options['align'];
		}
		$link = $options['link'] ?? array();
		if ( ! empty( $options['lightbox'] ) ) {
			$attrs['lightbox'] = array( 'enabled' => true );
			$link              = array();
			$this->context->note( 'lightbox' );
		}
		$attrs['linkDestination'] = $link ? 'custom' : 'none';

		$alt   = is_array( $media ) && is_string( $media['alt'] ?? null ) ? $media['alt'] : '';
		$alt   = '' === $alt && $id ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : $alt;
		$block = $this->block(
			'core/image',
			$attrs,
			array(
				'url'     => $url,
				'alt'     => $alt,
				'caption' => self::line( (string) ( $options['caption'] ?? '' ) ),
			) + $link
		);
		return $style ? $this->context->style( $block, $style ) : $block;
	}

	/**
	 * One button. It has to be placed into `buttons()`.
	 *
	 * @param string                                                  $text  Label with inline HTML.
	 * @param array{href?: string, linkTarget?: string, rel?: string} $link  Link.
	 * @param Style|null                                              $style Look.
	 * @param bool                                                    $wide  Whether it fills the row.
	 */
	public function button( string $text, array $link = array(), ?Style $style = null, bool $wide = false ): Block {
		$block = $this->block(
			'core/button',
			array(),
			array(
				'text'       => strip_tags( self::line( $text ), '<b><strong><em><i><s><sub><sup><span><br><code><mark>' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Keeps the inline tags a button may hold.
				'url'        => $link['href'] ?? null,
				'linkTarget' => $link['linkTarget'] ?? null,
				'rel'        => $link['rel'] ?? null,
			)
		);
		if ( $wide ) {
			if ( $this->context->features->supports( 'core/button', array( 'dimensions', 'width' ) ) ) {
				$block->set( array( 'style', 'dimensions', 'width' ), '100%' );
			} else {
				$block->attrs['width'] = 100;
			}
		}
		return $style ? $this->context->style( $block, $style ) : $block;
	}

	/**
	 * Row of buttons.
	 *
	 * @param Block[]    $buttons Buttons.
	 * @param Style|null $layout  Look with `text-align` for the position of the row.
	 */
	public function buttons( array $buttons, ?Style $layout = null ): Block {
		$block = $this->block( 'core/buttons', array(), array(), $buttons );
		$this->justify( $block, $layout ?? new Style() );
		return $block;
	}

	/**
	 * Writes the horizontal position of a flex block from `text-align`.
	 *
	 * @param Block $block  Block with a flex layout.
	 * @param Style $layout Look.
	 */
	public function justify( Block $block, Style $layout ): void {
		$words = array(
			'start'      => 'left',
			'flex-start' => 'left',
			'end'        => 'right',
			'flex-end'   => 'right',
		);
		foreach ( Style::DEVICES as $device ) {
			$value = 'mobile' === $device ? $layout->effective( 'text-align', $device ) : $layout->get( 'text-align', $device );
			$value = $words[ (string) $value ] ?? $value;
			if ( ! in_array( $value, array( 'left', 'center', 'right', 'space-between' ), true ) ) {
				continue;
			}
			if ( 'desktop' === $device ) {
				$block->attrs['layout'] = array(
					'type'           => 'flex',
					'justifyContent' => $value,
				);
			} elseif ( ( $block->attrs['layout']['justifyContent'] ?? 'left' ) !== $value ) {
				$this->responsive( $block, $device, array( 'justifyContent' => $value ) );
			}
		}
	}

	/**
	 * Layout values for one device.
	 *
	 * @param Block                $block  Block.
	 * @param string               $device `tablet` or `mobile`.
	 * @param array<string, mixed> $layout Layout values.
	 */
	public function responsive( Block $block, string $device, array $layout ): void {
		$path = array( 'style', '@' . $device, 'layout' );
		$old  = $block->get( $path );
		$block->set( $path, array_merge( is_array( $old ) ? $old : array(), $layout ) );
	}

	/**
	 * Group.
	 *
	 * @param Block[]              $children Inner blocks.
	 * @param Style|null           $style    Look.
	 * @param array<string, mixed> $layout   Layout attribute; empty for plain stacking.
	 * @param string               $tag      HTML tag.
	 */
	public function group( array $children, ?Style $style = null, array $layout = array(), string $tag = '' ): Block {
		$attrs = array();
		if ( in_array( $tag, self::TAGS, true ) ) {
			$attrs['tagName'] = $tag;
		}
		$attrs['layout'] = $layout ? $layout : array( 'type' => 'default' );
		$block           = $this->block( 'core/group', $attrs, array(), $children );
		return $style ? $this->context->style( $block, $style ) : $block;
	}

	/**
	 * Blocks one below the other with different spaces between them.
	 *
	 * @param Block[]             $blocks Blocks.
	 * @param array<int, ?string> $spaces Space before each block; the first one is not used.
	 * @param Style|null          $style  Look of the group.
	 */
	public function pile( array $blocks, array $spaces, ?Style $style = null ): Block {
		$spaces = array_map( static fn( $space ) => $space ?? '0px', $spaces );
		$usual  = $spaces[1] ?? '0px';
		foreach ( $blocks as $index => $block ) {
			if ( $index > 0 && ( $spaces[ $index ] ?? '0px' ) !== $usual ) {
				$this->context->style( $block, Style::of( array( 'margin-top' => $spaces[ $index ] ?? '0px' ) ) );
			}
		}
		return $this->group( $blocks, ( $style ?? new Style() )->merge( Style::of( array( 'row-gap' => $usual ) ) ) );
	}

	/**
	 * Something small next to something big: an icon or a picture with its text.
	 *
	 * @param Block   $small   First block.
	 * @param Block   $big     Second block; it takes the rest of the width.
	 * @param string  $gap     Space between them.
	 * @param string  $upright `top`, `center` or `bottom`.
	 * @param ?string $width   Width of the first block, null for its own size.
	 * @param bool    $turned  Whether the small one stands on the right.
	 * @param bool    $stacks  Whether they go one below the other on phones.
	 */
	public function beside( Block $small, Block $big, string $gap, string $upright = 'top', ?string $width = null, bool $turned = false, bool $stacks = false ): Block {
		if ( null !== $width ) {
			$small->set(
				array( 'style', 'layout' ),
				array(
					'selfStretch' => 'fixed',
					'flexSize'    => $width,
				)
			);
		}
		$big->set( array( 'style', 'layout' ), array( 'selfStretch' => 'fill' ) );
		$block = $this->group(
			$turned ? array( $big, $small ) : array( $small, $big ),
			Style::of(
				array(
					'row-gap'    => $gap,
					'column-gap' => $gap,
				)
			),
			array(
				'type'              => 'flex',
				'flexWrap'          => 'nowrap',
				'verticalAlignment' => $upright,
			)
		);
		if ( $stacks ) {
			$this->responsive(
				$block,
				'mobile',
				array(
					'orientation'    => 'vertical',
					'justifyContent' => 'stretch',
				)
			);
			$this->responsive( $small, 'mobile', array( 'selfStretch' => 'fit' ) );
		}
		return $block;
	}

	/**
	 * Marked place of something that could not be converted. The element counts as not converted.
	 *
	 * @param string  $what   What was here.
	 * @param Block[] $blocks Whatever could be saved.
	 */
	public function missing( string $what, array $blocks = array() ): Block {
		$this->context->fail();
		if ( ! $blocks ) {
			$blocks = array( $this->raw( '<!-- ' . esc_html( str_replace( array( '--', '>' ), ' ', 'Elementor: ' . $what . ' was here.' ) ) . ' -->' ) );
		}
		/* translators: %s: name of an Elementor widget. */
		return $this->group( $blocks )->add_class( Fallback::MARK )->label( sprintf( __( 'Not converted: %s', 'crossover' ), $what ) );
	}

	/**
	 * Limits the width of a block with a group around it.
	 *
	 * @param Block  $block Block.
	 * @param string $width CSS length.
	 * @param string $align `left`, `center` or `right`.
	 */
	public function narrow( Block $block, string $width, string $align = 'center' ): Block {
		return $this->group(
			array( $block ),
			null,
			array(
				'type'           => 'constrained',
				'contentSize'    => $width,
				'justifyContent' => $align,
			)
		);
	}

	/**
	 * List.
	 *
	 * @param string[]   $items   Items with inline HTML.
	 * @param bool       $ordered Whether the items are numbered.
	 * @param Style|null $text    Look.
	 */
	public function items( array $items, bool $ordered = false, ?Style $text = null ): Block {
		$children = array();
		foreach ( $items as $item ) {
			$children[] = $this->block( 'core/list-item', array(), array( 'content' => self::line( $item ) ) );
		}
		$block = $this->block( 'core/list', $ordered ? array( 'ordered' => true ) : array(), array(), $children );
		return $text ? $this->context->style( $block, $text ) : $block;
	}

	/**
	 * Empty space.
	 *
	 * @param string $height CSS length.
	 */
	public function spacer( string $height ): Block {
		return $this->block( 'core/spacer', array( 'height' => $height ) );
	}

	/**
	 * HTML that no block can hold. It is always mentioned in the report.
	 *
	 * @param string $html HTML.
	 * @param string $what What it is, for the report; empty when the author has written HTML on purpose.
	 */
	public function raw( string $html, string $what = '' ): Block {
		if ( '' !== $what ) {
			$this->context->note( 'kept-html', $what );
		}
		return $this->block( 'core/html', array(), array( 'content' => trim( $html ) ) );
	}

	/**
	 * Link of an Elementor URL control.
	 *
	 * @param mixed $value `{ url, is_external, nofollow }` of V3 or `{ destination, isTargetBlank }` of V4.
	 * @return array{href?: string, linkTarget?: string, rel?: string}
	 */
	public static function link( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$url = $value['url'] ?? ( $value['destination'] ?? '' );
		if ( is_numeric( $url ) ) {
			$url = get_permalink( (int) $url );
		}
		if ( is_array( $url ) ) {
			$url = isset( $url['id'] ) && is_numeric( $url['id'] ) ? get_permalink( (int) $url['id'] ) : ( $url['url'] ?? '' );
		}
		$url = is_string( $url ) ? esc_url_raw( trim( $url ) ) : '';
		if ( '' === $url ) {
			return array();
		}
		$link = array( 'href' => $url );
		$rel  = array();
		if ( ! empty( $value['is_external'] ) || ! empty( $value['isTargetBlank'] ) ) {
			$link['linkTarget'] = '_blank';
			$rel                = array( 'noreferrer', 'noopener' );
		}
		if ( ! empty( $value['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		if ( $rel ) {
			$link['rel'] = implode( ' ', $rel );
		}
		return $link;
	}

	/**
	 * Puts a link around a text.
	 *
	 * @param string                                                  $html Inline HTML.
	 * @param array{href?: string, linkTarget?: string, rel?: string} $link Link.
	 */
	public static function linked( string $html, array $link ): string {
		if ( empty( $link['href'] ) || '' === trim( $html ) ) {
			return $html;
		}
		// A link cannot hold another link; the inner one is more precise.
		if ( false !== stripos( $html, '<a ' ) ) {
			return $html;
		}
		$attributes  = ' href="' . esc_url( $link['href'] ) . '"';
		$attributes .= isset( $link['linkTarget'] ) ? ' target="' . esc_attr( $link['linkTarget'] ) . '"' : '';
		$attributes .= isset( $link['rel'] ) ? ' rel="' . esc_attr( $link['rel'] ) . '"' : '';
		return "<a$attributes>$html</a>";
	}

	/**
	 * One line of text: block tags are removed, balanced inline tags stay.
	 *
	 * @param string $html HTML.
	 */
	public static function line( string $html ): string {
		// Signs inside the quotes of an attribute are not the end of the tag.
		$html = preg_replace_callback(
			'~</?[a-z](?:[^<>"\']|"[^"]*"|\'[^\']*\')*+>~i',
			static fn( $tag ) => '<' . str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), substr( $tag[0], 1, -1 ) ) . '>',
			$html
		) ?? $html;
		$html = preg_replace( '~</(p|div|h[1-6]|li)>\s*(?=<)~i', '<br>', $html );
		$html = strip_tags( $html, self::INLINE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wp_strip_all_tags() cannot keep inline tags.
		$html = preg_replace( '~(\s*<br\s*/?>\s*)+$~i', '', trim( $html ) );
		// Line breaks in the source are spaces on the page.
		$html = force_balance_tags( self::tidy( preg_replace( '/\s*\R\s*/u', ' ', $html ) ?? $html ) );
		// WordPress closes tags like <br> with a slash here, the editor writes them without.
		return preg_replace( '~(<(?:br|img|wbr)\b[^<>]*?)\s*/>~i', '$1>', $html ) ?? $html;
	}

	/**
	 * Writes text and tags the way the editor does, and takes out scripts inside attributes.
	 *
	 * @param string $html Inline HTML.
	 */
	private static function tidy( string $html ): string {
		$parts = preg_split( '~(</?[a-z][^<>]*>)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $index => $part ) {
			if ( 0 === $index % 2 ) {
				$parts[ $index ] = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			}
		}
		$tags = new \WP_HTML_Tag_Processor( implode( '', $parts ) );
		while ( $tags->next_tag() ) {
			foreach ( $tags->get_attribute_names_with_prefix( 'on' ) ?? array() as $name ) {
				$tags->remove_attribute( $name );
			}
			foreach ( array( 'href', 'src' ) as $name ) {
				$url = $tags->get_attribute( $name );
				if ( is_string( $url ) && '' !== $url && '' === esc_url_raw( $url ) ) {
					$tags->remove_attribute( $name );
				}
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Plain text length of a block, to guess whether it wraps.
	 *
	 * @param Block $block Block.
	 */
	public static function length( Block $block ): int {
		$length = 0;
		$block->walk(
			static function ( Block $inner ) use ( &$length ) {
				$length += mb_strlen( wp_strip_all_tags( (string) ( $inner->content['content'] ?? ( $inner->content['text'] ?? '' ) ) ) );
			}
		);
		return $length;
	}

	/**
	 * Colour with less opacity.
	 *
	 * @param string $color   Plain CSS colour.
	 * @param float  $opacity 0 to 1.
	 */
	public static function fade( string $color, float $opacity ): string {
		if ( $opacity >= 1 ) {
			return $color;
		}
		if ( preg_match( '/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})?$/', $color, $hex ) ) {
			$alpha = isset( $hex[4] ) ? hexdec( $hex[4] ) / 255 : 1;
			return sprintf( 'rgba(%d,%d,%d,%s)', hexdec( $hex[1] ), hexdec( $hex[2] ), hexdec( $hex[3] ), Css::number( round( $alpha * $opacity, 3 ) ) );
		}
		if ( preg_match( '/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+))?\s*\)$/', $color, $rgb ) ) {
			return sprintf( 'rgba(%s,%s,%s,%s)', $rgb[1], $rgb[2], $rgb[3], Css::number( round( (float) ( $rgb[4] ?? 1 ) * $opacity, 3 ) ) );
		}
		return $color;
	}
}
