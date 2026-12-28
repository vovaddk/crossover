<?php
/**
 * Drafts, going live and coming back.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use Crossover\Run\Migrator;
use Crossover\Style\GlobalStyles;
use function Crossover\Tests\Pages\container;
use function Crossover\Tests\Pages\widget;

/**
 * The promise of the plugin: nothing is lost and everything can be taken back.
 */
final class MigratorTest extends TestCase {

	/**
	 * Page with a colour that becomes a preset.
	 */
	private function sample(): int {
		$heading = static fn( $title ) => widget(
			'heading',
			array(
				'title'       => $title,
				'title_color' => '#a1b2c3',
			)
		);
		return $this->page( array( container( array(), array( $heading( 'One' ), $heading( 'Two' ), $heading( 'Three' ) ) ) ) );
	}

	/**
	 * Everything stored for a post.
	 *
	 * @param int $id Post.
	 * @return array<int, mixed>
	 */
	private static function snapshot( int $id ): array {
		wp_cache_flush();
		$post = get_post( $id, ARRAY_A );
		unset( $post['post_modified'], $post['post_modified_gmt'] );
		$meta = get_post_meta( $id );
		unset( $meta['_edit_lock'], $meta['_edit_last'] );
		foreach ( array_keys( $meta ) as $key ) {
			// Files and caches that Elementor writes whenever it prints a page.
			if ( 0 === strpos( $key, '_elementor_' ) && ! in_array( $key, array( '_elementor_data', '_elementor_edit_mode', '_elementor_version', '_elementor_page_settings' ), true ) ) {
				unset( $meta[ $key ] );
			}
		}
		ksort( $meta );
		return array( $post, $meta );
	}

	/**
	 * A draft appears, the page does not change, a second run uses the same draft.
	 */
	public function test_draft_leaves_the_page_alone(): void {
		$id     = $this->sample();
		$before = self::snapshot( $id );
		$draft  = self::migrator()->draft( $id );
		self::assertIsInt( $draft );
		self::assertSame( 'draft', get_post_status( $draft ) );
		$after = self::snapshot( $id );
		unset( $after[1][ Migrator::REPORT ] );
		self::assertSame( $before, $after );

		$content = get_post_field( 'post_content', $draft, 'raw' );
		self::assertSame( $draft, self::migrator()->draft( $id ) );
		self::assertSame( $content, get_post_field( 'post_content', $draft, 'raw' ) );
	}

	/**
	 * After going live and back the page is the same to the last character.
	 */
	public function test_apply_and_rollback(): void {
		$id      = $this->sample();
		$before  = self::snapshot( $id );
		$styles  = json_decode( GlobalStyles::stored(), true );
		$address = get_permalink( $id );
		$draft   = self::migrator()->draft( $id );
		self::assertStringContainsString( '#a1b2c3', GlobalStyles::stored() );

		self::assertTrue( self::migrator()->apply( $id ) );
		self::assertSame( get_post_field( 'post_content', $draft, 'raw' ), get_post_field( 'post_content', $id, 'raw' ) );
		self::assertSame( $address, get_permalink( $id ) );
		self::assertSame( '', get_post_meta( $id, '_elementor_edit_mode', true ) );
		self::assertNotSame( '', get_post_meta( $id, '_elementor_data', true ) );
		self::assertSame( 'crossover_applied', self::migrator()->draft( $id )->get_error_code() );
		self::assertSame( 'crossover_applied', self::migrator()->apply( $id )->get_error_code() );

		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertSame( $before, self::snapshot( $id ) );
		self::assertNull( get_post( $draft ) );
		self::assertSame( $styles['settings'] ?? array(), json_decode( GlobalStyles::stored(), true )['settings'] ?? array() );
		self::assertSame( 'crossover_nothing', self::migrator()->rollback( $id )->get_error_code() );
	}

