<?php
/**
 * Turns HTML into blocks.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;
use Crossover\Elementor\Css;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Used for the text editor widget and for the output of widgets nobody knows. Whatever has no block
 * stays as HTML in its place, so nothing disappears.
 */
final class HtmlToBlocks {

	const BLOCKS  = array( 'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dl', 'div', 'fieldset', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul' );
	const BOXES   = array( 'address', 'article', 'aside', 'center', 'div', 'footer', 'header', 'main', 'nav', 'section' );
	const SPECIAL = array( 'audio', 'button', 'canvas', 'iframe', 'input', 'object', 'script', 'select', 'style', 'svg', 'textarea', 'video' );

	/**
	 * Context.
	 *
	 * @var Context
	 */
	private $context;

	/**
	 * Look of the text.
	 *
	 * @var Style
	 */
	private $text;

	/**
	 * Builds the converter.
	 *
	 * @param Context $context Context.
	 * @param Style   $text    Look of the text.
	 */
	public function __construct( Context $context, Style $text ) {
		$this->context = $context;
		$this->text    = $text;
	}

	/**
	 * Blocks for a piece of HTML.
	 *
	 * @param string $html HTML.
	 * @return Block[]
	 */
	public function convert( string $html ): array {
		if ( '' === trim( $html ) ) {
			return array();
		}
		$body = self::parse( $html );
		return $body ? $this->children( $body ) : array( $this->context->blocks()->raw( $html, __( 'HTML that could not be read', 'crossover' ) ) );
	}

	/**
	 * Parses HTML. Broken markup is repaired the way browsers do it, as far as libxml can.
	 *
	 * @param string $html HTML.
	 */
	public static function parse( string $html ): ?\DOMElement {
		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $document->loadHTML( '<?xml encoding="utf-8" ?><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$document->encoding = 'utf-8';
		$body               = $loaded ? $document->getElementsByTagName( 'body' )->item( 0 ) : null;
		return $body instanceof \DOMElement ? $body : null;
	}

	/**
	 * Blocks for the children of an element. Loose text between block elements becomes paragraphs.
	 *
	 * @param \DOMElement $parent Element.
	 * @return Block[]
	 */
	private function children( \DOMElement $parent ): array { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.parentFound -- It is the parent.
		$blocks = array();
		$line   = '';
		$flush  = function () use ( &$blocks, &$line ) {
			foreach ( preg_split( '~(?:<br\s*/?>\s*){2,}~i', $line ) as $part ) {
				if ( '' !== self::visible( $part ) ) {
					$blocks[] = $this->text( $part, $this->text );
				}
			}
			$line = '';
		};
		foreach ( iterator_to_array( $parent->childNodes ) as $node ) {
			if ( $node instanceof \DOMElement ) {
				$name = strtolower( $node->tagName );
				if ( in_array( $name, self::BLOCKS, true ) || in_array( $name, self::SPECIAL, true ) || $this->is_picture( $node ) || $this->has_blocks( $node ) ) {
					$flush();
					array_push( $blocks, ...$this->element( $node ) );
					continue;
				}
			}
			if ( $node instanceof \DOMElement || $node instanceof \DOMText ) {
				$line .= self::html( $node );
			}
		}
		$flush();
		return $blocks;
	}

	/**
	 * Blocks for one element.
	 *
	 * @param \DOMElement $node Element.
	 * @return Block[]
	 */
	private function element( \DOMElement $node ): array {
		$factory = $this->context->blocks();
		$name    = strtolower( $node->tagName );

		if ( $this->is_picture( $node ) ) {
			$block = $this->picture( $node );
			return $block ? array( $block ) : array();
		}
		if ( 'a' === $name && $node->getAttribute( 'href' ) ) {
			// No block can hold a link around other blocks, so the parts inside get it one by one.
			$this->spread( $node, $node );
			$this->context->note( 'close', 'one link around several elements' );
		}
		if ( in_array( $name, self::BOXES, true ) || ( ! in_array( $name, self::BLOCKS, true ) && ! in_array( $name, self::SPECIAL, true ) ) ) {
			return $this->inside( $node );
		}
		switch ( $name ) {
			case 'p':
				if ( $this->has_blocks( $node ) || $this->has_special( $node ) ) {
					return $this->inside( $node );
				}
				$html = self::inner( $node );
				if ( '' === trim( $html ) ) {
					return array();
				}
				return array( $this->text( $html, $this->text->merge( $this->look( $node ) ) ) );

			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				if ( '' === self::visible( self::inner( $node ) ) ) {
					return array();
				}
				$block = $factory->heading( self::inner( $node ), $name, $this->text->only( 'color', 'text-align', 'link-color', ...( self::headings_have_font() ? array() : array( 'font-family' ) ) )->merge( $this->look( $node ) ) );
				if ( $node->getAttribute( 'id' ) ) {
					$block->content['anchor'] = $node->getAttribute( 'id' );
				}
				return array( $block );

			case 'ul':
			case 'ol':
				$moved = $this->take_out( $node );
				$look  = $this->text->without( 'text-align', 'column-' )->merge( $this->look( $node ) );
				return array_merge( array( $this->context->style( $this->items( $node ), $look ) ), $moved );

			case 'blockquote':
				return array( $this->quote( $node ) );

			case 'pre':
				$code = $node->getElementsByTagName( 'code' )->item( 0 );
				if ( $code instanceof \DOMElement ) {
					return array( $factory->block( 'core/code', array(), array( 'content' => self::inner( $code ) ) ) );
				}
				return array( $factory->block( 'core/preformatted', array(), array( 'content' => self::inner( $node ) ) ) );

			case 'hr':
				return array( $factory->block( 'core/separator' ) );

			case 'table':
				$table = $this->table( $node );
				if ( $table ) {
					$this->context->note( 'close', 'lines and width of the table' );
					return array( $this->context->style( $table, $this->text->without( 'text-align', 'column-' ) ) );
				}
				break;

			case 'figure':
				if ( 0 === $node->getElementsByTagName( 'img' )->length ) {
					return $this->children( $node );
				}
				break;

			case 'iframe':
				$embed = Embeds::block( $node->getAttribute( 'src' ), $this->context );
				if ( $embed ) {
					return array( $embed );
				}
				break;
		}
		return array( $factory->raw( self::html( $node ), '<' . $name . '>' ) );
	}

	/**
	 * Blocks for what is inside a box. The look of its text goes to each of them, because the box itself goes away.
	 *
	 * @param \DOMElement $node Element.
	 * @return Block[]
	 */
	private function inside( \DOMElement $node ): array {
		$look = $this->look( $node );
		if ( $look->is_empty() ) {
			return $this->children( $node );
		}
		if ( $look->has( 'background-color' ) ) {
			$this->context->note( 'design', 'background-color' );
		}
		return ( new self( $this->context, $this->text->merge( $look->without( 'background-color' ) ) ) )->children( $node );
	}

	/**
	 * Puts a link around every line of text and every picture inside an element.
	 *
	 * @param \DOMElement $node Element.
	 * @param \DOMElement $link Link.
	 */
	private function spread( \DOMElement $node, \DOMElement $link ): void {
		$copy = null;
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			$name = $child instanceof \DOMElement ? strtolower( $child->tagName ) : '';
			if ( $child instanceof \DOMElement && ( 'li' === $name || in_array( $name, self::BLOCKS, true ) || in_array( $name, self::SPECIAL, true ) || $this->has_blocks( $child ) ) ) {
				$copy = null;
				if ( ! in_array( $name, self::SPECIAL, true ) ) {
					$this->spread( $child, $link );
				}
				continue;
			}
			if ( null === $copy ) {
				if ( $child instanceof \DOMText && '' === trim( $child->textContent ) ) {
					continue;
				}
				$copy = $link->cloneNode( false );
				$node->insertBefore( $copy, $child );
			}
			$copy->appendChild( $child );
		}
	}

	/**
	 * Takes players, forms and the like out of a list, because its items can only hold text.
	 *
	 * @param \DOMElement $node `ul` or `ol`.
	 * @return Block[] What has to follow the list.
	 */
	private function take_out( \DOMElement $node ): array {
		$blocks = array();
		$child  = $this->first( $node, self::SPECIAL );
		while ( $child ) {
			array_push( $blocks, ...$this->element( $child ) );
			$child->parentNode->removeChild( $child );
			$this->context->note( 'close', '<' . strtolower( $child->tagName ) . '> below its list' );
			$child = $this->first( $node, self::SPECIAL );
		}
		return $blocks;
	}

	/**
	 * Reports the look of a part that cannot have one of its own.
	 *
	 * @param \DOMElement $node Element.
	 * @param string      $name What it is.
	 */
	private function plain( \DOMElement $node, string $name ): void {
		if ( '' !== trim( $node->getAttribute( 'style' ) ) ) {
			$this->context->note( 'design', 'style of a ' . $name );
		}
	}

	/**
	 * Whether the theme gives headings a font of their own; otherwise they take the one of the text around them.
	 */
	private static function headings_have_font(): bool {
		$elements = wp_get_global_styles( array( 'elements' ) );
		return ! empty( $elements['heading']['typography']['fontFamily'] );
	}

	/**
	 * Paragraph, or a shortcode when there is nothing else.
	 *
	 * @param string $html Inline HTML.
	 * @param Style  $look Look.
	 */
	private function text( string $html, Style $look ): Block {
		$plain = trim( wp_strip_all_tags( $html ) );
		if ( preg_match( '/^\[[\w-]+(\s[^\]]*)?\](.*\[\/[\w-]+\])?$/s', $plain ) && shortcode_exists( preg_replace( '/^\[([\w-]+).*$/s', '$1', $plain ) ) ) {
			return $this->context->blocks()->block( 'core/shortcode', array(), array( 'content' => $plain ) );
		}
		return $this->context->blocks()->paragraph( $html, $look );
	}

	/**
	 * List with nested lists.
	 *
	 * @param \DOMElement $node `ul` or `ol`.
	 */
	private function items( \DOMElement $node ): Block {
		$items = array();
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			if ( 'li' !== strtolower( $child->tagName ) ) {
				if ( in_array( strtolower( $child->tagName ), array( 'ul', 'ol' ), true ) && $items ) {
					end( $items )->children[] = $this->items( $child );
				}
				continue;
			}
			$this->plain( $child, 'list item' );
			$line  = '';
			$lists = array();
			foreach ( iterator_to_array( $child->childNodes ) as $part ) {
				if ( $part instanceof \DOMElement && in_array( strtolower( $part->tagName ), array( 'ul', 'ol' ), true ) ) {
					$lists[] = $this->items( $part );
				} else {
					$line .= self::html( $part );
				}
			}
			$items[] = $this->context->blocks()->block( 'core/list-item', array(), array( 'content' => Factory::line( $line ) ), $lists );
		}
		$attrs = array();
		if ( 'ol' === strtolower( $node->tagName ) ) {
			$attrs['ordered'] = true;
			if ( (int) $node->getAttribute( 'start' ) > 1 ) {
				$attrs['start'] = (int) $node->getAttribute( 'start' );
			}
			if ( $node->hasAttribute( 'reversed' ) ) {
				$attrs['reversed'] = true;
			}
		}
		return $this->context->blocks()->block( 'core/list', $attrs, array(), $items );
	}

