<?php
/**
 * Decides which values become presets of the site.
 *
 * @package Crossover
 */

namespace Crossover\Style;

use Crossover\Elementor\Css;
use Crossover\Elementor\Kit;

defined( 'ABSPATH' ) || exit;

/**
 * A page is converted twice. The first pass only counts how often each value is used. In the second pass
 * site colours, fonts and repeated values turn into presets, so they are stored once in the global styles.
 */
final class Tokens {

	const PREFIX = 'cx-';

	const COLOR   = 'color';
	const SIZE    = 'font-size';
	const FAMILY  = 'font-family';
	const SPACING = 'spacing';

	/**
	 * How often a value has to appear on a page before it is worth a preset.
	 */
	const REPEATS = array(
		self::COLOR   => 2,
		self::SIZE    => 2,
		self::FAMILY  => 1,
		self::SPACING => 3,
	);

	/**
	 * Site design of Elementor.
	 *
	 * @var Kit
	 */
	private $kit;

	/**
	 * Whether the theme can hold presets.
	 *
	 * @var bool
	 */
	private $enabled;

	/**
	 * Whether every font size needs a preset, because WordPress would change a plain one.
	 *
	 * @var bool
	 */
	private $all_sizes;

	/**
	 * Whether this is the counting pass.
	 *
	 * @var bool
	 */
	private $counting = true;

	/**
	 * Kind => value => number of uses.
	 *
	 * @var array<string, array<string, int>>
	 */
	private $counts = array();

	/**
	 * Presets the site already has: kind => slug => value.
	 *
	 * @var array<string, array<string, string>>
	 */
	private $existing;

	/**
	 * Presets this page needs: kind => slug => name and value.
	 *
	 * @var array<string, array<string, array{name: string, value: string}>>
	 */
	private $created = array();

	/**
	 * Slugs of our presets that this page refers to.
	 *
	 * @var array<string, true>
	 */
	private $referenced = array();

	/**
	 * Font families the page uses.
	 *
	 * @var array<string, true>
	 */
	private $fonts = array();

	/**
	 * Builds the registry.
	 *
	 * @param Kit                                  $kit      Site design of Elementor.
	 * @param bool                                 $enabled  Whether the theme can hold presets.
	 * @param array<string, array<string, string>> $existing  Presets the site already has.
	 * @param bool                                 $all_sizes Whether every font size needs a preset.
	 */
	public function __construct( Kit $kit, bool $enabled, array $existing = array(), bool $all_sizes = false ) {
		$this->kit       = $kit;
		$this->enabled   = $enabled;
		$this->existing  = $existing;
		$this->all_sizes = $all_sizes;
	}

	/**
	 * Ends the counting pass.
	 */
	public function decide(): void {
		$this->counting = false;
	}

	/**
	 * Preset slug for a colour, or null when the value should stay in the block.
	 *
	 * @param string $value Colour or reference.
	 */
	public function color( string $value ): ?string {
		$site = '@' === $value[0] ? $this->kit->color( $value ) : null;
		$css  = $this->css( $value );
		return $this->slug( self::COLOR, $css, $site ? $site['title'] : $css, null !== $site );
	}

	/**
	 * Preset slug for a font size.
	 *
	 * @param string $value CSS length.
	 */
	public function font_size( string $value ): ?string {
		return $this->slug( self::SIZE, $value, $this->readable( $value ), $this->all_sizes );
	}

	/**
	 * Preset slug for a font family.
	 *
	 * @param string $value Font name.
	 */
	public function font_family( string $value ): ?string {
		$css = $this->css( $value );

		$this->fonts[ $css ] = true;
		return $this->slug( self::FAMILY, self::font_stack( $css ), $css );
	}

	/**
	 * Preset slug for a space.
	 *
	 * @param string $value CSS length.
	 */
	public function spacing( string $value ): ?string {
		if ( Css::is_zero( $value ) || '-' === $value[0] || false !== strpos( $value, '%' ) || 'auto' === $value ) {
			return null;
		}
		return $this->slug( self::SPACING, $value, $this->readable( $value ) );
	}

	/**
	 * Plain CSS value: references are resolved, also inside gradients.
	 *
	 * @param string $value CSS value or reference.
	 */
	public function css( string $value ): string {
		return preg_replace_callback(
			'~@(colors|var)/[\w-]+~',
			function ( $found ) {
				$color = $this->kit->color( $found[0] );
				return $color ? $color['value'] : 'currentColor';
			},
			$value
		);
	}

	/**
	 * Presets that have to be added to the site.
	 *
	 * @return array<string, array<string, array{name: string, value: string}>>
	 */
	public function created(): array {
		return $this->created;
	}

	/**
	 * Presets made by this plugin that the page refers to, as `kind/slug`.
	 *
	 * @return string[]
	 */
	public function referenced(): array {
		return array_keys( $this->referenced );
	}

