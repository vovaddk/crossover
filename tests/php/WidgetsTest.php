<?php
/**
 * Widgets become the right blocks and say what they lose.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use function Crossover\Tests\Pages\container;
use function Crossover\Tests\Pages\link;
use function Crossover\Tests\Pages\size;
use function Crossover\Tests\Pages\widget;

/**
 * One case per widget.
 */
final class WidgetsTest extends TestCase {

	/**
	 * Widget, settings, block that must be there, text or address that must be there, status.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string, 4: string}>
	 */
	public static function widgets(): array {
		$parts = array(
			array(
				'_id'         => 'a1',
				'tab_title'   => 'First part',
				'tab_content' => '<p>First words</p>',
			),
			array(
				'_id'         => 'a2',
				'tab_title'   => 'Second part',
				'tab_content' => '<p>Second words</p>',
			),
		);
		return array(
			'heading'          => array( 'heading', array( 'title' => 'A <em>good</em> title' ), 'core/heading', 'A <em>good</em> title</h2>', 'exact' ),
			'heading as text'  => array(
				'heading',
				array(
					'title'       => 'Not a heading',
					'header_size' => 'p',
				),
				'core/paragraph',
				'Not a heading</p>',
				'exact',
			),
			'text'             => array( 'text-editor', array( 'editor' => '<p>One</p><ul><li>Two</li></ul>' ), 'core/list-item', '<li>Two</li>', 'exact' ),
			'button'           => array(
				'button',
				array(
					'text' => 'Go',
					'link' => link( 'https://example.com/go', true ),
				),
				'core/button',
				'href="https://example.com/go"',
				'exact',
			),
			'video'            => array( 'video', array( 'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk' ), 'core/embed', 'https://www.youtube.com/watch?v=abcdefghijk', 'exact' ),
			'spacer'           => array( 'spacer', array( 'space' => size( 33 ) ), 'core/spacer', 'height:33px', 'exact' ),
			'divider'          => array( 'divider', array(), 'core/separator', '<hr', 'exact' ),
			'divider + text'   => array(
				'divider',
				array(
					'look' => 'line_text',
					'text' => 'Middle',
				),
				'core/separator',
				'Middle</p>',
				'exact',
			),
			'icon'             => array( 'icon', array( 'selected_icon' => array( 'value' => 'fas fa-check' ) ), 'core/icon', 'core/check', 'approximate' ),
			'icon box'         => array(
				'icon-box',
				array(
					'selected_icon'    => array( 'value' => 'fas fa-star' ),
					'title_text'       => 'Box title',
					'description_text' => 'Box words',
				),
				'core/heading',
				'Box title</h3>',
				'approximate',
			),
			'rating'           => array( 'star-rating', array( 'rating' => 4.5 ), 'core/icon', 'Rated 4.5 out of 5', 'approximate' ),
			'icon list'        => array(
				'icon-list',
				array(
					'icon_list' => array(
						array(
							'_id'  => 'b1',
							'text' => 'Row',
							'link' => link( 'https://example.com/row' ),
						),
					),
				),
				'core/list-item',
				'<a href="https://example.com/row">Row</a>',
				'approximate',
			),
			'counter'          => array(
				'counter',
				array(
					'ending_number' => 12500,
					'suffix'        => '+',
					'title'         => 'cups',
				),
				'core/paragraph',
				'12,500+',
				'approximate',
			),
			'progress'         => array(
				'progress',
				array(
					'title'   => 'Skill',
					'percent' => size( 70, '%' ),
				),
				'core/group',
				'70%</p>',
				'approximate',
			),
			'testimonial'      => array(
				'testimonial',
				array(
					'testimonial_content' => 'Kind words',
					'testimonial_name'    => 'Ada Example',
					'testimonial_job'     => 'Reader',
				),
				'core/paragraph',
				'Ada Example</p>',
				'exact',
			),
			'alert'            => array(
				'alert',
				array(
					'alert_title'       => 'Careful',
					'alert_description' => 'Wet paint',
				),
				'core/group',
				'Wet paint',
				'approximate',
			),
			'accordion'        => array( 'accordion', array( 'tabs' => $parts ), 'core/accordion', 'Second words', 'approximate' ),
			'toggle'           => array( 'toggle', array( 'tabs' => $parts ), 'core/accordion-item', 'Second part', 'approximate' ),
			'tabs'             => array( 'tabs', array( 'tabs' => $parts ), 'core/tabs', 'Second words', 'approximate' ),
			'social icons'     => array(
				'social-icons',
				array(
					'social_icon_list' => array(
						array(
							'_id'         => 'c1',
							'social_icon' => array( 'value' => 'fab fa-linkedin-in' ),
							'link'        => link( 'https://example.com/in' ),
						),
					),
				),
				'core/social-link',
				'"service":"linkedin"',
				'approximate',
			),
			'soundcloud'       => array( 'audio', array( 'link' => link( 'https://soundcloud.com/example/waves' ) ), 'core/embed', 'https://soundcloud.com/example/waves', 'approximate' ),
			'shortcode'        => array( 'shortcode', array( 'shortcode' => '[example id="1"]' ), 'core/shortcode', '[example id="1"]', 'exact' ),
			'html'             => array( 'html', array( 'html' => '<div class="x">Raw</div>' ), 'core/html', '<div class="x">Raw</div>', 'exact' ),
			'menu anchor'      => array( 'menu-anchor', array( 'anchor' => 'prices' ), 'core/spacer', 'id="prices"', 'exact' ),
			'curved text'      => array( 'text-path', array( 'text' => 'Wave words' ), 'core/paragraph', 'Wave words', 'approximate' ),
			'search'           => array( 'wp-widget-search', array( 'wp' => array( 'title' => 'Find' ) ), 'core/search', 'Find</h5>', 'approximate' ),
			'map'              => array( 'google_maps', array( 'address' => 'Example Street 1' ), 'core/html', 'q=Example%20Street%201', 'approximate' ),
			'unknown'          => array( 'made-up', array( 'text' => 'Precious words' ), 'core/group', 'Precious words', 'none' ),
			'unknown, no text' => array( 'made-up', array( 'speed' => 7 ), 'core/html', 'Elementor: made-up was here.', 'none' ),
		);
	}