	/**
	 * Quote.
	 *
	 * @param \DOMElement $node Element.
	 */
	private function quote( \DOMElement $node ): Block {
		$cite  = '';
		$found = $node->getElementsByTagName( 'cite' )->item( 0 );
		if ( $found instanceof \DOMElement ) {
			$cite = self::inner( $found );
			$found->parentNode->removeChild( $found );
		}
		$inner = ( new self( $this->context, new Style() ) )->children( $node );
		$block = $this->context->blocks()->block( 'core/quote', array(), array( 'citation' => Factory::line( $cite ) ), $inner );
		return $this->context->style( $block, $this->text->without( 'column-' ) );
	}

	/**
	 * Table without merged structure the block cannot hold.
	 *
	 * @param \DOMElement $node Element.
	 */
	private function table( \DOMElement $node ): ?Block {
		if ( $node->getElementsByTagName( 'table' )->length || $this->has_special( $node ) ) {
			return null;
		}
		$parts   = array(
			'thead' => '',
			'tbody' => '',
			'tfoot' => '',
		);
		$caption = '';
		foreach ( iterator_to_array( $node->getElementsByTagName( 'tr' ) ) as $row ) {
			$cells = '';
			foreach ( iterator_to_array( $row->childNodes ) as $cell ) {
				if ( ! $cell instanceof \DOMElement ) {
					continue;
				}
				$this->plain( $cell, 'table cell' );
				$tag   = 'th' === strtolower( $cell->tagName ) ? 'th' : 'td';
				$spans = '';
				foreach ( array( 'colspan', 'rowspan' ) as $name ) {
					$size   = (int) $cell->getAttribute( $name );
					$spans .= $size > 1 ? ' ' . $name . '="' . $size . '"' : '';
				}
				$cells .= "<$tag$spans>" . Factory::line( self::inner( $cell ) ) . "</$tag>";
			}
			$part            = $row->parentNode instanceof \DOMElement ? strtolower( $row->parentNode->tagName ) : 'tbody';
			$part            = isset( $parts[ $part ] ) ? $part : 'tbody';
			$parts[ $part ] .= '<tr>' . $cells . '</tr>';
		}
		$found = $node->getElementsByTagName( 'caption' )->item( 0 );
		if ( $found instanceof \DOMElement ) {
			$caption = '<figcaption class="wp-element-caption">' . Factory::line( self::inner( $found ) ) . '</figcaption>';
		}
		$html = '';
		foreach ( $parts as $part => $rows ) {
			$html .= '' === $rows ? '' : "<$part>$rows</$part>";
		}
		if ( '' === $html ) {
			return null;
		}
		return $this->context->blocks()->block( 'core/table', array( 'hasFixedLayout' => false ), array( 'content' => "<table>$html</table>$caption" ) );
	}

