<?php
/**
 * Layout, values and presets.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use Crossover\Elementor\Css;
use Crossover\Style\GlobalStyles;
use Crossover\Style\SiteLook;
use function Crossover\Tests\Pages\column;
use function Crossover\Tests\Pages\container;
use function Crossover\Tests\Pages\section;
use function Crossover\Tests\Pages\sides;
use function Crossover\Tests\Pages\size;
use function Crossover\Tests\Pages\widget;

/**
 * Looks.
 */
final class StylesTest extends TestCase {

	/**
	 * Values of Elementor and what may reach CSS.
	 */
	public function test_values(): void {
		self::assertSame( '12.5px', Css::size( size( 12.5 ) ) );
		self::assertSame( 'calc(100% - 20px)', Css::size( size( 'calc(100% - 20px)', 'custom' ) ) );
		self::assertNull( Css::size( size( '1px;color:red', 'custom' ) ) );
		self::assertNull( Css::size( size( '' ) ) );
		self::assertNull( Css::color( 'red;}</style>' ) );
		self::assertNull( Css::color( 'url(https://example.com)' ) );
		self::assertNotNull( Css::color( 'rgba(1,2,3,0.5)' ) );
	}

	/**
	 * A value used often becomes a preset; one used once stays in its block.
	 */
	public function test_presets(): void {
		$text  = static fn( $color ) => widget(
			'heading',
			array(
				'title'       => 'Words',
				'title_color' => $color,
			)
		);
		$often = $this->convert( $text( '#0a0b0c' ), $text( '#0a0b0c' ), $text( '#0a0b0c' ), $text( '#0d0e0f' ) );
		self::assertStringNotContainsString( '#0a0b0c', $often->content );
		self::assertStringContainsString( '#0d0e0f', $often->content );
		self::assertContains( '#0a0b0c', array_column( $often->presets['color'], 'value' ) );
		// The slug follows from the colour, so it can never mean another colour later.
		self::assertSame( array( 'cx-color-' . hexdec( '0a0b0c' ) ), array_keys( $often->presets['color'] ) );
	}

	/**
	 * Sections and columns keep their widths.
	 */
	public function test_columns(): void {
		$words   = static fn( $text ) => widget( 'text-editor', array( 'editor' => "<p>$text</p>" ) );
		$content = $this->convert( section( array(), array( column( 30, array( $words( 'Left' ) ) ), column( 70, array( $words( 'Right' ) ) ) ) ) )->content;
		self::assertStringContainsString( '30%', $content );
		self::assertStringContainsString( '70%', $content );
	}

	/**
	 * The HTML has the order of the editor, so opening and saving a page changes nothing.
	 */
	public function test_order_of_properties(): void {
		$look    = array(
			'padding'        => sides( 11, 12, 13, 14 ),
			'margin'         => sides( 21, 0, 23, 0 ),
			'border_border'  => 'solid',
			'border_width'   => sides( 1, 2, 3, 4 ),
			'border_color'   => '#010203',
			'content_width'  => 'full',
			'min_height'     => size( 300 ),
			'_element_id'    => 'a "strange" id',
			'flex_direction' => 'column',
		);
		$content = $this->convert( container( $look, array( widget( 'heading', array( 'title' => 'Words' ) ) ) ) )->content;
		self::assertMatchesRegularExpression( '/<div[^>]* style="border[^"]*min-height[^"]*margin-top[^"]*padding-top/', $content );
		self::assertStringContainsString( 'id="a-strange-id"', $content );
		self::assertSame( function_exists( 'wp_register_anchor_support' ), 'a-strange-id' === ( self::block( $content, 'core/group' )['attrs']['anchor'] ?? '' ) );
	}

	/**
	 * A row that is turned round on phones is reported, because blocks cannot do that.
	 */
	public function test_turned_order_is_reported(): void {
		$conversion = $this->convert(
			container(
				array(
					'flex_direction'        => 'row',
					'flex_direction_mobile' => 'column-reverse',
				),
				array( widget( 'heading', array( 'title' => 'One' ) ), widget( 'heading', array( 'title' => 'Two' ) ) )
			)
		);
		self::assertContains( 'order', self::result( $conversion, 'container' )[1] );
	}

