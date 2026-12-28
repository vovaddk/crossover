<?php
/**
 * Entry point.
 *
 * @package Crossover
 */

namespace Crossover;

use Crossover\Convert\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 */
final class Plugin {

	/**
	 * Converters, created on first use.
	 *
	 * @var Registry|null
	 */
	private static $converters = null;

	/**
	 * Built-in converters.
	 */
	const WIDGETS = array(
		'heading'                   => Convert\Widgets\Heading::class,
		'text-editor'               => Convert\Widgets\TextEditor::class,
		'image'                     => Convert\Widgets\Image::class,
		'button'                    => Convert\Widgets\Button::class,
		'video'                     => Convert\Widgets\Video::class,
		'divider'                   => Convert\Widgets\Divider::class,
		'spacer'                    => Convert\Widgets\Spacer::class,
		'google_maps'               => Convert\Widgets\GoogleMaps::class,
		'icon'                      => Convert\Widgets\Icon::class,
		'image-box'                 => Convert\Widgets\PictureBox::class,
		'icon-box'                  => Convert\Widgets\PictureBox::class,
		'star-rating'               => Convert\Widgets\Rating::class,
		'rating'                    => Convert\Widgets\Rating::class,
		'image-gallery'             => Convert\Widgets\Gallery::class,
		'image-carousel'            => Convert\Widgets\Gallery::class,
		'icon-list'                 => Convert\Widgets\IconList::class,
		'counter'                   => Convert\Widgets\Counter::class,
		'progress'                  => Convert\Widgets\Progress::class,
		'testimonial'               => Convert\Widgets\Testimonial::class,
		'accordion'                 => Convert\Widgets\Accordion::class,
		'toggle'                    => Convert\Widgets\Accordion::class,
		'nested-accordion'          => Convert\Widgets\Accordion::class,
		'tabs'                      => Convert\Widgets\Tabs::class,
		'nested-tabs'               => Convert\Widgets\Tabs::class,
		'social-icons'              => Convert\Widgets\SocialIcons::class,
		'alert'                     => Convert\Widgets\Alert::class,
		'audio'                     => Convert\Widgets\Small::class,
		'shortcode'                 => Convert\Widgets\Small::class,
		'html'                      => Convert\Widgets\Small::class,
		'menu-anchor'               => Convert\Widgets\Small::class,
		'sidebar'                   => Convert\Widgets\Small::class,
		'read-more'                 => Convert\Widgets\Small::class,
		'text-path'                 => Convert\Widgets\Small::class,
		'template'                  => Convert\Widgets\Template::class,
		'global'                    => Convert\Widgets\Template::class,
		'e-component'               => Convert\Widgets\Template::class,
		'e-heading'                 => Convert\Widgets\Atomic::class,
		'e-paragraph'               => Convert\Widgets\Atomic::class,
		'e-button'                  => Convert\Widgets\Atomic::class,
		'e-image'                   => Convert\Widgets\Atomic::class,
		'e-svg'                     => Convert\Widgets\Atomic::class,
		'e-divider'                 => Convert\Widgets\Atomic::class,
		'e-youtube'                 => Convert\Widgets\Atomic::class,
		'e-self-hosted-video'       => Convert\Widgets\Atomic::class,
		'wp-widget-archives'        => Convert\Widgets\ClassicWidget::class,
		'wp-widget-categories'      => Convert\Widgets\ClassicWidget::class,
		'wp-widget-calendar'        => Convert\Widgets\ClassicWidget::class,
		'wp-widget-search'          => Convert\Widgets\ClassicWidget::class,
		'wp-widget-tag_cloud'       => Convert\Widgets\ClassicWidget::class,
		'wp-widget-pages'           => Convert\Widgets\ClassicWidget::class,
		'wp-widget-recent-posts'    => Convert\Widgets\ClassicWidget::class,
		'wp-widget-recent-comments' => Convert\Widgets\ClassicWidget::class,
		'wp-widget-text'            => Convert\Widgets\ClassicWidget::class,
		'wp-widget-custom_html'     => Convert\Widgets\ClassicWidget::class,
	);

	/**
	 * Hooks.
	 */
	public static function boot(): void {
		add_action( 'rest_api_init', array( Rest\Controller::class, 'register' ) );
		add_action( 'admin_menu', array( Admin\Screen::class, 'register' ) );
		add_action( 'before_delete_post', array( self::class, 'forget' ) );
		add_action( 'wp', array( Admin\Screen::class, 'as_visitor' ), 0 );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'crossover', Cli\Command::class );
		}
	}

	/**
	 * Cleans up after a page or a draft that is deleted for good.
	 *
	 * @param int $post_id Post.
	 */
	public static function forget( $post_id ): void {
		$post_id = (int) $post_id;
		if ( 'wp_block' === get_post_type( $post_id ) ) {
			return;
		}
		$source = (int) get_post_meta( $post_id, Run\Migrator::SOURCE, true );
		if ( $source ) {
			// An older draft in the trash must not take away what the current one needs.
			$is_current = in_array( Run\Migrator::draft_of( $source ), array( 0, $post_id ), true );
			if ( $is_current && ! get_post_meta( $source, Run\Migrator::BACKUP, true ) ) {
				Run\Migrator::release( $source, $post_id );
			}
		} elseif ( Run\Migrator::report( $post_id ) && ! Run\Migrator::draft_of( $post_id ) ) {
			Run\Migrator::release( $post_id, $post_id );
		}
	}

	/**
	 * Does the writing.
	 */
	public static function migrator(): Run\Migrator {
		return new Run\Migrator( self::converters() );
	}

	/**
	 * Converters, with those of other plugins.
	 */
	public static function converters(): Registry {
		if ( null === self::$converters ) {
			self::$converters = new Registry();
			foreach ( self::WIDGETS as $widget => $converter ) {
				self::$converters->add( $widget, $converter );
			}
			/**
			 * Time to register or replace converters with `crossover_register_converter()`.
			 *
			 * @param Registry $converters Registry.
			 */
			do_action( 'crossover_register_converters', self::$converters );
		}
		return self::$converters;
	}
}