	/**
	 * Converts one widget.
	 *
	 * @dataProvider widgets
	 *
	 * @param string               $type     Widget.
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $block    Block that must be there.
	 * @param string               $text     Text that must be there.
	 * @param string               $status   Status in the report.
	 */
	public function test_widget( string $type, array $settings, string $block, string $text, string $status ): void {
		$conversion = $this->convert( container( array(), array( widget( $type, $settings ) ) ) );
		self::assertContains( $block, self::names( $conversion->content ), $conversion->content );
		self::assertStringContainsString( $text, $conversion->content );
		self::assertSame( $status, self::result( $conversion, $type )[0], (string) wp_json_encode( $conversion->report['elements'] ) );
	}

	/**
	 * Letters whose second byte looks like a line break to a pattern without UTF-8, and signs that HTML has to escape.
	 */
	public function test_letters_survive(): void {
		$text    = "Хвиля тихо шепоче ★ Ålesund\n& 3 < 5 “так” 🚤";
		$content = $this->convert( widget( 'heading', array( 'title' => $text ) ), widget( 'text-editor', array( 'editor' => "<p>$text</p>" ) ) )->content;
		self::assertSame( 1, preg_match( '//u', $content ) );
		self::assertSame( 2, substr_count( $content, 'Хвиля тихо шепоче ★ Ålesund &amp; 3 &lt; 5 “так” 🚤' ), $content );
	}

