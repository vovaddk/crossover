<?php
/**
 * Heading widget.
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
 * Becomes a Heading, or a paragraph when the author chose `div`, `span` or `p`.
 */
final class Heading implements Converter {

	/**
	 * Font sizes of the old "Size" setting.
	 */
	const SIZES = array(
		'small'  => '15px',
		'medium' => '19px',
		'large'  => '29px',
		'xl'     => '39px',
		'xxl'    => '59px',
	);

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$title    = $settings->text( 'title' );
		if ( '' === trim( $title ) ) {
			return array();
		}
		$text = $node->style( 'text' )->set( 'line-height', '1' )->set( 'font-size', self::SIZES[ $settings->text( 'size' ) ] ?? null );
		Controls::typography( $settings, $context->kit, 'typography', $text, 'primary' );
		Controls::color( $settings, 'title_color', $text, 'color', $context->kit->default_color( 'primary' ) );
		self::align( $settings, 'align', $text );

		$link = Factory::link( $settings->get( 'link' ) );
		if ( $link ) {
			// The link looks like the heading in Elementor, themes would underline or recolour it.
			$text->set( 'link-color', $text->get( 'color' ) );
			Controls::color( $settings, 'title_hover_color', $text, 'link-color', null, ':hover' );
		}
		return array( $context->blocks()->heading( $title, $settings->text( 'header_size', 'h2' ), $text, $link ) );
	}

	/**
	 * Text alignment on every device.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $key      Setting name.
	 * @param Style    $style    Receives the values.
	 */
	public static function align( Settings $settings, string $key, Style $style ): void {
		foreach ( $settings->devices( $key ) as $device => $value ) {
			$value = array(
				'start'      => 'left',
				'flex-start' => 'left',
				'end'        => 'right',
				'flex-end'   => 'right',
			)[ $value ] ?? $value;
			$style->set( 'text-align', in_array( $value, array( 'left', 'center', 'right', 'justify' ), true ) ? $value : null, $device );
		}
	}
}
