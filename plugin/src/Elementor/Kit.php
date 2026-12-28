<?php
/**
 * Site-wide design settings of Elementor.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the active kit straight from the database, so it also works while Elementor is switched off.
 */
final class Kit {

	/**
	 * Colours every kit starts with. Elementor does not store them until somebody changes the kit.
	 */
	const COLORS = array(
		'primary'   => array( 'Primary', '#6ec1e4' ),
		'secondary' => array( 'Secondary', '#54595f' ),
		'text'      => array( 'Text', '#7a7a7a' ),
		'accent'    => array( 'Accent', '#61ce70' ),
	);

	/**
	 * Fonts every kit starts with.
	 */
	const FONTS = array(
		'primary'   => array( 'Primary', 'Roboto', '600' ),
		'secondary' => array( 'Secondary', 'Roboto Slab', '400' ),
		'text'      => array( 'Text', 'Roboto', '400' ),
		'accent'    => array( 'Accent', 'Roboto', '500' ),
	);

	/**
	 * Colours by reference.
	 *
	 * @var array<string, array{title: string, value: string}>
	 */
	private $colors = array();

	/**
	 * Typography by reference.
	 *
	 * @var array<string, array{title: string, style: Style}>
	 */
	private $fonts = array();

	/**
	 * V4 variables: id => type, title, value.
	 *
	 * @var array<string, array{type: string, title: string, value: string}>
	 */
	private $variables = array();

	/**
	 * V4 global classes: id => definition.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $classes = array();

	/**
	 * Settings of the kit.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Whether widgets take site colours when they have none of their own.
	 *
	 * @var bool
	 */
	private $uses_default_colors;

	/**
	 * Whether widgets take site fonts when they have none of their own.
	 *
	 * @var bool
	 */
	private $uses_default_fonts;

	/**
	 * Loads a kit.
	 *
	 * @param int $kit_id Kit post, 0 for a site without one.
	 */
	public function __construct( int $kit_id ) {
		$stored                    = $kit_id ? get_post_meta( $kit_id, '_elementor_page_settings', true ) : array();
		$this->settings            = new Settings( $stored );
		$this->uses_default_colors = 'yes' !== get_option( 'elementor_disable_color_schemes' );
		$this->uses_default_fonts  = 'yes' !== get_option( 'elementor_disable_typography_schemes' );

		foreach ( self::COLORS as $id => $color ) {
			$this->colors[ $id ] = array(
				'title' => $color[0],
				'value' => $color[1],
			);
		}
		foreach ( self::FONTS as $id => $font ) {
			$this->fonts[ $id ] = array(
				'title' => $font[0],
				'style' => Style::of(
					array(
						'font-family' => $font[1],
						'font-weight' => $font[2],
					)
				),
			);
		}
		foreach ( array_merge( $this->settings->items( 'system_colors' ), $this->settings->items( 'custom_colors' ) ) as $row ) {
			$value = Css::color( $row['color'] ?? '' );
			if ( ! empty( $row['_id'] ) && $value ) {
				$this->colors[ (string) $row['_id'] ] = array(
					'title' => sanitize_text_field( $row['title'] ?? $row['_id'] ),
					'value' => $value,
				);
			}
		}
		foreach ( array_merge( $this->settings->items( 'system_typography' ), $this->settings->items( 'custom_typography' ) ) as $row ) {
			if ( empty( $row['_id'] ) ) {
				continue;
			}
			$style = new Style();
			Controls::typography_values( new Settings( $row ), 'typography', $style );
			$this->fonts[ (string) $row['_id'] ] = array(
				'title' => sanitize_text_field( $row['title'] ?? $row['_id'] ),
				'style' => $style,
			);
		}
		$this->load_variables( $kit_id );
		$this->load_classes( $kit_id );
	}

	/**
	 * Kit of this site.
	 */
	public static function active(): Kit {
		return new self( (int) get_option( 'elementor_active_kit' ) );
	}

