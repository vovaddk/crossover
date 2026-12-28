<?php
/**
 * Button widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Node;
use Crossover\Elementor\Settings;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes a Buttons block with one Button.
 */
final class Button implements Converter {

	/**
	 * Padding (vertical, horizontal), font size and corner radius of each size.
	 */
	const SIZES = array(
		'xs' => array( '10px', '20px', '13px', '2px' ),
		'sm' => array( '12px', '24px', '15px', '3px' ),
		'md' => array( '15px', '30px', '16px', '4px' ),
		'lg' => array( '20px', '40px', '18px', '5px' ),
		'xl' => array( '25px', '50px', '20px', '6px' ),
	);

	/**
	 * Colours of the alert-like button types.
	 */
	const TYPES = array(
		'info'    => '#5bc0de',
		'success' => '#5cb85c',
		'warning' => '#f0ad4e',
		'danger'  => '#d9534f',
	);

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$text     = $settings->text( 'text' );
		$icon     = $settings->get( 'selected_icon' );
		if ( Settings::is_blank( $icon ) ) {
			$settings->handled( 'selected_icon', 'icon*' );
		} else {
			$context->note( 'icon', is_array( $icon ) && is_string( $icon['value'] ?? null ) ? $icon['value'] : 'SVG' );
			$settings->handled( 'icon*' );
		}
		if ( '' === trim( $text ) ) {
			return array();
		}
		$place = new Style();
		foreach ( $settings->devices( 'align' ) as $device => $value ) {
			$place->set( 'text-align', is_string( $value ) ? $value : null, $device );
		}
		$is_wide = in_array( $place->get( 'text-align' ), array( 'justify', 'stretch' ), true );
		if ( $is_wide ) {
			$settings->handled( 'content_align*' );
		}
		$button = $context->blocks()->button( $text, Factory::link( $settings->get( 'link' ) ), self::look( $settings, $context, '' ), $is_wide );
		$id     = $settings->text( 'button_css_id' );
		if ( '' !== $id ) {
			$button->content['anchor'] = $id;
		}
		return array( $context->blocks()->buttons( array( $button ), $place ) );
	}

	/**
	 * Look of a button. Several widgets have the same settings with another beginning.
	 *
	 * @param Settings $settings Settings.
	 * @param Context  $context  Context.
	 * @param string   $prefix   Beginning of the setting names.
	 */
	public static function look( Settings $settings, Context $context, string $prefix ): Style {
		$look = new Style();
		$size = self::SIZES[ $settings->text( $prefix . 'size', 'sm' ) ] ?? self::SIZES['sm'];
		foreach ( Style::SIDES as $side ) {
			$look->set( 'padding-' . $side, in_array( $side, array( 'top', 'bottom' ), true ) ? $size[0] : $size[1] );
		}
		foreach ( Style::CORNERS as $corner ) {
			$look->set( 'border-' . $corner . '-radius', $size[3] );
		}
		$look->set( 'font-size', $size[2] )->set( 'line-height', '1' )->set( 'color', '#ffffff' );

		$type = self::TYPES[ $settings->text( $prefix . 'button_type' ) ] ?? null;
		Controls::typography( $settings, $context->kit, $prefix . 'typography', $look, 'accent' );
		Controls::color( $settings, $prefix . 'button_text_color', $look, 'color', '#ffffff' );
		Controls::background( $settings, $prefix . 'background', $look, $type ?? ( $context->kit->default_color( 'accent' ) ?? '#69727d' ) );
		if ( $settings->has( $prefix . 'background_color' ) && ! $look->has( 'background-gradient' ) ) {
			// Older versions have a plain colour without the "background" switch.
			Controls::color( $settings, $prefix . 'background_color', $look, 'background-color' );
		}
		Controls::border( $settings, $prefix . 'border', $look );
		Controls::sides( $settings, $prefix . 'border_radius', $look, 'border-radius' );
		Controls::sides( $settings, $prefix . 'text_padding', $look, 'padding' );
		Controls::shadow( $settings, $prefix . 'button_box_shadow', $look );

		Controls::color( $settings, $prefix . 'hover_color', $look, 'color', null, ':hover' );
		if ( in_array( $settings->text( $prefix . 'button_background_hover_background', 'classic' ), array( '', 'classic' ), true ) ) {
			Controls::color( $settings, $prefix . 'button_background_hover_color', $look, 'background-color', null, ':hover' );
		}
		Controls::color( $settings, $prefix . 'button_hover_border_color', $look, 'border-color', null, ':hover' );
		return $look;
	}
}
