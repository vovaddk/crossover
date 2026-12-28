<?php
/**
 * One Elementor page as it is stored.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Elements, page settings and page template.
 */
final class Page {

	const CANVAS = 'elementor_canvas';
	const WIDE   = 'elementor_header_footer';

	/**
	 * Post.
	 *
	 * @var \WP_Post
	 */
	public $post;

	/**
	 * Raw elements.
	 *
	 * @var array<int, mixed>
	 */
	public $elements;

	/**
	 * Page settings.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Page template.
	 *
	 * @var string
	 */
	public $template;

	/**
	 * Reads a page.
	 *
	 * @param int $post_id Post.
	 * @return self|\WP_Error
	 */
	public static function load( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'crossover_not_found', __( 'There is no such page.', 'crossover' ), array( 'status' => 404 ) );
		}
		$elements = Parser::load( $post_id );
		if ( null === $elements ) {
			return new \WP_Error( 'crossover_not_elementor', __( 'This page has no Elementor data that can be read.', 'crossover' ), array( 'status' => 400 ) );
		}
		$page           = new self();
		$page->post     = $post;
		$page->elements = $elements;
		$page->settings = new Settings( get_post_meta( $post_id, '_elementor_page_settings', true ) );
		$page->template = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( in_array( $page->template, array( '', 'default' ), true ) ) {
			$kit      = new Settings( get_post_meta( (int) get_option( 'elementor_active_kit' ), '_elementor_page_settings', true ) );
			$standard = $kit->text( 'default_page_template' );

			$page->template = '' === $standard ? 'default' : $standard;
		}
		return $page;
	}

	/**
	 * Whether the content may use the full width of the window.
	 */
	public function is_wide(): bool {
		return in_array( $this->template, array( self::CANVAS, self::WIDE ), true );
	}
}
