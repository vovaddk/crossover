<?php
/**
 * Base of all tests.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use Crossover\Elementor\Page;
use Crossover\Plugin;
use Crossover\Run\Conversion;
use Crossover\Run\Migrator;
use Crossover\Run\Patterns;

/**
 * Every test runs in a database transaction that is taken back.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase {

	/**
	 * Starts clean.
	 */
	protected function setUp(): void {
		global $wpdb;
		wp_cache_flush();
		\WP_Theme_JSON_Resolver::clean_cached_data();
		$wpdb->query( 'START TRANSACTION' );
		$this->be( 'administrator' );
		// Notices from the code of the plugin are failures; those of WordPress and Elementor are not ours.
		$before = set_error_handler(
			static function ( $level, $message, $file, $line ) use ( &$before ) {
				if ( 0 === strpos( wp_normalize_path( $file ), wp_normalize_path( (string) realpath( CROSSOVER_DIR ) ) . '/' ) && ( error_reporting() & $level ) ) {
					throw new \ErrorException( esc_html( $message ), 0, (int) $level, esc_html( $file ), (int) $line );
				}
				return $before ? $before( $level, $message, $file, $line ) : false;
			}
		);
	}

	/**
	 * Takes everything back.
	 */
	protected function tearDown(): void {
		global $wpdb;
		restore_error_handler();
		$wpdb->query( 'ROLLBACK' );
		wp_cache_flush();
		wp_set_current_user( 0 );
		kses_init();
	}

	/**
	 * Signs a new user in.
	 *
	 * @param string $role Role.
	 */
	protected function be( string $role ): int {
		$user = wp_insert_user(
			array(
				'user_login' => 'test-' . $role . '-' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);
		self::assertIsInt( $user );
		wp_set_current_user( $user );
		kses_init();
		return $user;
	}

	/**
	 * Saves an Elementor page without Elementor, so the data arrives exactly as given.
	 *
	 * @param array<int, mixed>    $elements Elements.
	 * @param array<string, mixed> $fields   Fields of the post.
	 */
	protected function page( array $elements, array $fields = array() ): int {
		$id = wp_insert_post(
			$fields + array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Test page',
				'post_content' => 'Old text \\\\ with a backslash',
			),
			true
		);
		self::assertIsInt( $id );
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		return $id;
	}

	/**
	 * Converts elements in memory.
	 *
	 * @param array<string, mixed> ...$elements Elements.
	 */
	protected function convert( array ...$elements ): Conversion {
		$page = Page::load( $this->page( $elements ) );
		self::assertInstanceOf( Page::class, $page );
		return Conversion::of( $page, Plugin::converters(), Patterns::known( $page->elements ) );
	}

	/**
	 * Names of all blocks in a content, outermost first.
	 *
	 * @param string $content Content.
	 * @return string[]
	 */
	protected static function names( string $content ): array {
		$names = array();
		self::walk(
			parse_blocks( $content ),
			static function ( $block ) use ( &$names ) {
				$names[] = $block['blockName'];
			}
		);
		return $names;
	}

	/**
	 * First block with a name.
	 *
	 * @param string $content Content.
	 * @param string $name    Name.
	 * @return array<string, mixed>
	 */
	protected static function block( string $content, string $name ): array {
		$found = null;
		self::walk(
			parse_blocks( $content ),
			static function ( $block ) use ( &$found, $name ) {
				if ( null === $found && $name === $block['blockName'] ) {
					$found = $block;
				}
			}
		);
		self::assertNotNull( $found, "There is no $name in\n$content" );
		return $found;
	}

	/**
	 * Visits all blocks; text between blocks would be a "classic" block in the editor, so it is an error.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @param callable                         $visit  Receives each block.
	 */
	protected static function walk( array $blocks, callable $visit ): void {
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				self::assertSame( '', trim( $block['innerHTML'] ) );
				continue;
			}
			$visit( $block );
			self::walk( $block['innerBlocks'], $visit );
		}
	}

	/**
	 * Status and reason codes of a widget in a report.
	 *
	 * @param Conversion $conversion Conversion.
	 * @param string     $type       Widget.
	 * @return array{0: string, 1: string[]}
	 */
	protected static function result( Conversion $conversion, string $type ): array {
		foreach ( $conversion->report['elements'] as $element ) {
			if ( $type === $element['type'] ) {
				return array( $element['status'], array_column( $element['notes'], 0 ) );
			}
		}
		self::fail( "The report does not mention $type" );
	}

	/**
	 * Does the writing.
	 */
	protected static function migrator(): Migrator {
		return Plugin::migrator();
	}
}
