<?php
/**
 * Many pages.
 *
 * @package Crossover
 */

namespace Crossover\Tests;

use Crossover\Run\Lock;
use Crossover\Run\Migrator;
use Crossover\Run\Queue;
use function Crossover\Tests\Pages\widget;

/**
 * Small steps, interruptions and crashes.
 */
final class QueueTest extends TestCase {

	/**
	 * Pages.
	 *
	 * @param int $count How many.
	 * @return int[]
	 */
	private function pages( int $count ): array {
		$ids = array();
		for ( $number = 1; $number <= $count; $number++ ) {
			$ids[] = $this->page( array( widget( 'heading', array( 'title' => "Page $number" ) ) ) );
		}
		return $ids;
	}

	/**
	 * Every step does one page here; a new object goes on where the last one stopped.
	 */
	public function test_goes_on_after_a_stop(): void {
		$ids = $this->pages( 3 );
		( new Queue( self::migrator() ) )->start( 'convert', $ids );
		$list = ( new Queue( self::migrator() ) )->step( 0.0 );
		self::assertSame( 1, $list['next'] );
		self::assertSame( array( 'draft', 'none', 'none' ), array_map( static fn( $id ) => Migrator::state( $id )['state'], $ids ) );

		$queue = new Queue( self::migrator() );
		self::assertSame( 1, $queue->get()['next'] );
		$queue->step( 0.0 );
		$list = $queue->step( 60.0 );
		self::assertTrue( Queue::is_finished( $list ) );
		self::assertSame( 3, $list['done'] );
		self::assertSame( array(), $list['failed'] );
	}

	/**
	 * A page that kills PHP is tried twice and then skipped.
	 */
	public function test_skips_a_page_that_crashes(): void {
		$ids   = $this->pages( 2 );
		$queue = new Queue( self::migrator() );
		$list  = $queue->start( 'convert', $ids );
		// What the database holds when PHP dies during the second attempt.
		$list['tries'] = Queue::TRIES;
		update_user_option( get_current_user_id(), Queue::META, $list );
		$list = $queue->step( 60.0 );
		self::assertSame( array( $ids[0] ), array_keys( $list['failed'] ) );
		self::assertSame( 1, $list['done'] );
		self::assertSame( 'draft', Migrator::state( $ids[1] )['state'] );
	}

	/**
	 * One failed page does not stop the others.
	 */
	public function test_reports_failures(): void {
		$ids   = $this->pages( 1 );
		$text  = wp_insert_post(
			array(
				'post_type'  => 'page',
				'post_title' => 'No Elementor',
			)
		);
		$queue = new Queue( self::migrator() );
		$queue->start( 'convert', array( $text, 999999999, $ids[0] ) );
		$list = $queue->step( 60.0 );
		self::assertSame( array( $text, 999999999 ), array_keys( $list['failed'] ) );
		self::assertSame( 1, $list['done'] );
	}

	/**
	 * A foreign lock stops the work, and the page keeps its turn.
	 */
	public function test_waits_for_a_lock(): void {
		$ids = $this->pages( 1 );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		self::assertTrue( \WP_Upgrader::create_lock( 'crossover_pages', Lock::TIMEOUT ) );
		$queue = new Queue( self::migrator() );
		$queue->start( 'convert', $ids );
		$list = $queue->step( 60.0 );
		self::assertSame( array( 0, 0, array() ), array( $list['next'], $list['tries'], $list['failed'] ) );
		\WP_Upgrader::release_lock( 'crossover_pages' );
		self::assertSame( 1, $queue->step( 60.0 )['done'] );
	}

	/**
	 * Lists belong to people.
	 */
	public function test_every_user_has_an_own_list(): void {
		( new Queue( self::migrator() ) )->start( 'convert', $this->pages( 1 ) );
		$this->be( 'editor' );
		self::assertNull( ( new Queue( self::migrator() ) )->get() );
	}

	/**
	 * A step that is still running does not write over a list that was started meanwhile.
	 */
	public function test_replaced_list(): void {
		$ids   = $this->pages( 3 );
		$queue = new Queue( self::migrator() );
		$queue->start( 'convert', $ids );
		$other = 0;
		$swap  = static function () use ( &$other, $ids ) {
			if ( ! $other ) {
				$other = 1;
				( new Queue( self::migrator() ) )->start( 'convert', array( $ids[2] ) );
			}
		};
		add_action( 'wp_after_insert_post', $swap );
		$list = $queue->step( 60.0 );
		remove_action( 'wp_after_insert_post', $swap );
		self::assertSame( array( $ids[2] ), $list['ids'] );
		self::assertSame( 0, $queue->get()['next'] );
		self::assertSame( 'none', Migrator::state( $ids[1] )['state'] );
	}
}
