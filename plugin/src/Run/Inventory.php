<?php
/**
 * Compares what visitors can read and use before and after.
 *
 * @package Crossover
 */

namespace Crossover\Run;

use Crossover\Elementor\Page;
use Crossover\Elementor\Printer;

defined( 'ABSPATH' ) || exit;

/**
 * The converters report what they know they have lost. This class finds what they do not know: it reads the page
 * as Elementor prints it and as the blocks print it, and lists every word, link, heading, picture and form field
 * that is only in the first one.
 */
final class Inventory {

	/**
	 * Tags that do not separate words.
	 */
	const INLINE = array( 'A', 'ABBR', 'B', 'BDI', 'BDO', 'CITE', 'CODE', 'DATA', 'DEL', 'DFN', 'EM', 'FONT', 'I', 'INS', 'KBD', 'MARK', 'Q', 'S', 'SAMP', 'SMALL', 'SPAN', 'STRONG', 'SUB', 'SUP', 'TIME', 'U', 'VAR', 'WBR' );

	/**
	 * Longest list kept in a report.
	 */
	const LIMIT = 50;

	/**
	 * Texts between two block-level tags.
	 *
	 * @var string[]
	 */
	public $texts = array();

	/**
	 * Addresses of links.
	 *
	 * @var string[]
	 */
	public $links = array();

	/**
	 * Level and text of headings.
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	public $headings = array();

	/**
	 * File name and alternative text of pictures.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public $images = array();

	/**
	 * Fields of forms.
	 *
	 * @var string[]
	 */
	public $fields = array();

	/**
	 * Ids that links can jump to.
	 *
	 * @var array<string, true>
	 */
	public $anchors = array();

	/**
	 * Pictures that open large on a click, by file name.
	 *
	 * @var array<string, true>
	 */
	public $zoomed = array();

	/**
	 * Whether the next picture belongs to a lightbox of WordPress.
	 *
	 * @var bool
	 */
	private $zooms = false;

	/**
	 * Reads HTML.
	 *
	 * @param string $html HTML of a page without its header and footer.
	 */
	public function __construct( string $html ) {
		$tags    = new \WP_HTML_Tag_Processor( $html );
		$text    = '';
		$heading = null;
		$counter = null;
		while ( $tags->next_token() ) {
			$name = $tags->get_token_name();
			if ( '#text' === $name ) {
				$piece = null === $counter ? $tags->get_modifiable_text() : $counter;
				$text .= $piece;
				if ( null !== $heading ) {
					$heading[1] .= $piece;
				}
				$counter = null === $counter ? null : '';
				continue;
			}
			if ( '#tag' !== $tags->get_token_type() ) {
				continue;
			}
			$classes = (string) $tags->get_attribute( 'class' );
			// Elementor prints every tab title twice: once for desktops, once for phones. The button that closes an
			// alert has a spoken name; it is a control and no content, and the report has its own line about it.
			$skip = false !== strpos( $classes, 'elementor-tab-mobile-title' ) ? 'DIV' : ( false !== strpos( $classes, 'elementor-alert-dismiss' ) ? 'BUTTON' : '' );
			if ( '' !== $skip ) {
				while ( $tags->next_token() && ! ( $skip === $tags->get_token_name() && $tags->is_tag_closer() ) ) {
					continue;
				}
				continue;
			}
			if ( 'SPAN' === $name && ! $tags->is_tag_closer() && false !== strpos( $classes, 'elementor-counter-number' ) && null !== $tags->get_attribute( 'data-to-value' ) ) {
				// The page starts with 0 and a script counts up to this value.
				$counter = (string) $tags->get_attribute( 'data-to-value' );
				continue;
			}
			$counter = null;
			if ( ! in_array( $name, self::INLINE, true ) || ( 0 === strpos( $classes, 'elementor-' ) && 0 !== strpos( $classes, 'elementor-counter' ) ) ) {
				$this->add_text( $text );
				$text = '';
				if ( null !== $heading ) {
					$heading[1] .= ' ';
				}
			}
			if ( preg_match( '/^H([1-6])$/', $name, $match ) ) {
				if ( null !== $heading && '' !== self::plain( $heading[1] ) ) {
					$this->headings[] = array( $heading[0], self::plain( $heading[1] ) );
				}
				$heading = $tags->is_tag_closer() ? null : array( (int) $match[1], '' );
			}
			if ( ! $tags->is_tag_closer() ) {
				$this->read_tag( $name, $tags );
			}
		}
		$this->add_text( $text );
	}

