<?php
/**
 * Lets one request at a time do something.
 *
 * @package Crossover
 */

namespace Crossover\Run;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the lock of the WordPress updater: one row that only one request can insert, with an end time in case the
 * owner died.
 */
final class Lock {

	/**
	 * Seconds after which a lock counts as abandoned.
	 */
	const TIMEOUT = 300;

	/**
	 * Locks this request holds.
	 *
	 * @var array<string, true>
	 */
	private static $held = array();

	/**
	 * Runs something under a lock.
	 *
	 * @param string   $name Name of the lock.
	 * @param callable $work Work.
	 * @return mixed Its result, or an error when somebody else holds the lock.
	 */
	public static function run( string $name, callable $work ) {
		$name = 'crossover_' . $name;
		if ( isset( self::$held[ $name ] ) ) {
			return $work();
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! \WP_Upgrader::create_lock( $name, self::TIMEOUT ) ) {
			return new \WP_Error( 'crossover_busy', __( 'Another request is working on this. Try again in a moment. If the server was switched off meanwhile, wait five minutes.', 'crossover' ), array( 'status' => 409 ) );
		}
		if ( ! self::$held ) {
			// `finally` does not run when PHP stops with a fatal error or runs out of time; this does.
			register_shutdown_function(
				static function () {
					array_map( array( \WP_Upgrader::class, 'release_lock' ), array_keys( self::$held ) );
				}
			);
		}
		self::$held[ $name ] = true;
		// What this request has read before may have been changed by the one that held the lock until now.
		if ( wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		try {
			return $work();
		} finally {
			unset( self::$held[ $name ] );
			\WP_Upgrader::release_lock( $name );
		}
	}
}