	/**
	 * Different values for phones are kept.
	 */
	public function test_responsive(): void {
		$conversion = $this->convert(
			container(
				array(
					'padding'        => sides( 80, 0, 80, 0 ),
					'padding_mobile' => sides( 20, 0, 20, 0 ),
				),
				array( widget( 'heading', array( 'title' => 'Words' ) ) )
			)
		);
		// The theme has a preset for exactly 20px, so that one is used.
		self::assertContains( self::block( $conversion->content, 'core/group' )['attrs']['style']['@mobile']['spacing']['padding']['top'], array( '20px', 'var:preset|spacing|30' ) );
		self::assertSame( 'exact', self::result( $conversion, 'container' )[0] );
	}

	/**
	 * The look of the whole site is copied and taken back; a value changed by a person stays.
	 */
	public function test_site_look(): void {
		$kit      = (int) get_option( 'elementor_active_kit' );
		$settings = get_post_meta( $kit, '_elementor_page_settings', true );
		update_post_meta(
			$kit,
			'_elementor_page_settings',
			array(
				'h1_color'          => '#010203',
				'link_normal_color' => '#040506',
			) + ( is_array( $settings ) ? $settings : array() )
		);
		$before = json_decode( GlobalStyles::stored(), true );
		self::assertGreaterThanOrEqual( 2, SiteLook::adopt() );
		$styles = json_decode( GlobalStyles::stored(), true )['styles'];
		self::assertSame( '#010203', $styles['elements']['h1']['color']['text'] );
		GlobalStyles::change(
			static function ( $data ) {
				$data['styles']['elements']['link']['color']['text'] = '#ffffff';
				return $data;
			}
		);
		self::assertTrue( SiteLook::restore() );
		$after = json_decode( GlobalStyles::stored(), true );
		self::assertSame( '#ffffff', $after['styles']['elements']['link']['color']['text'] );
		self::assertSame( $before['styles']['elements']['h1'] ?? null, $after['styles']['elements']['h1'] ?? null );
	}

	/**
	 * What a V4 container says about text, width and rows is used or reported.
	 */
	public function test_container_of_version_4(): void {
		$typed = static fn( $type, $value ) => array(
			'$$type' => $type,
			'value'  => $value,
		);
		$size  = static fn( $number ) => $typed(
			'size',
			array(
				'size' => $number,
				'unit' => 'px',
			)
		);
		$box   = array(
			'id'       => 'abc1234',
			'elType'   => 'e-flexbox',
			'settings' => array( 'classes' => $typed( 'classes', array( 'e-abc' ) ) ),
			'styles'   => array(
				'e-abc' => array(
					'id'       => 'e-abc',
					'type'     => 'class',
					'variants' => array(
						array(
							'meta'  => array(
								'breakpoint' => 'desktop',
								'state'      => null,
							),
							'props' => array(
								'color'              => $typed( 'color', '#123456' ),
								'max-width'          => $size( 480 ),
								'min-width'          => $size( 100 ),
								'grid-template-rows' => $typed( 'string', '1fr 2fr' ),
							),
						),
					),
				),
			),
			'elements' => array( widget( 'heading', array( 'title' => 'Inside' ) ) ),
		);
		$made  = $this->convert( $box );
		self::assertStringContainsString( '#123456', $made->content );
		self::assertStringContainsString( '480px', $made->content );
		$notes = array_column( $made->report['elements'][0]['notes'], 1, 0 );
		self::assertSame( 'max-width', $notes['close'] );
		self::assertStringContainsString( 'min-width', $notes['design'] );
		self::assertStringContainsString( 'grid-template-rows', $notes['design'] );
	}

	/**
	 * A stretched section is as wide as the window; other places on small screens are reported.
	 */
	public function test_stretched_section(): void {
		$text = widget( 'text-editor', array( 'editor' => '<p>Words</p>' ) );
		$made = $this->convert( section( array( 'stretch_section' => 'section-stretched' ), array( column( 100, array( $text ) ) ) ) );
		self::assertSame( 'full', parse_blocks( $made->content )[0]['attrs']['align'] );
		$made = $this->convert(
			container(
				array(
					'flex_direction'          => 'column',
					'flex_align_items_mobile' => 'center',
				),
				array( $text )
			)
		);
		self::assertContains( 'responsive', self::result( $made, 'container' )[1] );
	}
}
