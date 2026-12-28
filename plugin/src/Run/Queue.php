<?php
/**
 * Works through many pages in small steps.
 *
 * @package Crossover
 */

namespace Crossover\Run;

defined( 'ABSPATH' ) || exit;

/**
 * Every person has one list of their own. Its position is saved after every page, so a closed browser, a timeout or
 * a crash costs one page at most.
 */
final class Queue {

	/**
	 * User option with the list. Each site of a network has its own.
	 */
	const META = 'crossover_queue';

	/**
	 * What can be done with many pages.
	 */
	const ACTIONS = array( 'convert', 'apply', 'rollback' );

	/**
	 * Attempts for a page that kills PHP, before it is skipped.
	 */
	const TRIES = 2;

	/**
	 * Does the work.
	 *
	 * @var Migrator
	 */
	private $migrator;

	/**
	 * Owner.
	 *
	 * @var int
	 */
	private $user;

	/**
	 * Builds the queue of the current user.
	 *
	 * @param Migrator $migrator Does the work.
	 */
	public function __construct( Migrator $migrator ) {
		$this->migrator = $migrator;
		$this->user     = get_current_user_id();
	}

	/**
	 * Starts a new list; an unfinished one is dropped.
	 *
	 * @param string $action One of ACTIONS.
	 * @param int[]  $ids    Pages.
	 * @return array<string, mixed>
	 */
	public function start( string $action, array $ids ): array {
		return $this->save(
			array(
				// Tells a running step that its list was replaced meanwhile.
				'key'    => wp_generate_password( 12, false ),
				'action' => in_array( $action, self::ACTIONS, true ) ? $action : 'convert',
				'ids'    => array_values( array_unique( array_map( 'absint', $ids ) ) ),
				'next'   => 0,
				'tries'  => 0,
				'done'   => 0,
				'failed' => array(),
			)
		);
	}

	/**
	 * Current list, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get(): ?array {
		$list = get_user_option( self::META, $this->user );
		return is_array( $list ) && isset( $list['ids'], $list['next'] ) ? $list : null;
	}

	/**
	 * Forgets the list. Pages that are already done stay done.
	 */
	public function clear(): void {
		delete_user_option( $this->user, self::META );
	}

	/**
	 * Whether every page had its turn.
	 *
	 * @param array<string, mixed> $queue List.
	 */
	public static function is_finished( array $queue ): bool {
		return $queue['next'] >= count( $queue['ids'] );
	}

	/**
	 * Works for some seconds, at least on one page.
	 *
	 * @param float         $seconds Time to use.
	 * @param callable|null $tell    Receives each page and its result.
	 * @return array<string, mixed>|\WP_Error The list after the step.
	 */
	public function step( float $seconds, ?callable $tell = null ) {
		return Lock::run(
			'queue_' . $this->user,
			function () use ( $seconds, $tell ) {
				// Another request of the same person may have moved the list while this one waited.
				wp_cache_delete( $this->user, 'user_meta' );
				$list = $this->get();
				if ( ! $list ) {
					return new \WP_Error( 'crossover_no_queue', __( 'There is no list of pages to work on.', 'crossover' ), array( 'status' => 404 ) );
				}
				$until = microtime( true ) + $seconds;
				while ( ! self::is_finished( $list ) ) {
					$id = $list['ids'][ $list['next'] ];
					if ( $list['tries'] >= self::TRIES ) {
						$result = new \WP_Error( 'crossover_crashed', __( 'PHP stopped twice on this page, so it was skipped. The error log says why.', 'crossover' ) );
					} else {
						// Written before the work: when PHP dies, the next request sees that this page was already tried.
						++$list['tries'];
						$this->save( $list );
						$result = $this->work( $list['action'], $id );
					}
					if ( is_wp_error( $result ) && 'crossover_busy' === $result->get_error_code() ) {
						--$list['tries'];
						return $this->save( $list );
					}
					if ( is_wp_error( $result ) ) {
						$list['failed'][ $id ] = $result->get_error_message();
					} else {
						++$list['done'];
					}
					++$list['next'];
					$list['tries'] = 0;
					wp_cache_delete( $this->user, 'user_meta' );
					$current = $this->get();
					if ( ! $current || ( $current['key'] ?? '' ) !== ( $list['key'] ?? '' ) ) {
						return $current ?? new \WP_Error( 'crossover_no_queue', __( 'There is no list of pages to work on.', 'crossover' ), array( 'status' => 404 ) );
					}
					$this->save( $list );
					if ( $tell ) {
						$tell( $id, $result );
					}
					if ( microtime( true ) >= $until ) {
						break;
					}
				}
				return $list;
			}
		);
	}

	/**
	 * One page.
	 *
	 * @param string $action Action.
	 * @param int    $id     Page.
	 * @return int|true|\WP_Error
	 */
	private function work( string $action, int $id ) {
		try {
			switch ( $action ) {
				case 'apply':
					return $this->migrator->apply( $id );
				case 'rollback':
					return $this->migrator->rollback( $id );
				default:
					return $this->migrator->draft( $id );
			}
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'crossover_error', $error->getMessage() );
		}
	}

	/**
	 * Saves the list.
	 *
	 * @param array<string, mixed> $queue List.
	 * @return array<string, mixed>
	 */
	private function save( array $queue ): array {
		update_user_option( $this->user, self::META, wp_slash( $queue ) );
		return $queue;
	}
}