	/**
	 * What is lost on purpose is named.
	 */
	public function test_losses_are_named(): void {
		$conversion = $this->convert(
			widget(
				'button',
				array(
					'text'          => 'Jump',
					'link'          => link( 'https://example.com' ),
					'_animation'    => 'fadeIn',
					'custom_css'    => 'selector{color:red}',
					'a_new_setting' => 'surprise',
				)
			)
		);
		$codes      = self::result( $conversion, 'button' )[1];
		foreach ( array( 'animation', 'custom-css', 'setting' ) as $code ) {
			self::assertContains( $code, $codes );
		}
		self::assertStringContainsString( 'a_new_setting', (string) wp_json_encode( $conversion->report['elements'] ) );
	}

	/**
	 * A converter from outside is used, and a broken one does not lose the content.
	 */
	public function test_own_converters(): void {
		$before   = clone \Crossover\Plugin::converters();
		$registry = new \ReflectionProperty( \Crossover\Plugin::class, 'converters' );
		if ( PHP_VERSION_ID < 80100 ) {
			$registry->setAccessible( true );
		}
		try {
			crossover_register_converter(
				'my-notice',
				static function ( $node, $context ) {
					return array( $context->blocks()->paragraph( $node->settings->text( 'message' ), $node->style( 'text' ) ) );
				}
			);
			crossover_register_converter(
				'my-broken',
				static function () {
					throw new \RuntimeException( 'Oh no' );
				}
			);
			$conversion = $this->convert( widget( 'my-notice', array( 'message' => 'Hello' ) ), widget( 'my-broken', array( 'text' => 'Still here' ) ) );
		} finally {
			$registry->setValue( null, $before );
		}
		self::assertSame( 'exact', self::result( $conversion, 'my-notice' )[0] );
		self::assertStringContainsString( 'Hello</p>', $conversion->content );
		self::assertSame( 'none', self::result( $conversion, 'my-broken' )[0] );
		self::assertContains( 'failed', self::result( $conversion, 'my-broken' )[1] );
		self::assertStringContainsString( 'Still here', $conversion->content );
	}

	/**
	 * A V4 value from another place is never taken for an exact copy.
	 */
	public function test_dynamic_values(): void {
		$title = array(
			'$$type' => 'dynamic',
			'value'  => array(
				'name'     => 'post-title',
				'settings' => array(),
			),
		);
		$made  = $this->convert(
			array(
				'id'         => 'abc1234',
				'elType'     => 'widget',
				'widgetType' => 'e-heading',
				'settings'   => array( 'title' => $title ),
				'styles'     => array(),
				'elements'   => array(),
			)
		);
		self::assertSame( array( 'approximate', array( 'empty' ) ), self::result( $made, 'e-heading' ) );

		$rows = array(
			array(
				'text'        => '',
				'__dynamic__' => array( 'text' => '[elementor-tag id="1" name="post-title" settings="%7B%7D"]' ),
			),
			array( 'text' => 'Plain' ),
		);
		$made = $this->convert( widget( 'icon-list', array( 'icon_list' => $rows ) ) );
		self::assertContains( 'empty', self::result( $made, 'icon-list' )[1] );
	}

	/**
	 * Videos that are not listed keep the secret part of their address.
	 */
	public function test_private_videos(): void {
		foreach (
			array(
				'https://vimeo.com/123456789/abcdef1234' => 'https://vimeo.com/123456789/abcdef1234',
				'https://player.vimeo.com/video/123456789?h=abcdef1234&autoplay=1' => 'https://vimeo.com/123456789/abcdef1234',
				'https://vimeo.com/123456789'            => 'https://vimeo.com/123456789',
			) as $address => $expected
		) {
			$made = $this->convert(
				widget(
					'video',
					array(
						'video_type' => 'vimeo',
						'vimeo_url'  => $address,
					)
				)
			);
			self::assertSame( $expected, self::block( $made->content, 'core/embed' )['attrs']['url'] );
		}
	}

