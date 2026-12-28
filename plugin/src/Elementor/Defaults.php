<?php
/**
 * Values Elementor uses for settings that a page does not store.
 *
 * @package Crossover
 */

namespace Crossover\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor leaves a setting out of the page data when it equals the default. While Elementor is active
 * its own defaults are used; the table below keeps old pages readable after it was switched off.
 */
final class Defaults {

	const CONTENT = array(
		'heading'          => array(
			'title'       => 'Add Your Heading Text Here',
			'header_size' => 'h2',
		),
		'text-editor'      => array(
			'editor' => '<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.</p>',
		),
		'image'            => array(
			'image_size'     => 'large',
			'caption_source' => 'none',
			'link_to'        => 'none',
			'open_lightbox'  => 'default',
		),
		'button'           => array(
			'text'       => 'Click here',
			'link'       => array( 'url' => '#' ),
			'size'       => 'sm',
			'icon_align' => 'row',
		),
		'video'            => array(
			'video_type'  => 'youtube',
			'youtube_url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E',
			'vimeo_url'   => 'https://vimeo.com/235215203',
			'controls'    => 'yes',
		),
		'divider'          => array(
			'style'  => 'solid',
			'weight' => array(
				'size' => 1,
				'unit' => 'px',
			),
			'color'  => '#000',
			'width'  => array(
				'size' => 100,
				'unit' => '%',
			),
			'gap'    => array(
				'size' => 15,
				'unit' => 'px',
			),
			'text'   => 'Divider',
		),
		'spacer'           => array(
			'space' => array(
				'size' => 50,
				'unit' => 'px',
			),
		),
		'google_maps'      => array(
			'address' => 'London Eye, London, United Kingdom',
			'zoom'    => array(
				'size' => 10,
				'unit' => 'px',
			),
			'height'  => array(
				'size' => 300,
				'unit' => 'px',
			),
		),
		'icon'             => array(
			'selected_icon' => array(
				'value'   => 'fas fa-star',
				'library' => 'fa-solid',
			),
		),
		'image-box'        => array(
			'title_text'       => 'This is the heading',
			'description_text' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.',
			'title_size'       => 'h3',
			'thumbnail_size'   => 'full',
		),
		'icon-box'         => array(
			'title_text'       => 'This is the heading',
			'description_text' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.',
			'title_size'       => 'h3',
			'selected_icon'    => array(
				'value'   => 'fas fa-star',
				'library' => 'fa-solid',
			),
		),
		'star-rating'      => array(
			'rating_scale' => '5',
			'rating'       => 5,
		),
		'rating'           => array(
			'rating_scale' => array(
				'size' => 5,
				'unit' => 'px',
			),
			'rating_value' => 5,
		),
		'image-carousel'   => array(
			'thumbnail_size' => 'full',
			'link_to'        => 'none',
		),
		'image-gallery'    => array(
			'thumbnail_size'  => 'thumbnail',
			'gallery_columns' => 4,
			'gallery_link'    => 'file',
		),
		'icon-list'        => array(
			'view' => 'traditional',
		),
		'counter'          => array(
			'starting_number'         => 0,
			'ending_number'           => 100,
			'thousand_separator'      => 'yes',
			'thousand_separator_char' => '',
			'title'                   => 'Cool Number',
			'title_tag'               => 'div',
		),
		'progress'         => array(
			'title'              => 'My Skill',
			'title_tag'          => 'span',
			'percent'            => array(
				'size' => 50,
				'unit' => '%',
			),
			'display_percentage' => 'show',
			'inner_text'         => 'Web Designer',
		),
		'testimonial'      => array(
			'testimonial_content'        => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.',
			'testimonial_name'           => 'John Doe',
			'testimonial_job'            => 'Designer',
			'testimonial_image_position' => 'aside',
			'testimonial_alignment'      => 'center',
		),
		'accordion'        => array(
			'title_html_tag' => 'div',
		),
		'toggle'           => array(
			'title_html_tag' => 'div',
		),
		'nested-accordion' => array(
			'title_tag'          => 'div',
			'default_state'      => 'expanded',
			'max_items_expended' => 'one',
		),
		'alert'            => array(
			'alert_type'        => 'info',
			'alert_title'       => 'This is an Alert',
			'alert_description' => 'I am a description. Click the edit button to change this text.',
			'show_dismiss'      => 'show',
		),
		'read-more'        => array(
			'link_text' => 'Read more',
		),
		'text-path'        => array(
			'text' => 'Add Your Curvy Text Here',
		),
		'container'        => array(
			'container_type' => 'flex',
			'content_width'  => 'boxed',
		),
		'section'          => array(
			'layout' => 'boxed',
			'gap'    => 'default',
		),
	);

	/**
	 * Default values of one element type.
	 *
	 * @param string $kind Node::CONTAINER or Node::WIDGET.
	 * @param string $type Element name.
	 * @return array<string, mixed>
	 */
	public static function of( string $kind, string $type ): array {
		$live = self::live( $kind, $type );
		return $live ? $live : ( self::CONTENT[ $type ] ?? array() );
	}

	/**
	 * Defaults from the running Elementor.
	 *
	 * @param string $kind Node::CONTAINER or Node::WIDGET.
	 * @param string $type Element name.
	 * @return array<string, mixed>
	 */
	private static function live( string $kind, string $type ): array {
		static $known = array();
		if ( ! did_action( 'elementor/init' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return array();
		}
		$key = $kind . '/' . $type;
		if ( ! isset( $known[ $key ] ) ) {
			$known[ $key ] = array();
			$elementor     = \Elementor\Plugin::$instance;
			$element       = Node::WIDGET === $kind ? $elementor->widgets_manager->get_widget_types( $type ) : $elementor->elements_manager->get_element_types( $type );
			foreach ( is_object( $element ) ? $element->get_controls() : array() as $name => $control ) {
				$default = $control['default'] ?? null;
				if ( ! Settings::is_blank( $default ) ) {
					$known[ $key ][ $name ] = $default;
				}
			}
		}
		return $known[ $key ];
	}
}