	/**
	 * Colour by reference: `@colors/primary` or `@var/e-gv-123`.
	 *
	 * @param string $reference Reference with the leading `@`.
	 * @return array{title: string, value: string}|null
	 */
	public function color( string $reference ): ?array {
		list( $group, $id ) = array_pad( explode( '/', ltrim( $reference, '@' ), 2 ), 2, '' );
		if ( 'colors' === $group ) {
			return $this->colors[ $id ] ?? null;
		}
		$variable = $this->variables[ $id ] ?? null;
		return $variable && 'global-color-variable' === $variable['type'] ? array(
			'title' => $variable['title'],
			'value' => $variable['value'],
		) : null;
	}

	/**
	 * V4 variable by id.
	 *
	 * @param string $id Variable id.
	 * @return array{type: string, title: string, value: string}|null
	 */
	public function variable( string $id ): ?array {
		return $this->variables[ $id ] ?? null;
	}

	/**
	 * Typography by id.
	 *
	 * @param string $id Typography id.
	 */
	public function font( string $id ): ?Style {
		return $this->fonts[ $id ]['style'] ?? null;
	}

	/**
	 * V4 global class by id.
	 *
	 * @param string $id Class id.
	 * @return array<string, mixed>|null
	 */
	public function global_class( string $id ): ?array {
		return $this->classes[ $id ] ?? null;
	}

	/**
	 * Colour a widget takes when it has none, or null when the site has this switched off.
	 *
	 * @param string $id Colour id.
	 */
	public function default_color( string $id ): ?string {
		return $this->uses_default_colors ? '@colors/' . $id : null;
	}

	/**
	 * Typography a widget takes when it has none, or null when the site has this switched off.
	 *
	 * @param string $id Typography id.
	 */
	public function default_font( string $id ): ?Style {
		return $this->uses_default_fonts ? $this->font( $id ) : null;
	}

	/**
	 * Width of boxed content.
	 */
	public function content_width(): string {
		return Css::size( $this->settings->get( 'container_width' ) ) ?? '1140px';
	}

	/**
	 * Padding of a container without its own.
	 *
	 * @param string $device Device.
	 * @return array<string, string>
	 */
	public function container_padding( string $device = 'desktop' ): array {
		$sides = Css::sides( $this->settings->get( 'container_padding' . Settings::DEVICES[ $device ] ) );
		return $sides || 'desktop' !== $device ? $sides : array_fill_keys( Style::SIDES, '10px' );
	}

	/**
	 * Space between widgets: rows, then columns.
	 *
	 * @return array{0: string, 1: string}
	 */
	public function gap(): array {
		$value = $this->settings->get( 'space_between_widgets' );
		if ( ! is_array( $value ) ) {
			return array( '20px', '20px' );
		}
		$unit   = $value['unit'] ?? 'px';
		$row    = Css::size(
			array(
				'size' => $value['row'] ?? ( $value['size'] ?? '' ),
				'unit' => $unit,
			)
		);
		$column = Css::size(
			array(
				'size' => $value['column'] ?? ( $value['size'] ?? '' ),
				'unit' => $unit,
			)
		);
		return array( $row ?? '20px', $column ?? '20px' );
	}

	/**
	 * Widths at which Elementor switches to phone and tablet.
	 *
	 * @return array{mobile: int, tablet: int}
	 */
	public function breakpoints(): array {
		$mobile = (int) $this->settings->get( 'viewport_mobile', 0 );
		$tablet = (int) $this->settings->get( 'viewport_tablet', 0 );
		return array(
			'mobile' => $mobile ? $mobile : 767,
			'tablet' => $tablet ? $tablet : 1024,
		);
	}

	/**
	 * Site-wide look of page elements: `body`, `link`, `h1`…`h6`, `button`.
	 *
	 * @return array<string, Style>
	 */
	public function elements(): array {
		$elements = array();
		$map      = array(
			'body' => array( 'body_typography', 'body_color' ),
			'link' => array( 'link_normal_typography', 'link_normal_color' ),
			'h1'   => array( 'h1_typography', 'h1_color' ),
			'h2'   => array( 'h2_typography', 'h2_color' ),
			'h3'   => array( 'h3_typography', 'h3_color' ),
			'h4'   => array( 'h4_typography', 'h4_color' ),
			'h5'   => array( 'h5_typography', 'h5_color' ),
			'h6'   => array( 'h6_typography', 'h6_color' ),
		);
		foreach ( $map as $name => list( $font, $color ) ) {
			$style = new Style();
			Controls::typography( $this->settings, $this, $font, $style );
			Controls::color( $this->settings, $color, $style, 'color' );
			$elements[ $name ] = $style;
		}
		Controls::background( $this->settings, 'body_background', $elements['body'] );
		return array_filter(
			$elements,
			static function ( Style $style ) {
				return ! $style->is_empty();
			}
		);
	}