	/**
	 * Looks of boxes inside a text and players inside a list are carried over or reported.
	 */
	public function test_details_of_a_text(): void {
		$made = $this->convert(
			widget(
				'text-editor',
				array( 'editor' => '<div style="color:#123456;background-color:#abcdef"><p>Tinted</p></div><ul><li style="color:red">See <iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe></li></ul>' )
			)
		);
		self::assertStringContainsString( '#123456', $made->content );
		self::assertSame( 'https://www.youtube.com/watch?v=abcdefghijk', self::block( $made->content, 'core/embed' )['attrs']['url'] );
		$notes = array_column( $made->report['elements'][0]['notes'], 1, 0 );
		self::assertSame( 'background-color, style of a list item', $notes['design'] );
		self::assertStringContainsString( '<iframe>', $notes['close'] );
	}

	/**
	 * A link around a whole card goes to each part of it.
	 */
	public function test_link_around_blocks(): void {
		$made = $this->convert( widget( 'text-editor', array( 'editor' => '<a href="https://example.com/a"><div><h3>Card</h3><p>With <b>words</b></p></div></a>' ) ) );
		self::assertSame( 2, substr_count( $made->content, 'href="https://example.com/a"' ) );
		self::assertSame( array( 'core/heading', 'core/paragraph' ), array_values( array_intersect( self::names( $made->content ), array( 'core/heading', 'core/paragraph' ) ) ) );
		self::assertContains( 'close', self::result( $made, 'text-editor' )[1] );
	}

	/**
	 * The editor puts colours of a table on the table itself, not on the figure around it.
	 */
	public function test_table_colour(): void {
		$made = $this->convert(
			widget(
				'text-editor',
				array(
					'editor'     => '<table><tbody><tr><td>One</td><td>Two</td></tr></tbody></table>',
					'text_color' => '#a1b2c3',
				)
			)
		);
		self::assertMatchesRegularExpression( '/<figure class="(?![^"]*has-text-color)[^"]*"[^>]*><table class="[^"]*has-text-color[^"]*"/', $made->content );
	}

	/**
	 * The editor does not write settings that say what a block does anyway, so neither does the converter.
	 */
	public function test_defaults_are_left_out(): void {
		$made = $this->convert(
			widget(
				'heading',
				array(
					'title'       => 'Words',
					'header_size' => 'h2',
				)
			)
		);
		self::assertStringContainsString( '<h2', $made->content );
		self::assertStringNotContainsString( '"level"', $made->content );
	}

	/**
	 * Signs that mean something in HTML are written the way the editor writes them.
	 */
	public function test_signs(): void {
		$made = $this->convert( widget( 'heading', array( 'title' => 'Tea > coffee & 1 < 2 <em>x &gt; y</em>' ) ) );
		self::assertStringContainsString( 'One<br>two', $this->convert( widget( 'heading', array( 'title' => 'One<br />two' ) ) )->content );
		self::assertStringContainsString( '>Tea &gt; coffee &amp; 1 &lt; 2 <em>x &gt; y</em></h2>', $made->content );
	}

	/**
	 * Sizes of pictures and margins of spacers are written the way the editor writes them.
	 */
	public function test_sizes(): void {
		$image = $this->convert(
			widget(
				'image',
				array(
					'image' => array(
						'id'  => '',
						'url' => 'https://example.com/boat.jpg',
					),
					'width' => array(
						'unit' => '%',
						'size' => 30,
					),
				)
			)
		);
		self::assertStringContainsString( '"width":"100%","height":"auto"', $image->content );
		self::assertStringContainsString( 'style="width:100%;height:auto"', $image->content );

		$spacer = $this->convert(
			widget(
				'spacer',
				array(
					'space'   => array(
						'unit' => 'px',
						'size' => 30,
					),
					'_margin' => array(
						'unit'   => 'px',
						'top'    => '35',
						'right'  => '0',
						'bottom' => '5',
						'left'   => '0',
					),
				)
			)
		);
		$block  = self::block( $spacer->content, 'core/spacer' );
		self::assertMatchesRegularExpression( '/style="[^"]*margin-top:35px/', $block['innerHTML'] );
		self::assertStringContainsString( 'height:30px', $block['innerHTML'] );
	}