	/**
	 * Whether an element is one image, maybe with a link or a caption.
	 *
	 * @param \DOMElement $node Element.
	 */
	private function is_picture( \DOMElement $node ): bool {
		$name = strtolower( $node->tagName );
		if ( 'img' === $name ) {
			return 'body' === strtolower( $node->parentNode->nodeName ) || in_array( strtolower( $node->parentNode->nodeName ), self::BOXES, true );
		}
		if ( ! in_array( $name, array( 'a', 'p', 'figure', 'picture', 'span' ), true ) || 1 !== $node->getElementsByTagName( 'img' )->length ) {
			return false;
		}
		$text = $node->textContent;
		foreach ( $node->getElementsByTagName( 'figcaption' ) as $caption ) {
			$text = str_replace( $caption->textContent, '', $text );
		}
		return '' === self::visible( esc_html( $text ) ) && ! $this->has_special( $node );
	}

	/**
	 * Image block.
	 *
	 * @param \DOMElement $node Element with one image.
	 */
	private function picture( \DOMElement $node ): ?Block {
		$image = 'img' === strtolower( $node->tagName ) ? $node : $node->getElementsByTagName( 'img' )->item( 0 );
		if ( ! $image instanceof \DOMElement ) {
			return null;
		}
		$link = array();
		for ( $step = $image->parentNode; $step instanceof \DOMElement && 'body' !== $step->tagName; $step = $step->parentNode ) {
			if ( 'a' === strtolower( $step->tagName ) ) {
				$link = Factory::link(
					array(
						'url'         => $step->getAttribute( 'href' ),
						'is_external' => '_blank' === $step->getAttribute( 'target' ),
						'nofollow'    => false !== strpos( $step->getAttribute( 'rel' ), 'nofollow' ),
					)
				);
				break;
			}
		}
		$classes = $image->getAttribute( 'class' ) . ' ' . $node->getAttribute( 'class' );
		$caption = $node->getElementsByTagName( 'figcaption' )->item( 0 );
		$look    = $this->look( 'img' === strtolower( $node->tagName ) ? $image : $node );
		$align   = preg_match( '/\balign(left|center|right)\b/', $classes, $match ) ? $match[1] : null;
		$place   = $look->get( 'text-align' ) ?? $this->text->get( 'text-align' );
		if ( null === $align && 'center' === $place ) {
			$align = 'center';
		} elseif ( null === $align && 'right' === $place ) {
			// A picture aligned to the right would let the text flow around it.
			$this->context->note( 'design', 'text-align of a picture' );
		}
		$width = $image->getAttribute( 'width' );
		return $this->context->blocks()->image(
			array(
				'id'  => preg_match( '/wp-image-(\d+)/', $classes, $match ) ? $match[1] : 0,
				'url' => $image->getAttribute( 'src' ),
				'alt' => $image->getAttribute( 'alt' ),
			),
			array(
				'size'    => preg_match( '/\bsize-([\w-]+)/', $classes, $match ) ? $match[1] : 'full',
				'link'    => $link,
				'caption' => $caption instanceof \DOMElement ? self::inner( $caption ) : '',
				'align'   => $align,
				'width'   => is_numeric( $width ) ? (int) $width . 'px' : null,
			)
		);
	}