	/**
	 * Work of a person is never overwritten or deleted.
	 */
	public function test_edited_draft_is_kept(): void {
		$id    = $this->sample();
		$draft = self::migrator()->draft( $id );
		wp_update_post(
			array(
				'ID'           => $draft,
				'post_content' => '<!-- wp:paragraph --><p>Mine</p><!-- /wp:paragraph -->',
			)
		);
		self::assertSame( 'crossover_edited', self::migrator()->draft( $id )->get_error_code() );
		self::assertStringContainsString( 'Mine', get_post_field( 'post_content', $draft, 'raw' ) );
		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertSame( 'trash', get_post_status( $draft ) );
	}

	/**
	 * Changes made while the blocks were live survive the way back in the trash.
	 */
	public function test_live_edits_are_kept(): void {
		$id    = $this->sample();
		$draft = self::migrator()->draft( $id );
		self::migrator()->apply( $id );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => '<!-- wp:paragraph --><p>Written later</p><!-- /wp:paragraph -->',
			)
		);
		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertNull( get_post( $draft ), 'Nobody has touched the draft itself' );
		self::assertCount( 1, self::trashed( 'Written later' ) );
	}

	/**
	 * A preset stays while another page uses it, and goes with the last one.
	 */
	public function test_shared_presets(): void {
		$first  = $this->sample();
		$second = $this->sample();
		self::migrator()->draft( $first );
		self::migrator()->draft( $second );
		self::assertSame( 1, substr_count( GlobalStyles::stored(), '"color":"#a1b2c3"' ) );
		self::migrator()->rollback( $first );
		self::assertStringContainsString( '#a1b2c3', GlobalStyles::stored() );
		self::migrator()->rollback( $second );
		self::assertStringNotContainsString( '#a1b2c3', GlobalStyles::stored() );
	}

	/**
	 * Deleting a page for good also removes its presets, but not before the draft that uses them is gone too.
	 */
	public function test_deleted_page_is_forgotten(): void {
		$id    = $this->sample();
		$draft = self::migrator()->draft( $id );
		wp_delete_post( $id, true );
		self::assertStringContainsString( '#a1b2c3', GlobalStyles::stored() );
		wp_delete_post( $draft, true );
		self::assertStringNotContainsString( '#a1b2c3', GlobalStyles::stored() );
	}

	/**
	 * A saved template used by two pages becomes one synced pattern.
	 */
	public function test_templates_become_patterns(): void {
		$template = $this->page(
			array( widget( 'heading', array( 'title' => 'Shared part' ) ) ),
			array(
				'post_type'  => 'elementor_library',
				'post_title' => 'Shared',
			)
		);
		$use      = fn() => $this->page( array( container( array(), array( widget( 'template', array( 'template_id' => (string) $template ) ) ) ) ) );
		$first    = $use();
		$second   = $use();
		$refs     = array();
		foreach ( array( $first, $second ) as $id ) {
			$draft  = self::migrator()->draft( $id );
			$refs[] = self::block( get_post_field( 'post_content', $draft, 'raw' ), 'core/block' )['attrs']['ref'];
		}
		self::assertSame( $refs[0], $refs[1] );
		self::assertStringContainsString( 'Shared part', get_post_field( 'post_content', $refs[0], 'raw' ) );
		self::migrator()->rollback( $first );
		self::assertNotNull( get_post( $refs[0] ) );
		self::migrator()->rollback( $second );
		self::assertNull( get_post( $refs[0] ) );
	}

	/**
	 * A page template that is not in the theme any more stops neither the way there nor the way back.
	 */
	public function test_unknown_template(): void {
		$id = $this->sample();
		update_post_meta( $id, '_wp_page_template', 'gone/old-theme.php' );
		$before = self::snapshot( $id );
		$draft  = self::migrator()->draft( $id );
		self::assertSame( 'default', get_post_meta( $draft, '_wp_page_template', true ) );
		self::assertTrue( self::migrator()->apply( $id ) );
		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertSame( $before, self::snapshot( $id ) );
	}

	/**
	 * The additional CSS of the site survives a rollback by somebody who may not write CSS.
	 */
	public function test_site_css_survives(): void {
		$author = $this->be( 'author' );
		$id     = $this->page(
			array_fill(
				0,
				3,
				widget(
					'heading',
					array(
						'title'       => 'Mine',
						'title_color' => '#a1b2c3',
					)
				)
			),
			array(
				'post_type'   => 'post',
				'post_author' => $author,
			)
		);
		$this->be( 'administrator' );
		GlobalStyles::change( static fn( $data ) => array_merge( $data, array( 'styles' => array( 'css' => '.shop > a { color: red; }' ) ) ) );
		self::migrator()->draft( $id );
		self::assertStringContainsString( '#a1b2c3', GlobalStyles::stored() );
		foreach ( array( $author, 0 ) as $user ) {
			wp_set_current_user( $user );
			kses_init();
			if ( $user ) {
				self::assertTrue( self::migrator()->rollback( $id ) );
			} else {
				wp_delete_post( $id, true );
			}
			self::assertSame( '.shop > a { color: red; }', json_decode( GlobalStyles::stored(), true )['styles']['css'] );
			self::assertStringNotContainsString( '#a1b2c3', GlobalStyles::stored() );
		}
	}

	/**
	 * Edits in the draft and edits on the live page are different work, and both are kept.
	 */
	public function test_both_edits_are_kept(): void {
		$id    = $this->sample();
		$draft = self::migrator()->draft( $id );
		self::migrator()->apply( $id );
		$write = static fn( $post, $text ) => wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => "<!-- wp:paragraph --><p>$text</p><!-- /wp:paragraph -->",
			)
		);
		$write( $draft, 'Written in the draft' );
		$write( $id, 'Written on the page' );
		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertStringContainsString( 'Written in the draft', get_post_field( 'post_content', $draft, 'raw' ) );
		self::assertCount( 1, self::trashed( 'Written on the page' ) );
	}

	/**
	 * A draft that was published by hand is a page of its own: neither a new run nor a rollback touches it.
	 */
	public function test_published_draft_is_left_alone(): void {
		$id    = $this->sample();
		$draft = self::migrator()->draft( $id );
		wp_publish_post( $draft );
		$next = self::migrator()->draft( $id );
		self::assertNotSame( $draft, $next );
		self::assertSame( 'publish', get_post_status( $draft ) );
		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertSame( 'publish', get_post_status( $draft ) );
		// It still uses the colour, so the colour stays as well.
		self::assertStringContainsString( '#a1b2c3', GlobalStyles::stored() );
	}

	/**
	 * A draft of a protected page is protected too.
	 */
	public function test_password_is_kept(): void {
		$id = $this->sample();
		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'guest-list',
			)
		);
		self::assertSame( 'guest-list', get_post( self::migrator()->draft( $id ) )->post_password );
	}

	/**
	 * An old draft that leaves the trash does not take the presets of the current one with it.
	 */
	public function test_old_draft_in_the_trash(): void {
		$id    = $this->sample();
		$first = self::migrator()->draft( $id );
		wp_trash_post( $first );
		$second = self::migrator()->draft( $id );
		self::assertNotSame( $first, $second );
		wp_delete_post( $first, true );
		self::assertStringContainsString( '#a1b2c3', GlobalStyles::stored() );
		self::assertIsArray( Migrator::report( $id ) );
	}

	/**
	 * Types that are hidden from the search get one draft as well, not a new one each time.
	 */
	public function test_hidden_type(): void {
		register_post_type(
			'landing',
			array(
				'public'              => true,
				'exclude_from_search' => true,
			)
		);
		try {
			$id    = $this->page( array( widget( 'heading', array( 'title' => 'Hidden' ) ) ), array( 'post_type' => 'landing' ) );
			$draft = self::migrator()->draft( $id );
			self::assertSame( $draft, self::migrator()->draft( $id ) );
			self::assertSame( $draft, Migrator::draft_of( $id ) );
		} finally {
			unregister_post_type( 'landing' );
		}
	}

	/**
	 * Changes made in Elementor after the conversion are not lost silently.
	 */
	public function test_stale_draft(): void {
		$id = $this->sample();
		self::migrator()->draft( $id );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( array( widget( 'heading', array( 'title' => 'Newer' ) ) ) ) ) );
		self::assertSame( 'crossover_stale', self::migrator()->apply( $id )->get_error_code() );
		self::assertSame( '', get_post_meta( $id, Migrator::BACKUP, true ) );
		self::assertTrue( self::migrator()->apply( $id, true ) );
	}

	/**
	 * A new title is work of a person too.
	 */
	public function test_edited_title(): void {
		$id    = $this->sample();
		$draft = self::migrator()->draft( $id );
		self::assertFalse( Migrator::is_edited( $draft ) );
		wp_update_post(
			array(
				'ID'         => $draft,
				'post_title' => 'A better title',
			)
		);
		self::assertSame( 'crossover_edited', self::migrator()->draft( $id )->get_error_code() );
	}

	/**
	 * Patterns inside patterns belong to every page, follow the template, and stay while anything uses them.
	 */
	public function test_nested_patterns(): void {
		$library = array( 'post_type' => 'elementor_library' );
		$use     = static fn( $id ) => widget( 'template', array( 'template_id' => (string) $id ) );
		$inner   = $this->page( array( widget( 'heading', array( 'title' => 'Inner words' ) ) ), $library );
		$outer   = $this->page( array( widget( 'heading', array( 'title' => 'Outer words' ) ), $use( $inner ) ), $library );
		$first   = $this->page( array( $use( $outer ) ) );
		$second  = $this->page( array( $use( $outer ) ) );
		$ref     = static fn( $post ) => self::block( get_post_field( 'post_content', $post, 'raw' ), 'core/block' )['attrs']['ref'];
		$big     = $ref( self::migrator()->draft( $first ) );
		$small   = $ref( $big );
		self::migrator()->draft( $second );
		self::migrator()->rollback( $first );
		self::assertNotNull( get_post( $big ) );
		self::assertNotNull( get_post( $small ) );

		update_post_meta( $outer, '_elementor_data', wp_slash( wp_json_encode( array( widget( 'heading', array( 'title' => 'Changed words' ) ), $use( $inner ) ) ) ) );
		self::migrator()->draft( $second );
		self::assertStringContainsString( 'Changed words', get_post_field( 'post_content', $big, 'raw' ) );

		$own = '<!-- wp:block {"ref":' . $small . '} /--><!-- wp:paragraph --><p>Own words</p><!-- /wp:paragraph -->';
		wp_update_post(
			array(
				'ID'           => $big,
				'post_content' => $own,
			)
		);
		update_post_meta( $outer, '_elementor_data', wp_slash( wp_json_encode( array( widget( 'heading', array( 'title' => 'Third words' ) ), $use( $inner ) ) ) ) );
		self::migrator()->draft( $second );
		self::assertSame( $own, get_post_field( 'post_content', $big, 'raw' ), 'Work of a person stays' );
		self::assertContains( 'outdated', array_column( Migrator::report( $second )['elements'][0]['notes'], 0 ) );
		Migrator::seal( $big );

		$note = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_title'   => 'By hand',
				'post_content' => '<!-- wp:block {"ref":' . $small . '} /-->',
			)
		);
		self::migrator()->rollback( $second );
		self::assertNull( get_post( $big ) );
		self::assertNotNull( get_post( $small ), 'A post still shows it' );
		self::assertIsInt( $note );
	}

	/**
	 * What is lost inside a saved template is in the report of the page.
	 */
	public function test_losses_in_templates(): void {
		$template = $this->page( array( widget( 'fancy-thing', array( 'title' => 'Words' ) ) ), array( 'post_type' => 'elementor_library' ) );
		$id       = $this->page( array( widget( 'template', array( 'template_id' => (string) $template ) ) ) );
		self::migrator()->draft( $id );
		$element = Migrator::report( $id )['elements'][0];
		self::assertSame( 'none', $element['status'] );
		self::assertContains( 'inside', array_column( $element['notes'], 0 ) );
	}

	/**
	 * Posts in the trash with a text.
	 *
	 * @param string $text Text.
	 * @return \WP_Post[]
	 */
	private static function trashed( string $text ): array {
		return get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
				's'           => '"' . $text . '"',
			)
		);
	}

	/**
	 * Going live that was cut off in the middle can be finished, and the way back still leads to the original.
	 */
	public function test_goes_on_after_a_crash(): void {
		$id     = $this->sample();
		$before = self::snapshot( $id );
		$draft  = self::migrator()->draft( $id );
		$crash  = static function ( $post_id ) use ( $id ) {
			if ( $post_id === $id ) {
				throw new \RuntimeException( 'Another plugin failed' );
			}
		};
		add_action( 'save_post', $crash );
		try {
			self::migrator()->apply( $id );
			self::fail( 'The other plugin has not stopped it' );
		} catch ( \RuntimeException $error ) {
			self::assertSame( 'Another plugin failed', $error->getMessage() );
		}
		remove_action( 'save_post', $crash );
		self::assertSame( 'draft', Migrator::state( $id )['state'] );
		self::assertTrue( self::migrator()->apply( $id ) );
		self::assertSame( 'applied', Migrator::state( $id )['state'] );
		self::assertSame( get_post_field( 'post_content', $draft, 'raw' ), get_post_field( 'post_content', $id, 'raw' ) );
		self::assertTrue( self::migrator()->rollback( $id ) );
		self::assertSame( $before, self::snapshot( $id ) );
	}

	/**
	 * Reading the old page for the comparison leaves no files of Elementor behind, and does not touch those it has.
	 */
	public function test_caches_of_elementor(): void {
		$made = $this->sample();
		self::migrator()->draft( $made );
		self::assertNotNull( Migrator::report( $made )['content'], 'Elementor has printed the page' );
		self::assertSame( '', get_post_meta( $made, '_elementor_css', true ) );
		self::assertSame( '', get_post_meta( $made, '_elementor_element_cache', true ) );

		$kept = $this->sample();
		$css  = \Elementor\Core\Files\CSS\Post::create( $kept );
		$css->update();
		$before = get_post_meta( $kept, '_elementor_css', true );
		self::assertNotSame( '', $before );
		self::migrator()->draft( $kept );
		self::assertSame( $before, get_post_meta( $kept, '_elementor_css', true ) );
		$css->delete();
	}

	/**
	 * Presets go from the styles of the theme they were made for, whichever theme is active now.
	 */
	public function test_other_theme(): void {
		$id = $this->sample();
		self::migrator()->draft( $id );
		$other = static fn() => 'another-theme';
		add_filter( 'stylesheet', $other );
		GlobalStyles::forget_cache();
		self::assertTrue( self::migrator()->rollback( $id ) );
		remove_filter( 'stylesheet', $other );
		GlobalStyles::forget_cache();
		wp_cache_flush();
		self::assertStringNotContainsString( '#a1b2c3', GlobalStyles::stored() );
	}

	/**
	 * A converted template does not change pages that are live, and stays while a widget area shows it.
	 */
	public function test_live_patterns(): void {
		$words    = static fn( $text ) => wp_slash( wp_json_encode( array( widget( 'heading', array( 'title' => $text ) ) ) ) );
		$template = $this->page( array(), array( 'post_type' => 'elementor_library' ) );
		update_post_meta( $template, '_elementor_data', $words( 'First words' ) );
		$use    = array( widget( 'template', array( 'template_id' => (string) $template ) ) );
		$first  = $this->page( $use );
		$second = $this->page( $use );
		$ref    = self::block( get_post_field( 'post_content', self::migrator()->draft( $first ), 'raw' ), 'core/block' )['attrs']['ref'];
		self::migrator()->apply( $first );

		update_post_meta( $template, '_elementor_data', $words( 'Second words' ) );
		self::migrator()->draft( $second );
		self::assertStringContainsString( 'First words', get_post_field( 'post_content', $ref, 'raw' ) );
		self::assertContains( 'outdated', array_column( Migrator::report( $second )['elements'][0]['notes'], 0 ) );

		update_option( 'widget_block', array( 2 => array( 'content' => '<!-- wp:block {"ref":' . $ref . '} /-->' ) ) );
		self::migrator()->rollback( $second );
		self::migrator()->rollback( $first );
		self::assertNotNull( get_post( $ref ) );
	}
}