	/**
	 * Heading of V4 with its look in a class.
	 *
	 * @param array<string, mixed> $props Properties of the class.
	 * @return array<string, mixed>
	 */
	private static function atom( array $props ): array {
		return array(
			'id'         => 'abc1234',
			'elType'     => 'widget',
			'widgetType' => 'e-heading',
			'settings'   => array(
				'title'   => array(
					'$$type' => 'string',
					'value'  => 'Boats',
				),
				'classes' => array(
					'$$type' => 'classes',
					'value'  => array( 'e-abc1234-1' ),
				),
			),
			'styles'     => array(
				'e-abc1234-1' => array(
					'id'       => 'e-abc1234-1',
					'type'     => 'class',
					'variants' => array(
						array(
							'meta'  => array(
								'breakpoint' => 'desktop',
								'state'      => null,
							),
							'props' => $props,
						),
					),
				),
			),
			'elements'   => array(),
		);
	}

	/**
	 * Variables of V4 in the form Elementor stores them in. What is missing or not safe is reported, not guessed.
	 */
	public function test_variables(): void {
		$row   = static fn( $type, $label, $value, $more = array() ) => $more + array(
			'type'  => $type,
			'label' => $label,
			'value' => $value,
		);
		$typed = static fn( $type, $value ) => array(
			'$$type' => $type,
			'value'  => $value,
		);
		$size  = $typed(
			'size',
			array(
				'size' => 41,
				'unit' => 'px',
			)
		);
		update_post_meta(
			(int) get_option( 'elementor_active_kit' ),
			'_elementor_global_variables',
			wp_slash(
				(string) wp_json_encode(
					array(
						'data' => array(
							'e-gv-1' => $row( 'global-color-variable', 'Deep-Water', $typed( 'color', '#0B4F6C' ), array( 'sync_to_v3' => true ) ),
							'e-gv-2' => $row( 'global-font-variable', 'story', $typed( 'string', 'Georgia' ) ),
							'e-gv-3' => $row( 'global-size-variable', 'wide', $size ),
							'e-gv-4' => $row( 'strange', 'bad', 'Arial;}</style><script>alert(1)</script>' ),
							'e-gv-5' => $row( 'global-color-variable', 'plain', '#123123' ),
						),
					)
				)
			)
		);
		$made = $this->convert(
			self::atom(
				array(
					'color'       => $typed( 'global-color-variable', 'e-gv-1' ),
					'font-family' => $typed( 'global-font-variable', 'e-gv-2' ),
				)
			)
		);
		self::assertSame( array( 'exact', array() ), self::result( $made, 'e-heading' ) );
		$presets = (string) wp_json_encode( $made->presets );
		self::assertStringContainsString( 'has-cx-deep-water-color', $made->content );
		self::assertStringNotContainsString( 'currentColor', $made->content . $presets );
		self::assertMatchesRegularExpression( '/georgia/i', $made->content . $presets );

		// Elementor prints size variables only with Pro. The value is not shown before, so it is not shown after.
		$made = $this->convert( self::atom( array( 'font-size' => $typed( 'global-size-variable', 'e-gv-3' ) ) ) );
		self::assertSame( array( 'approximate', array( 'empty' ) ), self::result( $made, 'e-heading' ) );
		self::assertStringNotContainsString( '41px', $made->content . wp_json_encode( $made->presets ) );
		$read = new \ReflectionMethod( \Crossover\Elementor\Kit::class, 'variable_value' );
		if ( PHP_VERSION_ID < 80100 ) {
			$read->setAccessible( true );
		}
		self::assertSame( '41px', $read->invoke( null, 'global-size-variable', \Crossover\Elementor\Atomic::plain( $size ) ) );

		$made = $this->convert( self::atom( array( 'color' => $typed( 'global-color-variable', 'e-gv-5' ) ) ) );
		self::assertStringContainsString( '#123123', $made->content . wp_json_encode( $made->presets ) );

		foreach ( array( 'e-gv-4', 'e-gv-gone' ) as $id ) {
			$made = $this->convert( self::atom( array( 'font-family' => $typed( 'global-font-variable', $id ) ) ) );
			self::assertSame( array( 'approximate', array( 'empty' ) ), self::result( $made, 'e-heading' ) );
			self::assertStringNotContainsString( 'alert', $made->content . wp_json_encode( $made->presets ) );
		}

		// Newer versions of Elementor offer the same colour to older widgets.
		$heading = static fn( $id ) => widget(
			'heading',
			array(
				'title'       => 'Boats',
				'__globals__' => array( 'title_color' => 'globals/colors?id=' . $id ),
			)
		);
		$made    = $this->convert( $heading( 'v4-deep-water' ) );
		self::assertSame( 'exact', self::result( $made, 'heading' )[0] );
		self::assertStringContainsString( 'has-cx-deep-water-color', $made->content );
		self::assertSame( array( 'approximate', array( 'empty' ) ), self::result( $this->convert( $heading( 'gone' ) ), 'heading' ) );
	}

