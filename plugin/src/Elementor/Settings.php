<?php
/**
 * Settings of one element, with a record of what was read.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Every key that a converter reads is remembered. Whatever the author has set and nobody has read
 * is reported as not carried over, so a forgotten setting can never disappear silently.
 */
final class Settings {

	const DEVICES = array(
		'desktop' => '',
		'tablet'  => '_tablet',
		'mobile'  => '_mobile',
	);

	/**
	 * Keys that Elementor writes for its own editor. They never change the page.
	 */
	const EDITOR_ONLY = '/^(_id|_title|__globals__|__dynamic__|_element_cache|flex__is_row|flex__is_column|grid__is_row|grid__is_column|grid_outline|structure|presetTitle|presetIcon|_column_size|separator_type|pattern_spacing_flag|pattern_round_flag|content_classes|editor_settings|isLinked|classes|_attributes_note|carousel_name|_inline_size_note)$/';

	/**
	 * Setting groups that do nothing until their switch is on: pattern of the key, name of the switch, values that mean "off".
	 */
	const SWITCHES = array(
		array( '/^(.*?)(font_family|font_size|font_weight|text_transform|font_style|text_decoration|line_height|letter_spacing|word_spacing)$/', 'typography', array( '' ) ),
		array( '/^(.*?)box_shadow(_position)?$/', 'box_shadow_type', array( '' ) ),
		array( '/^(.*?)text_shadow$/', 'text_shadow_type', array( '' ) ),
		array( '/^(.*?)(blur|brightness|contrast|saturate|hue)$/', 'css_filter', array( '' ) ),
		array( '/^(.*?)border_(width|color)$/', 'border_border', array( '', 'none' ) ),
		array( '/^(.*?background)_(?!background$|hover_|overlay_).+$/', '_background', array( '' ) ),
		array( '/^(.*?background_overlay)_(?!background$).+$/', '_background', array( '' ) ),
		array( '/^(.*?_?animation)_(duration|delay)$/', '', array( '', 'none' ) ),
	);

	/**
	 * Raw values.
	 *
	 * @var array<string, mixed>
	 */
	private $values;

	/**
	 * Values Elementor uses when a key is missing.
	 *
	 * @var array<string, mixed>
	 */
	private $defaults;

	/**
	 * Keys that have been read.
	 *
	 * @var array<string, true>
	 */
	private $used = array();

	/**
	 * Builds the bag.
	 *
	 * @param mixed                $values   Raw settings; Elementor writes an empty list when there are none.
	 * @param array<string, mixed> $defaults Values for missing keys.
	 */
	public function __construct( $values, array $defaults = array() ) {
		$this->values   = is_array( $values ) ? $values : array();
		$this->defaults = $defaults;
	}

	/**
	 * Raw value of a key, or its default.
	 *
	 * @param string $key      Setting name.
	 * @param mixed  $fallback Used when there is no value and no known default.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		$this->used[ $key ] = true;
		if ( array_key_exists( $key, $this->values ) && null !== $this->values[ $key ] ) {
			return $this->values[ $key ];
		}
		return array_key_exists( $key, $this->defaults ) ? $this->defaults[ $key ] : $fallback;
	}

	/**
	 * Value as a plain string. Anything that is not a scalar becomes an empty string.
	 *
	 * @param string $key      Setting name.
	 * @param string $fallback Default.
	 */
	public function text( $key, $fallback = '' ): string {
		$value = $this->get( $key, $fallback );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Value as an array. Anything else becomes an empty array.
	 *
	 * @param string $key Setting name.
	 * @return array<int|string, mixed>
	 */
	public function items( $key ): array {
		$value = $this->get( $key );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * True when a switcher is on.
	 *
	 * @param string $key Setting name.
	 */
	public function on( $key ): bool {
		return in_array( $this->get( $key ), array( 'yes', 'true', 'on', '1', 1, true ), true );
	}

	/**
	 * Values of a responsive control by device. Devices without a value are left out.
	 *
	 * @param string $key Setting name without a device suffix.
	 * @return array<string, mixed>
	 */
	public function devices( $key ): array {
		$found = array();
		foreach ( self::DEVICES as $device => $suffix ) {
			$value = $this->get( $key . $suffix );
			if ( ! self::is_blank( $value ) ) {
				$found[ $device ] = $value;
			}
		}
		return $found;
	}

	/**
	 * Reference to a site-wide value, for example `colors/primary`.
	 *
	 * @param string $key Setting name.
	 */
	public function site_value( $key ): ?string {
		$links = $this->values['__globals__'] ?? array();
		if ( ! is_array( $links ) || empty( $links[ $key ] ) || ! is_string( $links[ $key ] ) ) {
			return null;
		}
		$this->used[ $key ] = true;
		return $this->site_values()[ $key ] ?? null;
	}

	/**
	 * All references to site-wide values. Does not count them as read.
	 *
	 * @return array<string, string> Setting name => reference, for example `colors/primary`.
	 */
	public function site_values(): array {
		$links = $this->values['__globals__'] ?? array();
		$found = array();
		foreach ( is_array( $links ) ? $links : array() as $key => $link ) {
			if ( is_string( $link ) && preg_match( '~^globals/(colors|typography)\?id=([\w-]+)$~', $link, $match ) ) {
				$found[ (string) $key ] = $match[1] . '/' . $match[2];
			}
		}
		return $found;
	}

	/**
	 * Settings filled by Elementor from another place, such as the post title or a custom field.
	 *
	 * @return array<string, string> Setting name => dynamic tag name.
	 */
	public function dynamic(): array {
		$tags  = $this->values['__dynamic__'] ?? array();
		$found = array();
		foreach ( is_array( $tags ) ? $tags : array() as $key => $tag ) {
			$found[ (string) $key ] = is_string( $tag ) && preg_match( '/name="([^"]+)"/', $tag, $match ) ? $match[1] : 'unknown';
		}
		return $found;
	}

	/**
	 * Fills the V4 values that Elementor takes from another place.
	 *
	 * @param callable $resolve Receives the tag, its settings and the name of the setting; returns the value.
	 */
	public function fill( callable $resolve ): void {
		foreach ( $this->values as $key => $value ) {
			$this->values[ $key ] = self::filled( $value, (string) $key, $resolve );
		}
	}

	/**
	 * One value with everything in it filled.
	 *
	 * @param mixed    $value   Value.
	 * @param string   $key     Name of the setting.
	 * @param callable $resolve See fill().
	 * @return mixed
	 */
	private static function filled( $value, string $key, callable $resolve ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $value[ Atomic::DYNAMIC ] ) ) {
			return $resolve( (string) $value[ Atomic::DYNAMIC ], is_array( $value['settings'] ?? null ) ? $value['settings'] : array(), $key );
		}
		foreach ( $value as $index => $inner ) {
			$value[ $index ] = self::filled( $inner, $key, $resolve );
		}
		return $value;
	}