	/**
	 * Font families the page uses.
	 *
	 * @return string[]
	 */
	public function fonts(): array {
		return array_map( 'strval', array_keys( $this->fonts ) );
	}

	/**
	 * Font family with a generic fallback.
	 *
	 * @param string $font Font name.
	 */
	public static function font_stack( string $font ): string {
		$name = false === strpos( $font, ' ' ) ? $font : '"' . $font . '"';
		return $name . ', ' . ( preg_match( '/\b(serif|slab|merriweather|playfair|georgia|lora|garamond)\b/i', $font ) && ! preg_match( '/sans/i', $font ) ? 'serif' : 'sans-serif' );
	}

	/**
	 * Finds or creates a preset.
	 *
	 * @param string $kind   Kind of value.
	 * @param string $value  CSS value.
	 * @param string $name   Name for people.
	 * @param bool   $always Make a preset even for a single use.
	 */
	private function slug( string $kind, string $value, string $name, bool $always = false ): ?string {
		if ( ! $this->enabled || in_array( strtolower( $value ), array( 'inherit', 'currentcolor' ), true ) ) {
			return null;
		}
		if ( $this->counting ) {
			$this->counts[ $kind ][ $value ] = ( $this->counts[ $kind ][ $value ] ?? 0 ) + 1;
			return null;
		}
		foreach ( $this->existing[ $kind ] ?? array() as $slug => $known ) {
			if ( self::same( $kind, $known, $value ) ) {
				return $this->refer( $kind, (string) $slug );
			}
		}
		foreach ( $this->created[ $kind ] ?? array() as $slug => $preset ) {
			if ( $preset['value'] === $value ) {
				return $this->refer( $kind, (string) $slug );
			}
		}
		if ( ! $always && ( $this->counts[ $kind ][ $value ] ?? 0 ) < self::REPEATS[ $kind ] ) {
			return null;
		}
		$slug = $this->free_slug( $kind, $name, $value );

		$this->created[ $kind ][ $slug ] = array(
			'name'  => $name,
			'value' => $value,
		);
		return $this->refer( $kind, $slug );
	}

	/**
	 * Remembers that the page needs a preset of ours.
	 *
	 * @param string $kind Kind of value.
	 * @param string $slug Preset slug.
	 */
	private function refer( string $kind, string $slug ): string {
		if ( 0 === strpos( $slug, self::PREFIX ) ) {
			$this->referenced[ $kind . '/' . $slug ] = true;
		}
		return $slug;
	}

	/**
	 * Slug that nobody uses yet. It has to survive the kebab-case that WordPress applies to class names.
	 *
	 * @param string $kind  Kind of value.
	 * @param string $name  Name for people.
	 * @param string $value CSS value.
	 */
	private function free_slug( string $kind, string $name, string $value ): string {
		$base = sanitize_title( $name );
		if ( self::COLOR === $kind && ( '' === $base || preg_match( '/^(#|rgb|hsl)/', $name ) ) ) {
			// The number comes from the colour itself. A running number could later be given to another colour, and
			// an old revision of a page would then change its look.
			$color = strtolower( $value );
			$base  = 'color-' . ( preg_match( '/^#[0-9a-f]{3,8}$/', $color ) ? hexdec( substr( $color, 1 ) ) : crc32( $color ) );
		} elseif ( self::SIZE === $kind || self::SPACING === $kind ) {
			$base = ( self::SIZE === $kind ? 'size-' : 'space-' ) . sanitize_title( str_replace( array( 'px', '.' ), array( '', '-' ), $name ) );
		}
		$base   = _wp_to_kebab_case( self::PREFIX . ( '' === $base ? $kind : $base ) );
		$slug   = $base;
		$number = 2;
		while ( isset( $this->existing[ $kind ][ $slug ] ) || isset( $this->created[ $kind ][ $slug ] ) ) {
			$slug = $base . '-' . $number;
			++$number;
		}
		return $slug;
	}

	/**
	 * Whether two values of one kind mean the same.
	 *
	 * @param string $kind   Kind of value.
	 * @param string $first  CSS value.
	 * @param string $second CSS value.
	 */
	private static function same( string $kind, string $first, string $second ): bool {
		if ( self::FAMILY === $kind ) {
			$first_name = static function ( string $stack ) {
				return strtolower( trim( explode( ',', $stack )[0], " \"'" ) );
			};
			return $first_name( $first ) === $first_name( $second );
		}
		return strtolower( $first ) === strtolower( $second ) || ( self::COLOR === $kind && Css::color( $first ) === Css::color( $second ) );
	}

	/**
	 * Short name of a length: `48px`, or `32 to 48px` for one that grows with the screen.
	 *
	 * @param string $value CSS value.
	 */
	private function readable( string $value ): string {
		return preg_match( '/^clamp\((-?[\d.]+)\w*,.*,\s*(-?[\d.]+\w*)\)$/', $value, $match ) ? $match[1] . ' to ' . $match[2] : $value;
	}
}
