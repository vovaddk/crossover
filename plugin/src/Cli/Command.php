<?php
/**
 * Command line.
 *
 * @package Crossover
 */

namespace Crossover\Cli;

use Crossover\Plugin;
use Crossover\Report\Reasons;
use Crossover\Run\Migrator;
use Crossover\Run\Pages;
use Crossover\Run\Queue;
use Crossover\Style\GlobalStyles;
use Crossover\Style\SiteLook;

defined( 'ABSPATH' ) || exit;

/**
 * Turns Elementor pages into blocks.
 *
 * Every command works with the rights of the user given with --user.
 */
final class Command extends \WP_CLI_Command {

	/**
	 * Lists Elementor pages and what has been done with them.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : How to print.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - ids
	 * ---
	 *
	 * @param string[]              $args  Arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function status( $args, $assoc ): void {
		$this->need_user();
		$rows = array();
		foreach ( Pages::all() as $id ) {
			$state  = Migrator::state( $id );
			$counts = $state['totals']['widget'] ?? null;
			$rows[] = array(
				'ID'          => $id,
				'title'       => get_the_title( $id ),
				'state'       => $state['state'],
				'draft'       => $state['draft'] ? $state['draft'] : '',
				'exact'       => $counts['exact'] ?? '',
				'approximate' => $counts['approximate'] ?? '',
				'none'        => $counts['none'] ?? '',
			);
		}
		if ( 'ids' === $assoc['format'] ) {
			\WP_CLI::line( implode( ' ', array_column( $rows, 'ID' ) ) );
			return;
		}
		\WP_CLI\Utils\format_items( $assoc['format'], $rows, array( 'ID', 'title', 'state', 'draft', 'exact', 'approximate', 'none' ) );
	}

	/**
	 * Writes a draft with blocks for each page. The Elementor pages are not changed.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Pages.
	 *
	 * [--all]
	 * : All Elementor pages.
	 *
	 * [--resume]
	 * : Go on with the list that was interrupted.
	 *
	 * [--force]
	 * : Overwrite drafts that somebody has edited. Only with ids.
	 *
	 * [--dry-run]
	 * : Print the blocks of one page and save nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp crossover convert 42 --user=admin
	 *     wp crossover convert --all --user=admin
	 *     wp crossover convert --resume --user=admin
	 *
	 * @param string[]            $args  Pages.
	 * @param array<string, bool> $assoc Options.
	 */
	public function convert( $args, $assoc ): void {
		$this->need_user();
		if ( ! empty( $assoc['dry-run'] ) ) {
			if ( ! isset( $args[0] ) || ! current_user_can( 'edit_post', (int) $args[0] ) ) {
				\WP_CLI::error( 'Name one page that you may edit.' );
			}
			$conversion = Plugin::migrator()->preview( (int) $args[0] );
			if ( is_wp_error( $conversion ) ) {
				\WP_CLI::error( $conversion );
			}
			\WP_CLI::line( $conversion->content );
			return;
		}
		if ( $args && ! empty( $assoc['force'] ) ) {
			$this->force( $args, static fn( $id ) => Plugin::migrator()->draft( $id, true ) );
			return;
		}
		$this->run( 'convert', $args, $assoc );
	}

	/**
	 * Puts converted pages live. The address and the id of a page stay the same.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Pages.
	 *
	 * [--all]
	 * : All converted pages.
	 *
	 * [--resume]
	 * : Go on with the list that was interrupted.
	 *
	 * [--force]
	 * : Also when the page was changed in Elementor after the conversion. Only with ids.
	 *
	 * @param string[]            $args  Pages.
	 * @param array<string, bool> $assoc Options.
	 */
	public function apply( $args, $assoc ): void {
		$this->need_user();
		if ( $args && ! empty( $assoc['force'] ) ) {
			$this->force( $args, static fn( $id ) => Plugin::migrator()->apply( $id, true ) );
			return;
		}
		$this->run( 'apply', $args, $assoc, 'draft' );
	}

	/**
	 * Takes everything back: the Elementor page, the draft and the presets.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Pages.
	 *
	 * [--all]
	 * : All converted pages.
	 *
	 * [--resume]
	 * : Go on with the list that was interrupted.
	 *
	 * @param string[]            $args  Pages.
	 * @param array<string, bool> $assoc Options.
	 */
	public function rollback( $args, $assoc ): void {
		$this->need_user();
		$this->run( 'rollback', $args, $assoc, 'any' );
	}

	/**
	 * Prints the report of a page.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Page.
	 *
	 * [--all]
	 * : Also elements that were converted exactly.
	 *
	 * [--format=<format>]
	 * : How to print.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param string[]              $args  Page.
	 * @param array<string, string> $assoc Options.
	 */
	public function report( $args, $assoc ): void {
		$this->need_user();
		$id     = (int) $args[0];
		$report = current_user_can( 'edit_post', $id ) ? Migrator::report( $id ) : null;
		if ( ! $report ) {
			\WP_CLI::error( 'There is no report. Convert the page first.' );
		}
		if ( 'json' === $assoc['format'] ) {
			\WP_CLI::line( (string) wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		$rows = array();
		foreach ( $report['elements'] as $element ) {
			if ( 'exact' === $element['status'] && empty( $assoc['all'] ) ) {
				continue;
			}
			$rows[] = array(
				'element' => $element['type'],
				'title'   => $element['title'],
				'result'  => $element['status'],
				'reasons' => implode( ' ', array_map( static fn( $note ) => Reasons::text( $note[0], $note[1] ), $element['notes'] ) ),
			);
		}
		if ( $rows ) {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'element', 'title', 'result', 'reasons' ) );
		}
		foreach ( $report['page'] as $note ) {
			\WP_CLI::line( Reasons::text( $note[0], $note[1] ) );
		}
		$counts = $report['totals']['widget'];
		\WP_CLI::line( sprintf( 'Widgets: %d exact, %d approximate, %d not converted.', $counts['exact'], $counts['approximate'], $counts['none'] ) );
		$content = $report['content'] ?? null;
		if ( ! $content ) {
			\WP_CLI::warning( 'The texts were not compared, because Elementor could not print the page.' );
			return;
		}
		\WP_CLI::line( sprintf( 'Words kept: %d of %d.', $content['words'][1], $content['words'][0] ) );
		foreach ( array_filter( $content['missing'] ) as $kind => $items ) {
			\WP_CLI::line( sprintf( 'Only on the old page, %s: %s', $kind, implode( ' | ', $items ) ) );
		}
	}