	/**
	 * Replaces a value, for example after a dynamic value was resolved.
	 *
	 * @param string $key   Setting name.
	 * @param mixed  $value New value.
	 */
	public function set( $key, $value ): void {
		$this->values[ $key ] = $value;
	}

	/**
	 * Whether the author has set the key.
	 *
	 * @param string $key Setting name.
	 */
	public function has( $key ): bool {
		return array_key_exists( $key, $this->values ) && ! self::is_blank( $this->values[ $key ] );
	}

	/**
	 * Marks keys as handled without reading them.
	 *
	 * @param string ...$keys Setting names; a trailing `*` matches everything that starts that way.
	 */
	public function handled( string ...$keys ): void {
		foreach ( $keys as $key ) {
			if ( '*' !== substr( $key, -1 ) ) {
				$this->used[ $key ] = true;
				continue;
			}
			foreach ( array_keys( $this->values ) as $name ) {
				if ( 0 === strpos( (string) $name, substr( $key, 0, -1 ) ) ) {
					$this->used[ $name ] = true;
				}
			}
		}
	}

	/**
	 * Settings that change the page and that nobody has read.
	 *
	 * @return string[]
	 */
	public function unread(): array {
		$unread = array();
		foreach ( $this->values as $key => $value ) {
			$key = (string) $key;
			if ( isset( $this->used[ $key ] ) || self::is_blank( $value ) || preg_match( self::EDITOR_ONLY, $key ) ) {
				continue;
			}
			if ( array_key_exists( $key, $this->defaults ) && $this->defaults[ $key ] === $value ) {
				continue;
			}
			if ( $this->is_switched_off( $key ) ) {
				continue;
			}
			$unread[] = $key;
		}
		$links = $this->values['__globals__'] ?? array();
		foreach ( is_array( $links ) ? $links : array() as $key => $link ) {
			if ( '' !== $link && ! isset( $this->used[ $key ] ) && ! in_array( $key, $unread, true ) && ! $this->is_switched_off( (string) $key ) ) {
				$unread[] = (string) $key;
			}
		}
		return $unread;
	}

	/**
	 * Whether the key belongs to a group whose switch is off, so Elementor ignores it as well.
	 *
	 * @param string $key Setting name.
	 */
	private function is_switched_off( string $key ): bool {
		$base = preg_replace( '/_(widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile)$/', '', $key );
		foreach ( self::SWITCHES as list( $pattern, $switch, $off ) ) {
			if ( ! preg_match( $pattern, $base, $match ) ) {
				continue;
			}
			$name  = $match[1] . $switch;
			$value = $this->values[ $name ] ?? ( $this->defaults[ $name ] ?? '' );
			if ( $name !== $key && in_array( $value, $off, true ) && empty( $this->values['__globals__'][ $name ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a value means "not set". Elementor stores empty sliders and dimensions as filled arrays.
	 *
	 * @param mixed $value Any setting value.
	 */
	public static function is_blank( $value ): bool {
		if ( null === $value || '' === $value || array() === $value || false === $value ) {
			return true;
		}
		if ( ! is_array( $value ) ) {
			return false;
		}
		if ( array_key_exists( 'size', $value ) && array_key_exists( 'unit', $value ) ) {
			return '' === $value['size'] || null === $value['size'];
		}
		if ( array_key_exists( 'url', $value ) ) {
			return empty( $value['url'] ) && empty( $value['id'] );
		}
		if ( array_key_exists( 'value', $value ) && array_key_exists( 'library', $value ) ) {
			return empty( $value['value'] );
		}
		if ( array_key_exists( 'unit', $value ) ) {
			unset( $value['unit'], $value['isLinked'] );
			return '' === implode( '', array_filter( $value, 'is_scalar' ) );
		}
		return false;
	}
}
