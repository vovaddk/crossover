<?php
/**
 * The first path: containers, headings, text, an image and buttons.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

return array(
	'title'    => 'Lanternfish Studio',
	'since'    => '3.16',
	'needs'    => array( 'container' ),
	'elements' => array(
		container(
			array(
				'background_background' => 'classic',
				'__globals__'           => array( 'background_color' => 'globals/colors?id=c0ffee1' ),
				'padding'               => sides( 90, 20, 90, 20 ),
				'padding_mobile'        => sides( 48, 20, 48, 20 ),
				'flex_direction'        => 'row',
				'flex_gap'              => gap( 40, 40 ),
				'flex_align_items'      => 'center',
				'html_tag'              => 'section',
				'_title'                => 'Hero',
			),
			array(
				container(
					array(
						'content_width' => 'full',
						'width'         => size( 55, '%' ),
						'padding'       => sides( 0, 0, 0, 0 ),
					),
					array(
						widget(
							'heading',
							array(
								'title'                       => 'Quiet websites for loud ideas',
								'header_size'                 => 'h1',
								'typography_typography'       => 'custom',
								'typography_font_size'        => size( 56 ),
								'typography_font_size_mobile' => size( 34 ),
								'typography_line_height'      => size( 1.1, 'em' ),
							)
						),
						widget(
							'text-editor',
							array(
								'editor'                => '<p>Lanternfish is a small studio by the harbour. We draw, write and build pages that <strong>load fast</strong> and <a href="https://example.com/method">stay easy to edit</a>.</p>',
								'typography_typography' => 'custom',
								'typography_font_size'  => size( 18 ),
							)
						),
						widget(
							'button',
							array(
								'text' => 'See our work',
								'link' => link( 'https://example.com/work' ),
								'size' => 'md',
							)
						),
					),
					true
				),
				container(
					array(
						'content_width' => 'full',
						'width'         => size( 45, '%' ),
						'padding'       => sides( 0, 0, 0, 0 ),
					),
					array(
						widget(
							'image',
							array(
								'image'               => picture( 'harbour', 'A harbour at dawn' ),
								'image_size'          => 'large',
								'image_border_radius' => sides( 16, 16, 16, 16 ),
							)
						),
					),
					true
				),
			)
		),
		container(
			array(
				'padding'  => sides( 70, 20, 70, 20 ),
				'flex_gap' => gap( 24, 24 ),
			),
			array(
				widget(
					'heading',
					array(
						'title' => 'What we do',
						'align' => 'center',
					)
				),
				container(
					array(
						'content_width'  => 'full',
						'flex_direction' => 'row',
						'flex_gap'       => gap( 24, 24 ),
						'padding'        => sides( 0, 0, 0, 0 ),
					),
					array_map(
						static function ( $card ) {
							return container(
								array(
									'content_width'         => 'full',
									'background_background' => 'classic',
									'background_color'      => '#FFFFFF',
									'border_border'         => 'solid',
									'border_width'          => sides( 1, 1, 1, 1 ),
									'border_color'          => '#D9D4C8',
									'border_radius'         => sides( 12, 12, 12, 12 ),
									'padding'               => sides( 28, 28, 28, 28 ),
									'flex_gap'              => gap( 12, 12 ),
								),
								array(
									widget(
										'heading',
										array(
											'title'       => $card[0],
											'header_size' => 'h3',
											'typography_typography' => 'custom',
											'typography_font_size' => size( 24 ),
										)
									),
									widget( 'text-editor', array( 'editor' => '<p>' . $card[1] . '</p>' ) ),
								),
								true
							);
						},
						array(
							array( 'Design', 'Layouts drawn for real words, not for grey boxes.' ),
							array( 'Writing', 'Short texts that say what you do and for whom.' ),
							array( 'Building', 'Pages your team can change without calling us.' ),
						)
					),
					true
				),
			)
		),
		container(
			array(
				'background_background' => 'classic',
				'__globals__'           => array( 'background_color' => 'globals/colors?id=primary' ),
				'padding'               => sides( 60, 20, 60, 20 ),
				'flex_align_items'      => 'center',
			),
			array(
				widget(
					'heading',
					array(
						'title'       => 'Have a loud idea?',
						'title_color' => '#FFFFFF',
						'align'       => 'center',
						'_margin'     => sides( 0, 0, 12, 0 ),
					)
				),
				widget(
					'button',
					array(
						'text'  => 'Write to us',
						'link'  => link( 'mailto:hello@example.com' ),
						'align' => 'center',
					)
				),
			)
		),
	),
);