	/**
	 * Prints the presets that the converted pages use, ready to paste into a theme.json file.
	 *
	 * @subcommand theme-json
	 */
	public function theme_json(): void {
		$this->need_user();
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			\WP_CLI::error( 'You are not allowed to read the global styles.' );
		}
		\WP_CLI::line( (string) wp_json_encode( GlobalStyles::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Copies body, link and heading styles of the Elementor site settings into the global styles.
	 *
	 * This changes the look of the whole site.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : What to do.
	 * ---
	 * options:
	 *   - show
	 *   - adopt
	 *   - restore
	 * ---
	 *
	 * @subcommand site-look
	 *
	 * @param string[] $args Action.
	 */
	public function site_look( $args ): void {
		$this->need_user();
		if ( 'show' === $args[0] ) {
			foreach ( SiteLook::values() as list( $path, $value ) ) {
				\WP_CLI::line( implode( '.', $path ) . ': ' . $value );
			}
			return;
		}
		$result = 'adopt' === $args[0] ? SiteLook::adopt() : SiteLook::restore();
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result );
		}
		\WP_CLI::success( 'adopt' === $args[0] ? sprintf( '%d values were copied.', $result ) : 'The old styles are back.' );
	}

	/**
	 * Lists widgets that have a converter.
	 */
	public function converters(): void {
		foreach ( Plugin::converters()->names() as $name ) {
			\WP_CLI::line( $name );
		}
	}

	/**
	 * Does something with each page although there is a reason not to.
	 *
	 * @param string[] $ids  Pages.
	 * @param callable $work Receives the id.
	 */
	private function force( array $ids, callable $work ): void {
		$failed = 0;
		foreach ( $ids as $id ) {
			$result  = $work( (int) $id );
			$failed += is_wp_error( $result ) ? 1 : 0;
			$this->tell( (int) $id, $result );
		}
		$this->finish( count( $ids ) - $failed, $failed );
	}

	/**
	 * Works through a list and shows each page.
	 *
	 * @param string              $action Action.
	 * @param string[]            $args   Pages.
	 * @param array<string, bool> $assoc  Options.
	 * @param string              $state  State a page needs for `--all`: empty for every page, `any` for every touched page.
	 */
	private function run( string $action, array $args, array $assoc, string $state = '' ): void {
		$queue = new Queue( Plugin::migrator() );
		if ( ! empty( $assoc['resume'] ) ) {
			$list = $queue->get();
			if ( ! $list || $list['action'] !== $action || Queue::is_finished( $list ) ) {
				\WP_CLI::error( 'There is no interrupted list for this command.' );
			}
		} else {
			$ids = array_map( 'intval', $args );
			if ( ! $ids && ! empty( $assoc['all'] ) ) {
				$ids = array_filter(
					Pages::all(),
					static function ( $id ) use ( $state ) {
						$found = Migrator::state( $id )['state'];
						return '' === $state ? 'applied' !== $found : ( 'any' === $state ? 'none' !== $found : $state === $found );
					}
				);
			} elseif ( ! $ids ) {
				\WP_CLI::error( 'Name the pages, or use --all.' );
			}
			$queue->start( $action, $ids );
		}
		do {
			$list = $queue->step( 30.0, array( $this, 'tell' ) );
			if ( is_wp_error( $list ) ) {
				\WP_CLI::error( $list );
			}
			$is_waiting = ! Queue::is_finished( $list );
			if ( $is_waiting ) {
				// Long lists must not collect every page in memory.
				\WP_CLI\Utils\wp_clear_object_cache();
				sleep( 1 );
			}
		} while ( $is_waiting );
		$queue->clear();
		$this->finish( $list['done'], count( $list['failed'] ) );
	}

	/**
	 * Prints the result of one page.
	 *
	 * @param int                $id     Page.
	 * @param int|true|\WP_Error $result Result.
	 */
	public function tell( int $id, $result ): void {
		$title = get_the_title( $id );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::warning( sprintf( '%d %s: %s', $id, $title, $result->get_error_message() ) );
			return;
		}
		$counts = Migrator::state( $id )['totals']['widget'] ?? null;
		\WP_CLI::line( sprintf( '%d %s%s', $id, $title, $counts ? sprintf( ': %d exact, %d approximate, %d not converted', $counts['exact'], $counts['approximate'], $counts['none'] ) : '' ) );
	}

	/**
	 * Last line.
	 *
	 * @param int $done   Pages without an error.
	 * @param int $failed Pages with an error.
	 */
	private function finish( int $done, int $failed ): void {
		$text = sprintf( '%d done, %d failed.', $done, $failed );
		if ( $failed ) {
			\WP_CLI::error( $text );
		}
		\WP_CLI::success( $text );
	}

	/**
	 * Stops when no user is given: without one nothing may be edited, and the reason would be hard to guess.
	 */
	private function need_user(): void {
		if ( ! get_current_user_id() ) {
			\WP_CLI::error( 'Add --user=<login>. The command works with the rights of that user.' );
		}
	}
}