	/**
	 * Compares two pages.
	 *
	 * @param self $before Page of Elementor.
	 * @param self $after  Page of blocks.
	 * @return array<string, mixed> Counts before and after, and everything that is only in the first one.
	 */
	public static function compare( self $before, self $after ): array {
		list( $lost, $words, $kept ) = self::lost_words( $before->texts, $after->texts );

		$headings = array();
		$rest     = array_map( 'wp_json_encode', $after->headings );
		foreach ( $before->headings as $heading ) {
			$found = array_search( wp_json_encode( $heading ), $rest, true );
			if ( false !== $found ) {
				unset( $rest[ $found ] );
				continue;
			}
			$headings[] = 'h' . $heading[0] . ': ' . $heading[1];
		}

		$images = array();
		$alts   = array();
		$rest   = $after->images;
		foreach ( $before->images as $image ) {
			$found = null;
			foreach ( $rest as $index => $candidate ) {
				if ( $candidate[0] === $image[0] ) {
					$found = $index;
					if ( $candidate[1] === $image[1] ) {
						break;
					}
				}
			}
			if ( null === $found ) {
				$images[] = $image[0];
				continue;
			}
			if ( '' !== $image[1] && $rest[ $found ][1] !== $image[1] ) {
				$alts[] = $image[0] . ': ' . $image[1];
			}
			unset( $rest[ $found ] );
		}

		$jumps = array();
		foreach ( array_unique( $after->links ) as $link ) {
			if ( '#' === $link[0] && isset( $before->anchors[ substr( $link, 1 ) ] ) && ! isset( $after->anchors[ substr( $link, 1 ) ] ) ) {
				$jumps[] = $link;
			}
		}

		// A link to the picture itself is kept when WordPress opens the picture in its lightbox.
		$links = array_filter( self::minus( $before->links, $after->links ), static fn( $link ) => ! isset( $after->zoomed[ self::file( $link ) ] ) );

		$missing = array(
			'text'     => $lost,
			'links'    => array_values( $links ),
			'headings' => $headings,
			'images'   => $images,
			'alts'     => $alts,
			'fields'   => self::minus( $before->fields, $after->fields ),
			'anchors'  => $jumps,
		);
		return array(
			'words'   => array( $words, $kept ),
			'counts'  => array(
				'links'    => array( count( $before->links ), count( $after->links ) ),
				'headings' => array( count( $before->headings ), count( $after->headings ) ),
				'images'   => array( count( $before->images ), count( $after->images ) ),
				'fields'   => array( count( $before->fields ), count( $after->fields ) ),
			),
			'missing' => array_map( static fn( $items ) => array_slice( $items, 0, self::LIMIT ), $missing ),
			'more'    => array_filter( array_map( static fn( $items ) => max( 0, count( $items ) - self::LIMIT ), $missing ) ),
		);
	}