	/**
	 * Reads V4 variables. Only values that are safe and fit their type get in; the others count as missing.
	 *
	 * @param int $kit_id Kit post.
	 */
	private function load_variables( int $kit_id ): void {
		$stored = self::json( $kit_id ? get_post_meta( $kit_id, '_elementor_global_variables', true ) : '' );
		// Elementor without Pro prints no size variables, so visitors do not see these values.
		$has_sizes = defined( 'ELEMENTOR_PRO_VERSION' ) || ! defined( 'ELEMENTOR_VERSION' );
		foreach ( $stored['data'] ?? array() as $id => $row ) {
			if ( ! is_array( $row ) || ! empty( $row['deleted'] ) || ! empty( $row['deleted_at'] ) ) {
				continue;
			}
			$type = is_string( $row['type'] ?? null ) ? $row['type'] : '';
			if ( ! $has_sizes && in_array( $type, array( 'global-size-variable', 'global-custom-size-variable' ), true ) ) {
				continue;
			}
			$title = sanitize_text_field( $row['label'] ?? $id );
			$value = self::variable_value( $type, Atomic::plain( $row['value'] ?? null ) );
			if ( null === $value ) {
				continue;
			}
			$this->variables[ (string) $id ] = array(
				'type'  => $type,
				'title' => $title,
				'value' => $value,
			);
			if ( 'global-color-variable' === $type && ! empty( $row['sync_to_v3'] ) ) {
				// Older widgets reach it as a site colour with this id.
				$this->colors[ 'v4-' . strtolower( $title ) ] = array(
					'title' => $title,
					'value' => $value,
				);
			}
		}
	}

	/**
	 * Checks the value of a variable by its type.
	 *
	 * @param string $type  Type of the variable.
	 * @param mixed  $value Plain value.
	 */
	private static function variable_value( string $type, $value ): ?string {
		switch ( $type ) {
			case 'global-color-variable':
				return Css::color( $value );
			case 'global-font-variable':
				return Css::font( $value );
			case 'global-size-variable':
			case 'global-custom-size-variable':
				if ( is_array( $value ) ) {
					return 'auto' === ( $value['unit'] ?? '' ) ? 'auto' : Css::size( $value );
				}
				return Css::expression( $value );
		}
		return null;
	}

	/**
	 * Reads V4 global classes. Elementor 4.0 keeps them in the kit, later versions as separate posts.
	 *
	 * @param int $kit_id Kit post.
	 */
	private function load_classes( int $kit_id ): void {
		$stored = self::json( $kit_id ? get_post_meta( $kit_id, '_elementor_global_classes', true ) : '' );
		foreach ( $stored['items'] ?? array() as $id => $class ) {
			if ( is_array( $class ) ) {
				$this->classes[ (string) $id ] = $class;
			}
		}
		$map = $kit_id ? get_post_meta( $kit_id, '_elementor_global_classes_post_ids', true ) : array();
		foreach ( is_array( $map ) ? $map : self::json( $map ) as $id => $post_id ) {
			$class = self::json( is_numeric( $post_id ) ? get_post_meta( (int) $post_id, '_elementor_global_class_data', true ) : '' );
			if ( $class ) {
				$this->classes[ (string) $id ] = $class + array( 'label' => get_the_title( (int) $post_id ) );
			}
		}
	}

	/**
	 * Decodes stored JSON; arrays pass through.
	 *
	 * @param mixed $value Meta value.
	 * @return array<int|string, mixed>
	 */
	private static function json( $value ): array {
		$value = is_string( $value ) ? json_decode( $value, true ) : $value;
		return is_array( $value ) ? $value : array();
	}
}
