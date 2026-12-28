<?php
/**
 * Old layout: sections, columns, an inner section, different widths and margins.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

return array(
	'title'    => 'Old sections',
	'since'    => '3.0',
	'elements' => array(
		section(
			array(
				'background_background'         => 'classic',
				'background_image'              => picture( 'storm', 'Storm over the sea', 1600, 900 ),
				'background_size'               => 'cover',
				'background_position'           => 'center center',
				'background_overlay_background' => 'classic',
				'background_overlay_color'      => '#12355B',
				'background_overlay_opacity'    => size( 0.6 ),
				'height'                        => 'min-height',
				'custom_height'                 => size( 420 ),
				'content_position'              => 'middle',
			),
			array(
				column(
					100,
					array(
						widget( 'heading', array( 'title' => 'Built before containers', 'header_size' => 'h1', 'align' => 'center', 'title_color' => '#FFFFFF' ) ),
						widget( 'text-editor', array( 'editor' => '<p>Sections and columns still hold many sites together.</p>', 'align' => 'center', 'text_color' => '#FFFFFF' ) ),
						widget( 'button', array( 'text' => 'Read the story', 'link' => link( 'https://example.com/story' ), 'align' => 'center' ) ),
					)
				),
			)
		),
		section(
			array( 'padding' => sides( 60, 0, 60, 0 ), 'gap' => 'wide' ),
			array(
				column( 33.33, array( widget( 'heading', array( 'title' => 'One third', 'header_size' => 'h3' ) ), widget( 'text-editor', array( 'editor' => '<p>The first of three equal columns.</p>' ) ) ) ),
				column( 33.33, array( widget( 'heading', array( 'title' => 'Two thirds', 'header_size' => 'h3' ) ), widget( 'text-editor', array( 'editor' => '<p>The second one has a bit more to say than the others.</p>' ) ) ) ),
				column( 33.33, array( widget( 'heading', array( 'title' => 'Three thirds', 'header_size' => 'h3' ) ), widget( 'text-editor', array( 'editor' => '<p>The third.</p>' ) ) ) ),
			)
		),
		section(
			array( 'background_background' => 'classic', 'background_color' => '#F2F4F7' ),
			array(
				column( 66.0, array( widget( 'image', array( 'image' => picture( 'mast', 'A tall mast' ), '_margin' => sides( 0, 0, 30, 0 ) ) ) ), array( 'padding' => sides( 30, 30, 30, 30 ) ) ),
				column(
					34.0,
					array(
						widget( 'heading', array( 'title' => 'Side column', 'header_size' => 'h2' ) ),
						section(
							array(),
							array(
								column( 50, array( widget( 'button', array( 'text' => 'Yes', 'link' => link( '#yes' ) ) ) ) ),
								column( 50, array( widget( 'button', array( 'text' => 'No', 'link' => link( '#no' ), 'background_color' => '#54595F' ) ) ) ),
							),
							true
						),
					),
					array( 'background_background' => 'classic', 'background_color' => '#FFFFFF', 'padding' => sides( 30, 30, 30, 30 ), 'margin' => sides( 10, 10, 10, 10 ) )
				),
			)
		),
	),
);
