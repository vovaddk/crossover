<?php
/**
 * Rights and hostile data.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use Crossover\Run\Migrator;
use Crossover\Style\GlobalStyles;
use Crossover\Admin\Screen;
use Crossover\Convert\Fallback;
use Crossover\Rest\Controller;
use function Crossover\Tests\Pages\container;
use function Crossover\Tests\Pages\widget;

/**
 * Who may do what, and what may never reach the page.
 */
final class SecurityTest extends TestCase {

	/**
	 * Sends a REST request as the current user.
	 *
	 * @param string $method Method.
	 * @param string $path   Path.
	 */
	private static function request( string $method, string $path ): \WP_REST_Response {
		return rest_do_request( new \WP_REST_Request( $method, '/crossover/v1' . $path ) );
	}

	/**
	 * Roles without the right to edit the page get nothing.
	 */
	public function test_rest_rights(): void {
		$id = $this->page( array( widget( 'heading', array( 'title' => 'Private plans' ) ) ), array( 'post_status' => 'private' ) );
		self::migrator()->draft( $id );
		$routes = array(
			array( 'GET', '/pages' ),
			array( 'GET', "/pages/$id" ),
			array( 'POST', "/pages/$id/convert" ),
			array( 'POST', "/pages/$id/apply" ),
			array( 'POST', "/pages/$id/rollback" ),
			array( 'GET', '/queue' ),
			array( 'POST', '/queue/step' ),
			array( 'DELETE', '/queue' ),
			array( 'POST', '/site-look' ),
			array( 'DELETE', '/site-look' ),
		);
		foreach ( array( 'subscriber', 'contributor', 'author' ) as $role ) {
			$this->be( $role );
			foreach ( $routes as list( $method, $path ) ) {
				self::assertSame( 403, self::request( $method, $path )->get_status(), "$role $method $path" );
			}
		}
		wp_set_current_user( 0 );
		self::assertSame( 401, self::request( 'GET', "/pages/$id" )->get_status() );
		$this->be( 'editor' );
		self::assertSame( 200, self::request( 'GET', "/pages/$id" )->get_status() );
		self::assertSame( 403, self::request( 'POST', '/site-look' )->get_status() );
	}

	/**
	 * The classes check rights themselves, because WP-CLI does not go through REST.
	 */
	public function test_migrator_rights(): void {
		$id = $this->page( array( widget( 'heading', array( 'title' => 'Not yours' ) ) ) );
		$this->be( 'author' );
		foreach ( array( 'draft', 'apply', 'rollback' ) as $action ) {
			self::assertSame( 'crossover_forbidden', self::migrator()->$action( $id )->get_error_code() );
		}
		$own = $this->page(
			array( widget( 'heading', array( 'title' => 'Mine' ) ) ),
			array(
				'post_type'   => 'post',
				'post_author' => get_current_user_id(),
			)
		);
		self::assertIsInt( self::migrator()->draft( $own ) );
	}

	/**
	 * The comparison shows pages as a visitor sees them; the address can only take rights away.
	 */
	public function test_comparison_drops_rights(): void {
		$this->be( 'administrator' );
		Screen::as_visitor();
		self::assertTrue( is_user_logged_in() );
		$_GET['crossover_view'] = '1';
		Screen::as_visitor();
		unset( $_GET['crossover_view'] );
		self::assertFalse( is_user_logged_in() );
	}

