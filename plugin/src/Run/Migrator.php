<?php
/**
 * Writes drafts, puts them live and takes everything back.
 *
 * @package Crossover
 */

namespace Crossover\Run;

use Crossover\Convert\Registry;
use Crossover\Elementor\Page;
use Crossover\Report\Report;
use Crossover\Style\GlobalStyles;

defined( 'ABSPATH' ) || exit;

/**
 * The Elementor page stays as it is until somebody applies the draft, and even then its Elementor data is kept.
 */
final class Migrator {

	/**
	 * On the draft: id of the Elementor page.
	 */
	const SOURCE = '_crossover_source';

	/**
	 * On the draft: checksum of the content as this plugin wrote it.
	 */
	const HASH = '_crossover_hash';

	/**
	 * On the Elementor page: report of the last conversion.
	 */
	const REPORT = '_crossover_report';

	/**
	 * Mark of the Elementor data a draft or a pattern was made from.
	 */
	const DATA = '_crossover_data';

	/**
	 * On the Elementor page while the blocks are live: everything needed to go back.
	 */
	const BACKUP = '_crossover_backup';

	/**
	 * Templates without a title, by theme convention.
	 */
	const UNTITLED = array( 'page-no-title', 'no-title', 'blank', 'page-blank' );

	/**
	 * Converters.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Builds the migrator.
	 *
	 * @param Registry $registry Converters.
	 */
	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Converts in memory.
	 *
	 * @param int $post_id Elementor page.
	 * @return Conversion|\WP_Error
	 */
	public function preview( int $post_id ) {
		$page = Page::load( $post_id );
		return is_wp_error( $page ) ? $page : Conversion::of( $page, $this->registry, Patterns::known( $page->elements ) );
	}

	/**
	 * Creates the draft of a page, or updates it when there already is one.
	 *
	 * @param int  $post_id Elementor page.
	 * @param bool $force   Overwrite a draft that somebody has edited.
	 * @return int|\WP_Error Draft.
	 */
	public function draft( int $post_id, bool $force = false ) {
		return Lock::run( 'pages', fn() => $this->write_draft( $post_id, $force ) );
	}

	/**
	 * Does the work of draft().
	 *
	 * @param int  $post_id Elementor page.
	 * @param bool $force   Overwrite a draft that somebody has edited.
	 * @return int|\WP_Error
	 */
	private function write_draft( int $post_id, bool $force ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return self::forbidden();
		}
		if ( get_post_meta( $post_id, self::BACKUP, true ) ) {
			return new \WP_Error( 'crossover_applied', __( 'The blocks of this page are already live. Roll back first to convert it again.', 'crossover' ), array( 'status' => 409 ) );
		}
		$page = Page::load( $post_id );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$old = self::draft_of( $post_id );
		if ( $old && ! $force && self::is_edited( $old ) ) {
			return new \WP_Error( 'crossover_edited', __( 'Somebody has edited the draft. It was not changed.', 'crossover' ), array( 'status' => 409 ) );
		}

		$data       = self::data_of( $post_id );
		$patterns   = Patterns::ensure( $page->elements, $post_id, $this->registry );
		$conversion = Conversion::of( $page, $this->registry, $patterns );
		if ( current_user_can( 'edit_theme_options' ) && ! GlobalStyles::add( $conversion->presets, $conversion->referenced, $post_id ) ) {
			return new \WP_Error( 'crossover_presets', __( 'The global styles could not be saved.', 'crossover' ), array( 'status' => 500 ) );
		}