	/**
	 * Look from a `style` attribute. Only simple properties are read, the rest is reported.
	 *
	 * @param \DOMElement $node Element.
	 */
	private function look( \DOMElement $node ): Style {
		$look = new Style();
		if ( $node->getAttribute( 'align' ) ) {
			$look->set( 'text-align', Css::keyword( strtolower( $node->getAttribute( 'align' ) ), array( 'left', 'center', 'right' ) ) );
		}
		foreach ( explode( ';', $node->getAttribute( 'style' ) ) as $rule ) {
			list( $name, $value ) = array_map( 'trim', array_pad( explode( ':', $rule, 2 ), 2, '' ) );
			if ( '' === $value ) {
				continue;
			}
			switch ( strtolower( $name ) ) {
				case 'text-align':
					$look->set( 'text-align', Css::keyword( $value, array( 'left', 'center', 'right' ) ) );
					break;
				case 'color':
				case 'background-color':
					$look->set( strtolower( $name ), Css::color( $value ) );
					break;
				case 'font-size':
				case 'line-height':
				case 'letter-spacing':
					$look->set( strtolower( $name ), is_numeric( $value ) ? $value : Css::expression( $value ) );
					break;
				case 'font-weight':
				case 'font-style':
				case 'text-transform':
					$look->set( strtolower( $name ), preg_match( '/^[\w-]+$/', $value ) ? $value : null );
					break;
				default:
					$this->context->note( 'design', $name );
			}
		}
		return $look;
	}

