<?php
/**
 * Comparison of content.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use Crossover\Run\Inventory;
use Crossover\Run\Migrator;
use function Crossover\Tests\Pages\container;
use function Crossover\Tests\Pages\link;
use function Crossover\Tests\Pages\widget;

/**
 * The comparison must find real losses and must not invent any.
 */
final class InventoryTest extends TestCase {

	/**
	 * Compares two pieces of HTML.
	 *
	 * @param string $before Before.
	 * @param string $after  After.
	 * @return array<string, mixed>
	 */
	private static function compare( string $before, string $after ): array {
		return Inventory::compare( new Inventory( $before ), new Inventory( $after ) );
	}

	/**
	 * Different markup with the same content is the same.
	 */
	public function test_same_content(): void {
		$result = self::compare(
			'<div><h2 class="x">Big&nbsp;<b>ide</b>as</h2><div>It’s 1,250 — now</div><script>var lost;</script><img src="https://a.test/up/cat-300x200.jpg?x=1" alt="Cat"><a href="' . home_url( '/about/' ) . '">More</a></div>',
			'<h2>Big ideas</h2><p>It\'s 1250</p><p>now</p><figure><img src="https://a.test/up/cat-scaled.jpg" alt="Cat"></figure><p><a href="/about/">More</a></p>'
		);
		self::assertSame( array(), array_filter( $result['missing'] ), (string) wp_json_encode( $result ) );
		self::assertSame( array( 6, 6 ), $result['words'] );
	}

	/**
	 * Things that only look like a loss: a spoken rating, a title printed twice, a picture in the lightbox, a close button.
	 */
	public function test_no_false_alarms(): void {
		$result = self::compare(
			'<div role="img" aria-label="Rated 4 out of 5"><i></i></div><div class="elementor-tab-desktop-title">Morning</div><div class="elementor-tab-title elementor-tab-mobile-title" role="tab">Morning</div><button type="button" class="elementor-alert-dismiss"><span aria-hidden="true">&times;</span><span class="elementor-screen-only">Dismiss this alert.</span></button><p>Coffee</p><a href="/up/cat.jpg"><img src="/up/cat-150x150.jpg" alt=""></a>',
			'<p>Rated 4 out of 5</p><button>Morning</button><p>Coffee</p><figure class="wp-block-image wp-lightbox-container"><img src="/up/cat-300x300.jpg" alt=""></figure>'
		);
		self::assertSame( array(), array_filter( $result['missing'] ), (string) wp_json_encode( $result ) );
		self::assertSame( array( 7, 7 ), $result['words'] );
	}

	/**
	 * Every kind of loss is found.
	 */
	public function test_losses(): void {
		$result = self::compare(
			'<h2>Title</h2><p>One two three four two</p><a href="/a">a</a><img src="/i/dog.png" alt="Dog"><img src="/i/fox.png" alt="Fox"><input name="mail" type="email"><a href="#here">a</a><i id="here"></i>',
			'<h3>Title</h3><p>One two four</p><p>a a</p><img src="/i/fox.png" alt=""><a href="#here"></a>'
		);
		self::assertSame( array( 'three', 'two' ), $result['missing']['text'] );
		self::assertSame( array( '/a' ), $result['missing']['links'] );
		self::assertSame( array( 'h2: Title' ), $result['missing']['headings'] );
		self::assertSame( array( 'dog.png' ), $result['missing']['images'] );
		self::assertSame( array( 'fox.png: Fox' ), $result['missing']['alts'] );
		self::assertSame( array( 'email mail' ), $result['missing']['fields'] );
		self::assertSame( array( '#here' ), $result['missing']['anchors'] );
	}

	/**
	 * A converter that drops a text without saying so is caught.
	 */
	public function test_catches_a_careless_converter(): void {
		$id       = $this->page(
			array(
				container(
					array(),
					array(
						widget( 'heading', array( 'title' => 'Kept title' ) ),
						widget(
							'button',
							array(
								'text' => 'Forgotten button',
								'link' => link( 'https://example.com/forgotten' ),
							)
						),
					)
				),
			)
		);
		$registry = clone \Crossover\Plugin::converters();
		$registry->add( 'button', static fn() => array() );
		( new Migrator( $registry ) )->draft( $id );
		$missing = Migrator::report( $id )['content']['missing'];
		self::assertSame( array( 'Forgotten button' ), $missing['text'] );
		self::assertSame( array( 'https://example.com/forgotten' ), $missing['links'] );
	}

	/**
	 * A widget that stops with an error leaves no switch of Elementor on for the next page.
	 */
	public function test_error_while_printing(): void {
		$filter = 'elementor/element/should_render_shortcode';
		try {
			\Crossover\Elementor\Printer::run(
				static function () use ( $filter ) {
					add_filter( $filter, '__return_true' );
					throw new \RuntimeException( 'Broken widget' );
				}
			);
			self::fail( 'The error has to get through' );
		} catch ( \RuntimeException $error ) {
			self::assertFalse( has_filter( $filter, '__return_true' ) );
		}
		add_filter( $filter, '__return_true' );
		\Crossover\Elementor\Printer::run( static fn() => null );
		self::assertNotFalse( has_filter( $filter, '__return_true' ), 'it was on before' );
		remove_filter( $filter, '__return_true' );
	}
}
