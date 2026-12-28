<?php
/**
 * REST routes of the admin screen.
 *
 * @package Crossover
 */

namespace Crossover\Rest;

use Crossover\Plugin;
use Crossover\Report\Reasons;
use Crossover\Run\Migrator;
use Crossover\Run\Pages;
use Crossover\Run\Queue;
use Crossover\Style\SiteLook;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress checks the nonce of a signed-in request, each route checks the right to edit the page it is about.
 */
final class Controller {

	const SPACE = 'crossover/v1';

	/**
	 * Seconds one step of the queue may take; well below the usual limits of web servers.
	 */
	const STEP = 8.0;

	/**
	 * Pages in one part of the list.
	 */
	const ROWS = 20;

	/**
	 * Registers the routes.
	 */
	public static function register(): void {
		$page = array(
			'id' => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
		);
		$list = static fn() => current_user_can( 'edit_pages' );
		$one  = static fn( \WP_REST_Request $request ) => current_user_can( 'edit_post', (int) $request['id'] );
		$look = static fn() => current_user_can( 'edit_theme_options' );

		register_rest_route(
			self::SPACE,
			'/pages',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'pages' ),
				'permission_callback' => $list,
				'args'                => array(
					'page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'search' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::SPACE,
			'/pages/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => static fn( \WP_REST_Request $request ) => self::page( (int) $request['id'] ),
				'permission_callback' => $one,
				'args'                => $page,
			)
		);
		register_rest_route(
			self::SPACE,
			'/pages/(?P<id>\d+)/(?P<action>convert|apply|rollback)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'act' ),
				'permission_callback' => $one,
				'args'                => $page + array(
					'force' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::SPACE,
			'/queue',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static fn() => self::queue_data( self::queue()->get() ),
					'permission_callback' => $list,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'start' ),
					'permission_callback' => $list,
					'args'                => array(
						'action' => array(
							'type'     => 'string',
							'enum'     => Queue::ACTIONS,
							'required' => true,
						),
						'ids'    => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => static function () {
						self::queue()->clear();
						return self::queue_data( null );
					},
					'permission_callback' => $list,
				),
			)
		);
		register_rest_route(
			self::SPACE,
			'/queue/step',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					$result = self::queue()->step( self::STEP );
					return is_wp_error( $result ) ? $result : self::queue_data( $result );
				},
				'permission_callback' => $list,
			)
		);
		register_rest_route(
			self::SPACE,
			'/site-look',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => static fn() => self::answer( SiteLook::adopt() ),
					'permission_callback' => $look,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => static fn() => self::answer( SiteLook::restore() ),
					'permission_callback' => $look,
				),
			)
		);
	}

	/**
	 * List of pages.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function pages( \WP_REST_Request $request ): \WP_REST_Response {
		// WP_Query cannot check the rights for several post types at once, so the list is cut after the check.
		$ids  = Pages::all( (string) $request['search'] );
		$rows = array();
		foreach ( array_slice( $ids, ( (int) $request['page'] - 1 ) * self::ROWS, self::ROWS ) as $id ) {
			$rows[] = self::row( get_post( $id ) );
		}
		return new \WP_REST_Response(
			array(
				'pages' => $rows,
				'total' => count( $ids ),
				'last'  => (int) ceil( count( $ids ) / self::ROWS ),
			)
		);
	}

	/**
	 * One page with its report.
	 *
	 * @param int $id Page.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function page( int $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return new \WP_Error( 'crossover_not_found', __( 'There is no such page.', 'crossover' ), array( 'status' => 404 ) );
		}
		$data   = self::row( $post );
		$report = Migrator::report( $id );
		if ( ! $report ) {
			return $data + array( 'report' => null );
		}
		$words = static fn( $notes ) => array_map( static fn( $note ) => Reasons::text( (string) $note[0], (string) $note[1] ), $notes );
		foreach ( $report['elements'] as $index => $element ) {
			$report['elements'][ $index ]['notes'] = $words( $element['notes'] );
		}
		$report['page'] = $words( $report['page'] );
		return $data + array( 'report' => $report );
	}

	/**
	 * Converts, applies or rolls back one page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function act( \WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$migrator = Plugin::migrator();
		switch ( $request['action'] ) {
			case 'apply':
				$result = $migrator->apply( $id, (bool) $request['force'] );
				break;
			case 'rollback':
				$result = $migrator->rollback( $id );
				break;
			default:
				$result = $migrator->draft( $id, (bool) $request['force'] );
		}
		return is_wp_error( $result ) ? $result : self::page( $id );
	}

	/**
	 * Starts a list; without ids it takes every page the user may edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public static function start( \WP_REST_Request $request ): array {
		$ids = (array) $request['ids'];
		if ( ! $ids ) {
			// Pages whose blocks are live would only be reported as failures.
			$ids = array_filter( Pages::all(), static fn( $id ) => 'applied' !== Migrator::state( $id )['state'] );
		}
		return self::queue_data( self::queue()->start( (string) $request['action'], $ids ) );
	}

	/**
	 * Row of the list.
	 *
	 * @param \WP_Post $post Page.
	 * @return array<string, mixed>
	 */
	private static function row( \WP_Post $post ): array {
		$state = Migrator::state( $post->ID );
		$live  = 'applied' === $state['state'];
		$view  = static fn( $url ) => $url ? add_query_arg( 'crossover_view', 1, $url ) : null;
		$draft = $state['draft'] ? get_post( $state['draft'] ) : null;
		return array(
			'id'     => $post->ID,
			'title'  => '' === $post->post_title ? __( '(no title)', 'crossover' ) : $post->post_title,
			'status' => $post->post_status,
			'type'   => $post->post_type,
			'edit'   => $draft ? get_edit_post_link( $live ? $post : $draft, 'raw' ) : null,
			// While the blocks are live there is no Elementor page left to look at.
			'before' => $live ? null : $view( 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ) ),
			'after'  => $draft ? $view( $live ? get_permalink( $post ) : get_preview_post_link( $draft ) ) : null,
		) + $state;
	}

	/**
	 * What the screen needs to know about a list.
	 *
	 * @param array<string, mixed>|null $queue List.
	 * @return array<string, mixed>
	 */
	private static function queue_data( ?array $queue ): array {
		if ( ! $queue ) {
			return array( 'active' => false );
		}
		$failed = array();
		foreach ( $queue['failed'] as $id => $message ) {
			$failed[] = array(
				'id'      => (int) $id,
				'title'   => current_user_can( 'edit_post', (int) $id ) ? get_the_title( (int) $id ) : '#' . (int) $id,
				'message' => $message,
			);
		}
		return array(
			'active'   => true,
			'action'   => $queue['action'],
			'total'    => count( $queue['ids'] ),
			'next'     => $queue['next'],
			'done'     => $queue['done'],
			'failed'   => $failed,
			'finished' => Queue::is_finished( $queue ),
		);
	}

	/**
	 * Answer of the site look routes.
	 *
	 * @param int|true|\WP_Error $result Result.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function answer( $result ) {
		return is_wp_error( $result ) ? $result : array(
			'adopted' => SiteLook::is_adopted(),
			'values'  => is_int( $result ) ? $result : 0,
		);
	}

	/**
	 * Queue of the current user.
	 */
	private static function queue(): Queue {
		return new Queue( Plugin::migrator() );
	}
}