	/**
	 * Code of an administrator does not get through a user who may not write it, and the report says so.
	 */
	public function test_code_is_filtered_by_role(): void {
		$id     = $this->page( array( widget( 'html', array( 'html' => '<script>window.stamp = 1</script><p>Words</p>' ) ) ) );
		$styles = GlobalStyles::stored();
		$this->be( 'editor' );
		// On a single site editors may write scripts, so this one is told not to.
		$filter = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $filter, 10, 2 );
		kses_init();
		try {
			$draft = self::migrator()->draft( $id );
		} finally {
			remove_filter( 'map_meta_cap', $filter );
		}
		self::assertIsInt( $draft );
		$content = get_post_field( 'post_content', $draft, 'raw' );
		self::assertStringNotContainsString( '<script', $content );
		self::assertStringContainsString( '<p>Words</p>', $content );
		self::assertContains( 'filtered', array_column( Migrator::report( $id )['page'], 0 ) );
		self::assertSame( $styles, GlobalStyles::stored(), 'Editors may not change the global styles' );
	}

	/**
	 * Texts of widgets can close neither the block comment nor the tag they are in.
	 */
	public function test_hostile_values(): void {
		$conversion = $this->convert(
			container(
				array( '_element_id' => '"onmouseover="alert(1)' ),
				array(
					widget(
						'heading',
						array(
							'title'       => 'A --> <!-- wp:html --><script>alert(1)</script><!-- /wp:html -->',
							'title_color' => 'red;}</style><script>alert(2)</script>',
							'link'        => array( 'url' => 'javascript:alert(3)' ),
						)
					),
					widget(
						'image',
						array(
							'image' => array(
								'url' => 'https://example.com/a.jpg" onerror="alert(4)',
								'alt' => '"><script>alert(5)</script>',
							),
						)
					),
					widget( 'text-editor', array( 'editor' => '<p onclick="alert(6)">Hi <a href="javascript:alert(7)">there</a></p>' ) ),
					widget(
						'accordion',
						array(
							'tabs' => array(
								array(
									'tab_title'   => '<script>alert(8)</script>Title',
									'tab_content' => 'x',
								),
							),
						)
					),
				)
			)
		);
		self::assertNotContains( 'core/html', self::names( $conversion->content ) );
		$tags = new \WP_HTML_Tag_Processor( do_blocks( $conversion->content ) );
		while ( $tags->next_tag() ) {
			self::assertNotSame( 'SCRIPT', $tags->get_tag() );
			foreach ( $tags->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
				self::assertStringStartsNotWith( 'on', $name );
				self::assertStringNotContainsStringIgnoringCase( 'javascript:', (string) $tags->get_attribute( $name ) );
			}
		}
	}

	/**
	 * Data of any shape is read without an error.
	 */
	public function test_broken_data(): void {
		$heading = widget( 'heading', array( 'title' => 'Survivor' ) );
		$content = $this->convert(
			array( 'elType' => 'widget' ),
			array( 'elType' => 7 ),
			array(
				'elType'   => 'container',
				'settings' => 'text',
				'elements' => array( 'text', null, $heading, array() ),
			),
			widget( 'heading', array( 'title' => array( 'x' => array( 1 ) ) ) ),
			widget( 'image', array( 'image' => 'text' ) ),
			widget( 'icon-list', array( 'icon_list' => array( 'text', 5, null ) ) ),
			widget( 'tabs', array( 'tabs' => 'text' ) ),
			widget( 'progress', array( 'percent' => 'many' ) ),
			widget( 'star-rating', array( 'rating' => array() ) ),
			widget( 'image-gallery', array( 'wp_gallery' => array( 'x', array( 'id' => 'y' ) ) ) )
		)->content;
		self::assertStringContainsString( 'Survivor', $content );

		$page = $this->page( array() );
		update_post_meta( $page, '_elementor_data', '{broken' );
		self::assertInstanceOf( \WP_Error::class, self::migrator()->draft( $page ) );
	}

	/**
	 * Editors see the pages of other authors, authors of nothing else see no titles.
	 */
	public function test_list_and_titles(): void {
		$this->be( 'administrator' );
		$ids = array();
		foreach ( range( 1, Controller::ROWS + 1 ) as $number ) {
			$ids[] = $this->page( array( widget( 'heading', array( 'title' => "Page $number" ) ) ), array( 'post_title' => "Findable $number" ) );
		}
		$this->be( 'editor' );
		$request = new \WP_REST_Request( 'GET', '/crossover/v1/pages' );
		$request->set_param( 'search', 'Findable' );
		$first = rest_do_request( $request )->get_data();
		$request->set_param( 'page', 2 );
		$second = rest_do_request( $request )->get_data();
		self::assertSame( array( count( $ids ), 2 ), array( $first['total'], $first['last'] ) );
		self::assertSame( $ids, array_merge( array_column( $first['pages'], 'id' ), array_column( $second['pages'], 'id' ) ) );

		// Somebody who may edit pages, but not this private one.
		$secret = $this->page(
			array(),
			array(
				'post_title'  => 'Secret merger',
				'post_status' => 'private',
			)
		);
		$filter = static fn( $caps, $cap, $user, $args ) => in_array( $cap, array( 'edit_post', 'read_post' ), true ) && (int) ( $args[0] ?? 0 ) === $secret ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $filter, 10, 4 );
		$start  = new \WP_REST_Request( 'POST', '/crossover/v1/queue' );
		$start->set_body_params(
			array(
				'action' => 'convert',
				'ids'    => array( $secret ),
			)
		);
		rest_do_request( $start );
		$answer = self::request( 'POST', '/queue/step' )->get_data();
		remove_filter( 'map_meta_cap', $filter, 10 );
		self::assertCount( 1, $answer['failed'] );
		self::assertStringNotContainsString( 'Secret', wp_json_encode( $answer ) );
	}

	/**
	 * Unknown widgets are printed the way a visitor sees them, and the user is the same afterwards.
	 */
	public function test_widgets_are_read_as_visitor(): void {
		$user = get_current_user_id();
		self::assertSame( 0, Fallback::as_visitor( 'get_current_user_id' ) );
		self::assertSame( $user, get_current_user_id() );
	}

	/**
	 * The content of a protected page, or of anything that is not a template, never becomes a public pattern.
	 */
	public function test_protected_templates(): void {
		$words = array( widget( 'heading', array( 'title' => 'Guest list' ) ) );
		foreach (
			array(
				array(
					'post_type'     => 'elementor_library',
					'post_password' => 'secret',
				),
				array(
					'post_type'     => 'page',
					'post_password' => 'secret',
				),
				array( 'post_type' => 'page' ),
			) as $fields
		) {
			$template = $this->page( $words, $fields );
			$draft    = self::migrator()->draft( $this->page( array( widget( 'template', array( 'template_id' => (string) $template ) ) ) ) );
			self::assertNotContains( 'core/block', self::names( get_post_field( 'post_content', $draft, 'raw' ) ) );
		}
		self::assertCount(
			0,
			get_posts(
				array(
					'post_type' => 'wp_block',
					's'         => '"Guest list"',
				)
			)
		);
	}

	/**
	 * CSS that an administrator wrote on a block survives when somebody without that right puts the page live.
	 */
	public function test_block_css_survives(): void {
		$id    = $this->page( array( widget( 'heading', array( 'title' => 'Words' ) ) ) );
		$draft = self::migrator()->draft( $id );
		$block = '<!-- wp:paragraph {"style":{"css":"color:red"}} --><p class="has-custom-css">Words</p><!-- /wp:paragraph -->';
		wp_update_post(
			array(
				'ID'           => $draft,
				'post_content' => wp_slash( $block ),
			)
		);
		$this->be( 'editor' );
		$filter = static fn( $caps, $cap ) => in_array( $cap, array( 'unfiltered_html', 'edit_css' ), true ) ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $filter, 10, 2 );
		do_action( 'set_current_user' );
		try {
			self::assertTrue( self::migrator()->apply( $id ) );
			self::assertSame( $block, get_post_field( 'post_content', $id, 'raw' ) );
			self::assertTrue( self::migrator()->rollback( $id ) );
			self::assertSame( 'trash', get_post_status( $draft ) );
			self::assertSame( $block, get_post_field( 'post_content', $draft, 'raw' ) );
		} finally {
			remove_filter( 'map_meta_cap', $filter );
		}
	}
}
