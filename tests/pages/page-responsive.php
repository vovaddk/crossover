<?php
/**
 * Grid, different values for tablets and phones, hidden elements, hover looks and things blocks cannot do.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

$tile = static function ( $title, $settings = array() ) {
	return container(
		array( 'content_width' => 'full', 'background_background' => 'classic', 'background_color' => '#E8EEF5', 'padding' => sides( 20, 20, 20, 20 ) ) + $settings,
		array( widget( 'heading', array( 'title' => $title, 'header_size' => 'h4' ) ) ),
		true
	);
};

return array(
	'title'    => 'Three screens',
	'since'    => '3.21',
	'needs'    => array( 'container', 'container_grid' ),
	'elements' => array(
		container(
			array(
				'background_background'     => 'gradient',
				'background_color'          => '#12355B',
				'background_color_b'        => '#C8553D',
				'background_gradient_angle' => size( 120, 'deg' ),
				'padding'                   => sides( 100, 20, 100, 20 ),
				'padding_tablet'            => sides( 70, 20, 70, 20 ),
				'padding_mobile'            => sides( 40, 16, 40, 16 ),
				'min_height'                => size( 400 ),
				'flex_justify_content'      => 'center',
			),
			array(
				widget(
					'heading',
					array(
						'title'                       => 'One page, three screens',
						'header_size'                 => 'h1',
						'align'                       => 'center',
						'align_mobile'                => 'left',
						'title_color'                 => '#FFFFFF',
						'typography_typography'       => 'custom',
						'typography_font_size'        => size( 60 ),
						'typography_font_size_tablet' => size( 44 ),
						'typography_font_size_mobile' => size( 32 ),
					)
				),
				widget( 'text-editor', array( 'editor' => '<p>Only on large screens.</p>', 'text_color' => '#FFFFFF', 'align' => 'center', 'hide_mobile' => 'hidden-mobile', 'hide_tablet' => 'hidden-tablet' ) ),
				widget( 'text-editor', array( 'editor' => '<p>Only on phones.</p>', 'text_color' => '#FFFFFF', 'hide_desktop' => 'hidden-desktop', 'hide_tablet' => 'hidden-tablet' ) ),
			)
		),
		container(
			array(
				'container_type'           => 'grid',
				'grid_columns_grid'        => size( 4, 'fr' ),
				'grid_columns_grid_tablet' => size( 2, 'fr' ),
				'grid_columns_grid_mobile' => size( 1, 'fr' ),
				'grid_gaps'                => array( 'column' => '20', 'row' => '20', 'isLinked' => true, 'unit' => 'px' ),
				'padding'                  => sides( 60, 20, 60, 20 ),
			),
			array( $tile( 'North' ), $tile( 'East' ), $tile( 'South' ), $tile( 'West' ) )
		),
		container(
			array( 'flex_direction' => 'row', 'flex_direction_mobile' => 'column-reverse', 'flex_wrap' => 'wrap', 'flex_justify_content' => 'space-between' ),
			array(
				widget( 'button', array( 'text' => 'Left', 'link' => link( '#left' ) ) ),
				widget( 'button', array( 'text' => 'Middle', 'link' => link( '#middle' ), '_animation' => 'fadeInUp' ) ),
				widget( 'spacer', array( 'space' => size( 20 ), '_flex_size' => 'grow' ) ),
				widget( 'button', array( 'text' => 'Right', 'link' => link( '#right' ), '_transform_rotate_popover' => 'transform', '_transform_rotateZ_effect' => size( 5, 'deg' ) ) ),
			)
		),
		container(
			array( 'position' => 'absolute', 'background_background' => 'classic', 'background_color' => '#FFF2CC' ),
			array( widget( 'heading', array( 'title' => 'I was glued to the corner', 'header_size' => 'p', 'custom_css' => 'selector { color: red }' ) ) )
		),
	),
);
