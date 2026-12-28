<?php
/**
 * Nested tabs and accordion, a saved template used twice.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

$panel = static function ( $title, $text ) {
	return container( array( 'content_width' => 'full', '_title' => $title ), array( widget( 'heading', array( 'title' => $title, 'header_size' => 'h3' ) ), widget( 'text-editor', array( 'editor' => "<p>$text</p>" ) ) ), true );
};

$template = get_page_by_path( 'opening-hours', OBJECT, 'elementor_library' );
$template = $template ? $template->ID : wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Opening hours', 'post_name' => 'opening-hours' ) );
update_post_meta( $template, '_elementor_edit_mode', 'builder' );
update_post_meta( $template, '_elementor_template_type', 'container' );
update_post_meta(
	$template,
	'_elementor_data',
	wp_slash( wp_json_encode( array( container( array( 'background_background' => 'classic', 'background_color' => '#12355B', 'padding' => sides( 24, 24, 24, 24 ) ), array( widget( 'heading', array( 'title' => 'Open from nine to five', 'title_color' => '#FFFFFF', 'header_size' => 'h3' ) ) ) ) ) ) )
);

return array(
	'title'    => 'Nested things',
	'since'    => '3.21',
	'needs'    => array( 'container', 'nested-elements' ),
	'elements' => array(
		container(
			array( 'padding' => sides( 40, 20, 40, 20 ) ),
			array(
				widget(
					'nested-tabs',
					array( 'tabs' => array( array( '_id' => 'ta1', 'tab_title' => 'Boats' ), array( '_id' => 'ta2', 'tab_title' => 'Ropes' ) ) ),
					array( $panel( 'Old boats', 'We mend them in winter.' ), $panel( 'Good ropes', 'They smell of tar.' ) )
				),
				widget(
					'nested-accordion',
					array( 'items' => array( array( '_id' => 'tb1', 'item_title' => 'Where are you?', 'element_css_id' => 'where' ), array( '_id' => 'tb2', 'item_title' => 'Who are you?' ) ) ),
					array( $panel( 'By the pier', 'Look for the green door.' ), $panel( 'Four people', 'And a very old dog.' ) )
				),
				widget( 'template', array( 'template_id' => (string) $template ) ),
				array( 'widgetType' => 'global', 'templateID' => $template ) + widget( 'global', array() ),
			)
		),
	),
);
