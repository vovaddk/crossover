<?php
/**
 * One of each basic widget, most of them with settings changed.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

$photo    = picture( 'workshop', 'Two people at a drawing table' );
$portrait = picture( 'portrait-iryna', 'Portrait of Iryna Vale', 400, 400 );
$gallery  = array( picture( 'pier', 'A wooden pier', 900, 600 ), picture( 'lamp', 'A brass lamp', 900, 600 ), picture( 'boats', 'Three boats', 900, 600 ) );
$font     = static function ( $prefix, $size, $weight = '600' ) {
	return array(
		$prefix . '_typography'  => 'custom',
		$prefix . '_font_size'   => size( $size ),
		$prefix . '_font_weight' => $weight,
	);
};

return array(
	'title'    => 'Every widget',
	'since'    => '3.16',
	'needs'    => array( 'container' ),
	'elements' => array(
		container(
			array( 'padding' => sides( 40, 20, 40, 20 ) ),
			array(
				widget( 'heading', array( 'title' => 'A <em>small</em> tour of widgets', 'header_size' => 'h1', 'align' => 'center' ) ),
				widget(
					'text-editor',
					array(
						'editor' => '<h3>Plans for spring</h3><p>First paragraph with <em>stress</em>, <a href="https://example.com/a">a link</a> and <span style="text-decoration: underline;">a line</span>.</p><ul><li>One</li><li>Two<ul><li>Two and a half</li></ul></li></ul><ol start="3"><li>Third</li><li>Fourth</li></ol><blockquote><p>Slow is smooth.</p><cite>Old sailor</cite></blockquote><table><thead><tr><th>Day</th><th>Open</th></tr></thead><tbody><tr><td>Monday</td><td>9 to 17</td></tr></tbody></table><p style="text-align: center;">Centred words.</p>',
						'link_color' => '#C8553D',
					)
				),
				widget( 'image', array( 'image' => $photo, 'image_size' => 'large', 'caption_source' => 'attachment', 'width' => size( 60, '%' ), 'align' => 'center' ) ),
				widget( 'divider', array( 'gap' => size( 20 ) ) ),
				widget( 'divider', array( 'look' => 'line_text', 'text' => 'Tools', 'width' => size( 50, '%' ), 'align' => 'center' ) ),
				widget( 'spacer', array( 'space' => size( 30 ) ) ),
				widget( 'video', array( 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) ),
				widget( 'google_maps', array( 'address' => 'Harbour Street 1, Example Town', 'height' => size( 240 ) ) ),
				widget( 'icon', array( 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ), 'size' => size( 40 ) ) ),
				widget( 'icon', array( 'selected_icon' => array( 'value' => 'fas fa-anchor', 'library' => 'fa-solid' ), 'link' => link( 'https://example.com/anchor' ) ) ),
			)
		),
		container(
			array( 'flex_direction' => 'row', 'flex_gap' => gap( 30, 30 ) ),
			array(
				container( array( 'content_width' => 'full', 'width' => size( 50, '%' ) ), array( widget( 'image-box', array( 'image' => $photo, 'title_text' => 'Drawing', 'description_text' => 'Pencil first, pixels later.', 'link' => link( 'https://example.com/drawing' ) ) ) ), true ),
				container( array( 'content_width' => 'full', 'width' => size( 50, '%' ) ), array( widget( 'icon-box', array( 'selected_icon' => array( 'value' => 'fas fa-star', 'library' => 'fa-solid' ), 'title_text' => 'Polish', 'description_text' => 'Small things, done twice.', 'position' => 'left' ) ) ), true ),
			)
		),
		container(
			array(),
			array(
				widget( 'image-box', array( 'image' => $photo, 'title_text' => 'Beside', 'description_text' => 'The picture stands on the left.', 'position' => 'left' ) ),
				widget( 'star-rating', array( 'title' => 'Our coffee', 'rating' => 4.5 ) ),
				widget( 'icon-list', array( 'icon_list' => array( array( '_id' => 'aa1', 'text' => 'Written by people', 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ) ), array( '_id' => 'aa2', 'text' => 'Tested on old phones', 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ), 'link' => link( 'https://example.com/phones', true ) ) ) ) ),
				widget( 'counter', array( 'ending_number' => 1250, 'suffix' => '+', 'title' => 'cups of tea' ) ),
				widget( 'progress', array( 'title' => 'Patience', 'percent' => size( 80, '%' ), 'inner_text' => 'almost there' ) ),
				widget( 'testimonial', array( 'testimonial_content' => 'They listened first and drew later.', 'testimonial_image' => $portrait, 'testimonial_name' => 'Iryna Vale', 'testimonial_job' => 'Owner of Vale Bakery' ) ),
				widget( 'alert', array( 'alert_type' => 'warning', 'alert_title' => 'Closed on Friday', 'alert_description' => 'We are at sea.' ) ),
				widget( 'image-gallery', array( 'wp_gallery' => array_map( static fn( $image ) => array( 'id' => $image['id'], 'url' => $image['url'] ), $gallery ), 'gallery_columns' => 3, 'thumbnail_size' => 'medium_large' ) ),
				widget( 'image-carousel', array( 'carousel' => array_map( static fn( $image ) => array( 'id' => $image['id'], 'url' => $image['url'] ), $gallery ), 'thumbnail_size' => 'medium_large', 'slides_to_show' => '2' ) ),
				widget( 'social-icons', array( 'social_icon_list' => array( array( '_id' => 'bb1', 'social_icon' => array( 'value' => 'fab fa-facebook', 'library' => 'fa-brands' ), 'link' => link( 'https://example.com/facebook', true ) ), array( '_id' => 'bb2', 'social_icon' => array( 'value' => 'fab fa-github', 'library' => 'fa-brands' ), 'link' => link( 'https://example.com/github', true ) ) ) ) ),
				widget( 'audio', array( 'link' => link( 'https://soundcloud.com/example/waves' ) ) ),
				widget( 'shortcode', array( 'shortcode' => '[gallery ids="1"]' ) ),
				widget( 'html', array( 'html' => '<div class="stamp"><b>Made by hand</b></div>' ) ),
				widget( 'menu-anchor', array( 'anchor' => 'questions' ) ),
				widget( 'accordion', array( 'tabs' => array( array( '_id' => 'cc1', 'tab_title' => 'How long does it take?', 'tab_content' => '<p>About six weeks.</p>' ), array( '_id' => 'cc2', 'tab_title' => 'Do you travel?', 'tab_content' => '<p>Only by <strong>boat</strong>.</p>' ) ), 'title_typography_typography' => 'custom', 'title_typography_letter_spacing' => size( 1 ), 'title_typography_text_decoration' => 'underline' ) ),
				widget( 'toggle', array( 'tabs' => array( array( '_id' => 'dd1', 'tab_title' => 'The small print', 'tab_content' => '<p>There is none.</p>' ) ) ) ),
				widget( 'tabs', array( 'tabs' => array( array( '_id' => 'ee1', 'tab_title' => 'Morning', 'tab_content' => '<p>Sketches.</p>' ), array( '_id' => 'ee2', 'tab_title' => 'Evening', 'tab_content' => '<p>Code.</p>' ) ) ) ),
				widget( 'text-path', array( 'text' => 'Words on a wave', 'path' => 'wave' ) ),
				widget( 'wp-widget-search', array( 'wp' => array( 'title' => 'Find it' ) ) ),
				widget( 'wp-widget-recent-posts', array( 'wp' => array( 'title' => 'News', 'number' => 3 ) ) ),
				widget( 'button', array( 'text' => 'Big <b>red</b> button', 'link' => link( 'https://example.com/red', true ), 'button_type' => 'danger', 'size' => 'lg', 'align' => 'justify', 'button_background_hover_color' => '#AA0000', 'hover_color' => '#FFEEEE' ) + $font( 'typography', 20 ) ),
			)
		),
	),
);