		$source = $page->post;
		$fields = array(
			'ID'             => $old,
			'post_type'      => $source->post_type,
			'post_status'    => 'draft',
			'post_title'     => $source->post_title,
			'post_content'   => $conversion->content,
			'post_excerpt'   => $source->post_excerpt,
			'post_password'  => $source->post_password,
			'post_parent'    => $source->post_parent,
			'menu_order'     => $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
			'post_author'    => $old ? (int) get_post_field( 'post_author', $old ) : get_current_user_id(),
		);
		$draft  = wp_insert_post( wp_slash( $fields ), true );
		if ( is_wp_error( $draft ) ) {
			GlobalStyles::settle( array(), $post_id );
			return $draft;
		}
		$stored = (string) get_post_field( 'post_content', $draft, 'raw' );
		if ( $stored !== $conversion->content ) {
			$conversion->report['page'][] = array( 'filtered', '' );
		}
		update_post_meta( $draft, self::SOURCE, $post_id );
		update_post_meta( $draft, '_wp_page_template', self::template( $page->template, $source ) );
		$thumbnail = get_post_thumbnail_id( $source );
		if ( $thumbnail ) {
			set_post_thumbnail( $draft, $thumbnail );
		} else {
			delete_post_thumbnail( $draft );
		}
		update_post_meta( $draft, self::DATA, $data );
		self::seal( $draft );
		// The old content of the draft may have used presets that the new one does not need.
		GlobalStyles::settle( $conversion->referenced, $post_id );
		$conversion->report['content'] = Inventory::of( $post_id, $stored );
		$conversion->report['time']    = time();
		$conversion->report['version'] = CROSSOVER_VERSION;
		update_post_meta( $post_id, self::REPORT, wp_slash( (string) wp_json_encode( $conversion->report ) ) );
		return $draft;
	}

	/**
	 * Puts the draft live: the page keeps its id, address and date, only the content changes.
	 *
	 * @param int  $post_id Elementor page.
	 * @param bool $force   Go live although the Elementor page was changed after the conversion.
	 * @return true|\WP_Error
	 */
	public function apply( int $post_id, bool $force = false ) {
		return Lock::run( 'pages', fn() => $this->go_live( $post_id, $force ) );
	}

	/**
	 * Does the work of apply().
	 *
	 * @param int  $post_id Elementor page.
	 * @param bool $force   Go live although the Elementor page was changed after the conversion.
	 * @return true|\WP_Error
	 */
	private function go_live( int $post_id, bool $force ) {
		$type = get_post_type_object( (string) get_post_type( $post_id ) );
		if ( ! $type || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( $type->cap->publish_posts ) ) {
			return self::forbidden();
		}
		$draft = self::draft_of( $post_id );
		if ( ! $draft ) {
			return new \WP_Error( 'crossover_no_draft', __( 'Convert the page first.', 'crossover' ), array( 'status' => 409 ) );
		}
		$backup = self::backup( $post_id );
		if ( isset( $backup['applied'] ) ) {
			return new \WP_Error( 'crossover_applied', __( 'The blocks of this page are already live.', 'crossover' ), array( 'status' => 409 ) );
		}
		if ( ! $force && get_post_meta( $draft, self::DATA, true ) !== self::data_of( $post_id ) ) {
			return new \WP_Error( 'crossover_stale', __( 'The page was changed in Elementor after the conversion. Convert it again, or the changes will be missing.', 'crossover' ), array( 'status' => 409 ) );
		}
		// A backup that is already there comes from an attempt that was cut off; the page is no longer the original.
		if ( ! $backup ) {
			$backup = array(
				'content'   => (string) get_post_field( 'post_content', $post_id, 'raw' ),
				'edit_mode' => (string) get_post_meta( $post_id, '_elementor_edit_mode', true ),
				'template'  => metadata_exists( 'post', $post_id, '_wp_page_template' ) ? (string) get_post_meta( $post_id, '_wp_page_template', true ) : null,
				'time'      => time(),
			);
			if ( ! add_post_meta( $post_id, self::BACKUP, wp_slash( (string) wp_json_encode( $backup ) ), true ) ) {
				return new \WP_Error( 'crossover_no_backup', __( 'The backup could not be saved, so nothing was changed.', 'crossover' ), array( 'status' => 500 ) );
			}
		}
		// Elementor prints its own page until its mark is gone, so visitors never see a half-finished state.
		$result = Store::put( $post_id, (string) get_post_field( 'post_content', $draft, 'raw' ) );
		if ( is_wp_error( $result ) ) {
			$this->restore( $post_id );
			return $result;
		}
		Store::put_template( $post_id, (string) get_post_meta( $draft, '_wp_page_template', true ) );
		delete_post_meta( $post_id, '_elementor_edit_mode' );
		// Written last: without it the page counts as not finished, and going live can be repeated.
		$backup['applied'] = md5( (string) get_post_field( 'post_content', $post_id, 'raw' ) );
		update_post_meta( $post_id, self::BACKUP, wp_slash( (string) wp_json_encode( $backup ) ) );
		return true;
	}

	/**
	 * Takes everything back: the page, the draft, the presets and the patterns.
	 *
	 * @param int $post_id Elementor page.
	 * @return true|\WP_Error
	 */
	public function rollback( int $post_id ) {
		return Lock::run( 'pages', fn() => $this->take_back( $post_id ) );
	}

	/**
	 * Does the work of rollback().
	 *
	 * @param int $post_id Elementor page.
	 * @return true|\WP_Error
	 */
	private function take_back( int $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return self::forbidden();
		}
		$draft  = self::draft_of( $post_id );
		$backup = self::backup( $post_id );
		$live   = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$ours   = $backup['applied'] ?? ( $draft ? md5( (string) get_post_field( 'post_content', $draft, 'raw' ) ) : '' );
		if ( $backup && md5( $live ) !== $ours && $live !== $backup['content'] ) {
			// Blocks that were edited while they were live go to the trash. That is done before anything is replaced.
			$kept = $this->keep( $post_id, $live );
			if ( is_wp_error( $kept ) ) {
				return $kept;
			}
		}
		$restored = $this->restore( $post_id );
		if ( is_wp_error( $restored ) ) {
			return $restored;
		}
		if ( $draft ) {
			// Work of a person goes to the trash, our own output is simply removed.
			if ( self::is_edited( $draft ) ) {
				delete_post_meta( $draft, self::SOURCE );
				self::put_away( $draft );
			} else {
				wp_delete_post( $draft, true );
			}
		}
		if ( ! $restored && ! $draft && ! get_post_meta( $post_id, self::REPORT, true ) ) {
			// A conversion that was cut off may have left presets and patterns.
			self::release( $post_id );
			return new \WP_Error( 'crossover_nothing', __( 'There is nothing to take back.', 'crossover' ), array( 'status' => 409 ) );
		}
		self::release( $post_id );
		return true;
	}

	/**
	 * Keeps blocks that were edited while they were live as a post in the trash.
	 *
	 * @param int    $post_id Page.
	 * @param string $live    Edited content.
	 * @return int|\WP_Error
	 */
	private function keep( int $post_id, string $live ) {
		$post = get_post( $post_id );
		$copy = Store::unfiltered(
			static fn() => wp_insert_post(
				wp_slash(
					array(
						'post_type'     => $post->post_type,
						'post_status'   => 'draft',
						'post_title'    => $post->post_title,
						'post_content'  => $live,
						'post_excerpt'  => $post->post_excerpt,
						'post_password' => $post->post_password,
						'post_author'   => (int) $post->post_author,
					)
				),
				true
			)
		);
		if ( ! is_wp_error( $copy ) ) {
			self::put_away( $copy );
		}
		return $copy;
	}

	/**
	 * Moves work of a person to the trash. Without a trash WordPress would delete it, so there it stays a draft.
	 *
	 * @param int $post_id Draft.
	 */
	private static function put_away( int $post_id ): void {
		// Both ways save the whole post again, so the filters would apply to the content of somebody else.
		Store::unfiltered(
			static function () use ( $post_id ) {
				if ( EMPTY_TRASH_DAYS ) {
					wp_trash_post( $post_id );
					return;
				}
				/* translators: %s: page title. */
				$title = sprintf( __( '%s (kept by Crossover)', 'crossover' ), get_post_field( 'post_title', $post_id, 'raw' ) );
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_title'  => wp_slash( $title ),
						'post_status' => 'draft',
					)
				);
			}
		);
	}

	/**
	 * Forgets a page: its presets, patterns and report. What other content uses stays.
	 *
	 * @param int $post_id Elementor page.
	 * @param int $except  Post that is just being deleted, so its content does not count.
	 */
	public static function release( int $post_id, int $except = 0 ): void {
		GlobalStyles::release( $post_id, $except );
		Patterns::release( $post_id, $except );
		delete_post_meta( $post_id, self::REPORT );
	}

	/**
	 * Puts the content of the Elementor page back.
	 *
	 * @param int $post_id Page.
	 * @return bool|\WP_Error Whether there was something to restore.
	 */
	private function restore( int $post_id ) {
		$backup = self::backup( $post_id );
		if ( ! $backup ) {
			return false;
		}
		$result = Store::put( $post_id, $backup['content'] );
		// These come back in any case: with its mark set, Elementor prints the old page whatever the content is.
		if ( '' !== $backup['edit_mode'] ) {
			update_post_meta( $post_id, '_elementor_edit_mode', wp_slash( $backup['edit_mode'] ) );
		}
		Store::put_template( $post_id, $backup['template'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		delete_post_meta( $post_id, self::BACKUP );
		return true;
	}

	/**
	 * What a page was like before its blocks went live, or null.
	 *
	 * @param int $post_id Page.
	 * @return array<string, mixed>|null
	 */
	private static function backup( int $post_id ): ?array {
		$backup = json_decode( (string) get_post_meta( $post_id, self::BACKUP, true ), true );
		return is_array( $backup ) && isset( $backup['content'] ) ? $backup : null;
	}

	/**
	 * Draft of a page, 0 when there is none.
	 *
	 * @param int $post_id Elementor page.
	 */
	public static function draft_of( int $post_id ): int {
		$found = get_posts(
			array(
				// `any` would leave out types that are hidden from the search.
				'post_type'        => get_post_type( $post_id ) ? get_post_type( $post_id ) : 'any',
				// A draft that somebody has published is a page of its own now.
				'post_status'      => array( 'draft', 'pending' ),
				'meta_key'         => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed key.
				'meta_value'       => (string) $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One indexed key.
				'fields'           => 'ids',
				'numberposts'      => 1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Language plugins must not hide the draft.
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Whether somebody has changed a draft or a pattern since this plugin wrote it.
	 *
	 * @param int $post_id Draft or pattern.
	 */
	public static function is_edited( int $post_id ): bool {
		return self::fingerprint( $post_id ) !== get_post_meta( $post_id, self::HASH, true );
	}

	/**
	 * Remembers a draft or a pattern as it is now.
	 *
	 * @param int $post_id Draft or pattern.
	 */
	public static function seal( int $post_id ): void {
		update_post_meta( $post_id, self::HASH, self::fingerprint( $post_id ) );
	}

	/**
	 * Everything a person can change in the editor and would miss.
	 *
	 * @param int $post_id Post.
	 */
	private static function fingerprint( int $post_id ): string {
		$post  = get_post( $post_id );
		$parts = $post ? array( $post->post_content, $post->post_title, $post->post_excerpt, (string) get_post_meta( $post_id, '_wp_page_template', true ), (int) get_post_meta( $post_id, '_thumbnail_id', true ) ) : array();
		return md5( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Mark of the Elementor data, to notice later changes.
	 *
	 * @param int $post_id Page or template.
	 */
	public static function data_of( int $post_id ): string {
		$data = get_post_meta( $post_id, '_elementor_data', true );
		return md5( is_string( $data ) ? $data : (string) wp_json_encode( $data ) );
	}

	/**
	 * State of a page for lists.
	 *
	 * @param int $post_id Elementor page.
	 * @return array{state: string, draft: int, edited: bool, totals: array<string, array<string, int>>|null}
	 */
	public static function state( int $post_id ): array {
		$draft  = self::draft_of( $post_id );
		$report = self::report( $post_id );
		$state  = $draft ? 'draft' : 'none';
		if ( isset( self::backup( $post_id )['applied'] ) ) {
			$state = 'applied';
		}
		return array(
			'state'  => $state,
			'draft'  => $draft,
			'edited' => $draft && self::is_edited( $draft ),
			'totals' => $report ? Report::totals( $report['elements'] ) : null,
		);
	}

	/**
	 * Stored report of a page.
	 *
	 * @param int $post_id Elementor page.
	 * @return array<string, mixed>|null
	 */
	public static function report( int $post_id ): ?array {
		$report = json_decode( (string) get_post_meta( $post_id, self::REPORT, true ), true );
		return is_array( $report ) && isset( $report['elements'], $report['page'] ) ? $report : null;
	}

	/**
	 * Theme template that comes closest to the Elementor one.
	 *
	 * @param string   $template Elementor or theme template.
	 * @param \WP_Post $post     Page.
	 */
	private static function template( string $template, \WP_Post $post ): string {
		$known = array_keys( wp_get_theme()->get_page_templates( null, $post->post_type ) );
		if ( ! in_array( $template, array( Page::CANVAS, Page::WIDE, 'elementor_theme' ), true ) ) {
			return in_array( $template, $known, true ) ? $template : 'default';
		}
		if ( 'elementor_theme' !== $template ) {
			foreach ( self::UNTITLED as $name ) {
				if ( in_array( $name, $known, true ) ) {
					return $name;
				}
			}
		}
		return 'default';
	}

	/**
	 * Error for a missing right.
	 */
	private static function forbidden(): \WP_Error {
		return new \WP_Error( 'crossover_forbidden', __( 'You are not allowed to change this page.', 'crossover' ), array( 'status' => rest_authorization_required_code() ) );
	}
}