	/**
	 * Whether there is a block element inside.
	 *
	 * @param \DOMElement $node Element.
	 */
	private function has_blocks( \DOMElement $node ): bool {
		return $this->contains( $node, self::BLOCKS );
	}

	/**
	 * Whether there is something inside that no text can hold.
	 *
	 * @param \DOMElement $node Element.
	 */
	private function has_special( \DOMElement $node ): bool {
		return $this->contains( $node, self::SPECIAL );
	}

	/**
	 * Whether there is one of the elements inside.
	 *
	 * @param \DOMElement $node  Element.
	 * @param string[]    $names Tag names.
	 */
	private function contains( \DOMElement $node, array $names ): bool {
		return null !== $this->first( $node, $names );
	}

	/**
	 * First element inside with one of the names.
	 *
	 * @param \DOMElement $node  Element.
	 * @param string[]    $names Tag names.
	 */
	private function first( \DOMElement $node, array $names ): ?\DOMElement {
		foreach ( $node->getElementsByTagName( '*' ) as $child ) {
			if ( in_array( strtolower( $child->tagName ), $names, true ) ) {
				return $child;
			}
		}
		return null;
	}

	/**
	 * HTML of a node.
	 *
	 * @param \DOMNode $node Node.
	 */
	private static function html( \DOMNode $node ): string {
		return (string) $node->ownerDocument->saveHTML( $node );
	}

	/**
	 * HTML inside an element.
	 *
	 * @param \DOMElement $node Element.
	 */
	private static function inner( \DOMElement $node ): string {
		$html = '';
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			$html .= self::html( $child );
		}
		return trim( $html );
	}

	/**
	 * What a reader can see in a piece of inline HTML.
	 *
	 * @param string $html HTML.
	 */
	private static function visible( string $html ): string {
		$text = false !== stripos( $html, '<img' ) ? 'image' : '';
		return trim( $text . html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ), " \t\n\r\0\x0B\u{a0}" );
	}
}