	/**
	 * Compares an Elementor page with blocks, or null when Elementor cannot print the page.
	 *
	 * @param int    $post_id Elementor page.
	 * @param string $content Blocks.
	 * @return array<string, mixed>|null
	 */
	public static function of( int $post_id, string $content ): ?array {
		$before = self::print_elementor( $post_id );
		if ( null === $before ) {
			return null;
		}
		$level = ob_get_level();
		ob_start();
		try {
			$after = do_shortcode( shortcode_unautop( wptexturize( do_blocks( $content ) ) ) );
		} catch ( \Throwable $error ) {
			return null;
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
		return self::compare( new self( $before ), new self( $after ) );
	}

	/**
	 * Page as Elementor prints it.
	 *
	 * @param int $post_id Page.
	 */
	private static function print_elementor( int $post_id ): ?string {
		if ( ! did_action( 'elementor/init' ) || ! class_exists( '\Elementor\Plugin' ) || is_wp_error( Page::load( $post_id ) ) ) {
			return null;
		}
		$level = ob_get_level();
		ob_start();
		try {
			$html = Printer::run( static fn() => \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id ) );
			return is_string( $html ) && '' !== $html ? $html : null;
		} catch ( \Throwable $error ) {
			return null;
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	/**
	 * Reads one opening tag.
	 *
	 * @param string                 $name Tag.
	 * @param \WP_HTML_Tag_Processor $tags Processor standing on the tag.
	 */
	private function read_tag( string $name, \WP_HTML_Tag_Processor $tags ): void {
		$id = $tags->get_attribute( 'id' );
		if ( is_string( $id ) && '' !== $id ) {
			$this->anchors[ $id ] = true;
		}
		$type  = strtolower( (string) $tags->get_attribute( 'type' ) );
		$label = $tags->get_attribute( 'aria-label' );
		if ( 'img' === $tags->get_attribute( 'role' ) && is_string( $label ) ) {
			$this->add_text( $label );
		}
		if ( false !== strpos( (string) $tags->get_attribute( 'class' ), 'wp-lightbox-container' ) ) {
			$this->zooms = true;
		}
		switch ( $name ) {
			case 'A':
				$href = $tags->get_attribute( 'href' );
				if ( is_string( $href ) && ! in_array( $href, array( '', '#' ), true ) ) {
					$this->links[] = self::address( $href );
				}
				break;

			case 'IMG':
				$source = $tags->get_attribute( 'src' );
				if ( is_string( $source ) && '' !== $source ) {
					$alt            = $tags->get_attribute( 'alt' );
					$this->images[] = array( self::file( $source ), self::plain( is_string( $alt ) ? $alt : '' ) );
					if ( $this->zooms ) {
						$this->zoomed[ self::file( $source ) ] = true;
						$this->zooms                           = false;
					}
				}
				break;

			case 'INPUT':
				if ( in_array( $type, array( 'hidden', 'submit', 'button', 'reset', 'image' ), true ) ) {
					break;
				}
				// Falls through.
			case 'SELECT':
			case 'TEXTAREA':
				$this->fields[] = trim( ( 'INPUT' === $name ? ( $type ? $type : 'text' ) : strtolower( $name ) ) . ' ' . (string) $tags->get_attribute( 'name' ) );
				break;
		}
	}

	/**
	 * Remembers a text.
	 *
	 * @param string $text Text.
	 */
	private function add_text( string $text ): void {
		$text = self::plain( $text );
		if ( '' !== $text ) {
			$this->texts[] = $text;
		}
	}

	/**
	 * Words that are only in the first list, joined back to phrases.
	 *
	 * @param string[] $before Texts.
	 * @param string[] $after  Texts.
	 * @return array{0: string[], 1: int, 2: int} Phrases, number of words before, number of words found again.
	 */
	private static function lost_words( array $before, array $after ): array {
		$total = 0;
		$pool  = array();
		foreach ( $after as $text ) {
			foreach ( self::words( $text ) as $word ) {
				$key          = self::key( $word );
				$pool[ $key ] = ( $pool[ $key ] ?? 0 ) + 1;
			}
		}
		// Whole texts first, so that a common word is reported at the place where it is really missing.
		$left  = array();
		$exact = array_count_values( $after );
		foreach ( $before as $text ) {
			$total += count( self::words( $text ) );
			if ( empty( $exact[ $text ] ) ) {
				$left[] = $text;
				continue;
			}
			--$exact[ $text ];
			foreach ( self::words( $text ) as $word ) {
				--$pool[ self::key( $word ) ];
			}
		}
		$phrases = array();
		$lost    = 0;
		foreach ( $left as $text ) {
			$phrase = array();
			foreach ( self::words( $text ) as $word ) {
				$key = self::key( $word );
				if ( ( $pool[ $key ] ?? 0 ) > 0 ) {
					--$pool[ $key ];
					if ( $phrase ) {
						$phrases[] = implode( ' ', $phrase );
						$phrase    = array();
					}
					continue;
				}
				$phrase[] = $word;
				++$lost;
			}
			if ( $phrase ) {
				$phrases[] = implode( ' ', $phrase );
			}
		}
		return array( $phrases, $total, $total - $lost );
	}

	/**
	 * Splits a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( string $text ): array {
		// Everything that is not a space, a mark or a bracket counts, so that prices and emoji are compared too.
		return preg_match_all( '/[\p{L}\p{N}\p{So}\p{Sc}%]+(?:[\'’.,:@\/-][\p{L}\p{N}]+)*/u', $text, $found ) ? $found[0] : array();
	}

	/**
	 * Form of a word that is compared.
	 *
	 * @param string $word Word.
	 */
	private static function key( string $word ): string {
		$word = str_replace( '’', "'", $word );
		$word = preg_match( '/^\d[\d.,\']*$/', $word ) ? preg_replace( '/[,\'](?=\d{3})/', '', $word ) : $word;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word );
	}

	/**
	 * Items that are in the first list more often than in the second.
	 *
	 * @param string[] $before Items.
	 * @param string[] $after  Items.
	 * @return string[]
	 */
	private static function minus( array $before, array $after ): array {
		$pool    = array_count_values( $after );
		$missing = array();
		foreach ( $before as $item ) {
			if ( empty( $pool[ $item ] ) ) {
				$missing[] = $item;
				continue;
			}
			--$pool[ $item ];
		}
		return $missing;
	}

	/**
	 * Text with single spaces.
	 *
	 * @param string $text Text.
	 */
	private static function plain( string $text ): string {
		return trim( (string) preg_replace( '/[\s\x{00a0}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
	}

	/**
	 * Address without the host of this site.
	 *
	 * @param string $url Address.
	 */
	private static function address( string $url ): string {
		$home = untrailingslashit( home_url() );
		$url  = html_entity_decode( $url, ENT_QUOTES );
		return 0 === strpos( $url, $home ) ? '/' . ltrim( substr( $url, strlen( $home ) ), '/' ) : $url;
	}

	/**
	 * File name of a picture without the size WordPress adds.
	 *
	 * @param string $url Address.
	 */
	private static function file( string $url ): string {
		$name = 0 === strpos( $url, 'data:' ) ? substr( $url, 0, 40 ) : wp_basename( (string) strtok( $url, '?' ) );
		return (string) preg_replace( '/-(\d+x\d+|scaled)(?=\.\w+$)/', '', $name );
	}
}