	/**
	 * Markup that depends on the place or on the design of a block, as the editor writes it.
	 */
	public function test_editor_markup(): void {
		$row    = $this->convert(
			container(
				array( 'flex_direction' => 'row' ),
				array(
					widget( 'heading', array( 'title' => 'Left' ) ),
					widget(
						'spacer',
						array(
							'space'      => size( 20 ),
							'_flex_size' => 'grow',
						)
					),
					widget( 'heading', array( 'title' => 'Right' ) ),
				)
			)
		);
		$spacer = self::block( $row->content, 'core/spacer' );
		self::assertSame( 'fill', $spacer['attrs']['style']['layout']['selfStretch'] ?? '', $row->content );
		self::assertStringNotContainsString( 'height:', $spacer['innerHTML'] );

		$made = $this->convert(
			widget(
				'accordion',
				array(
					'tabs'                             => array(
						array(
							'_id'         => 'a1',
							'tab_title'   => 'Part',
							'tab_content' => 'Words',
						),
					),
					'title_typography_typography'      => 'custom',
					'title_typography_letter_spacing'  => size( 2 ),
					'title_typography_text_decoration' => 'underline',
				)
			)
		);
		self::assertStringContainsString( '__toggle-title" style="letter-spacing:2px;text-decoration:underline">Part<', $made->content );

		$made  = $this->convert(
			widget(
				'text-editor',
				array(
					'editor'     => '<table><tbody><tr><td><a href="https://example.com/x">Cell</a></td></tr></tbody></table>',
					'link_color' => '#c8553d',
				)
			)
		);
		$table = self::block( $made->content, 'core/table' );
		self::assertMatchesRegularExpression( '/<figure class="[^"]*has-link-color/', $table['innerHTML'] );
		self::assertDoesNotMatchRegularExpression( '/<table class="[^"]*has-link-color/', $table['innerHTML'] );

		$made = $this->convert(
			widget(
				'text-editor',
				array(
					'editor' => '<blockquote><p>Slow is smooth.</p></blockquote>',
					'align'  => 'center',
				)
			)
		);
		self::assertStringContainsString( 'has-text-align-center', self::block( $made->content, 'core/quote' )['innerHTML'] . $made->content );
		self::assertSame( array( 'exact', array() ), self::result( $made, 'text-editor' ) );

		$made = $this->convert( widget( 'heading', array( 'title' => 'See <a title="a > b" href="https://example.com/x">this</a>' ) ) );
		self::assertStringContainsString( '<a title="a &gt; b" href="https://example.com/x">this</a>', $made->content );
	}
}
