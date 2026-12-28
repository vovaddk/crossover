<?php
/**
 * Unknown widgets, missing pictures, broken HTML and hostile values. Written directly, as Elementor would clean it.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

return array(
	'title'    => 'Rough seas',
	'since'    => '3.16',
	'raw'      => true,
	'needs'    => array( 'container' ),
	'elements' => array(
		container(
			array( 'custom_css' => 'selector { border: 9px }', '_element_id' => 'top"onmouseover="alert(1)' ),
			array(
				widget( 'price-table', array( 'heading' => 'Captain plan', 'sub_heading' => 'For big boats', 'price' => '49', 'features_list' => array( array( '_id' => 'f1', 'item_text' => 'Two sails' ), array( '_id' => 'f2', 'item_text' => 'One anchor' ) ), 'button_text' => 'Come aboard', 'link' => link( 'https://example.com/captain' ), 'button_background_color' => '#123456' ) ),
				widget( 'form', array( 'form_name' => 'Contact', 'form_fields' => array( array( '_id' => 'g1', 'field_type' => 'text', 'field_label' => 'Your name', 'placeholder' => 'Name' ), array( '_id' => 'g2', 'field_type' => 'email', 'field_label' => 'Your email', 'required' => 'true' ) ), 'button_text' => 'Send it' ) ),
				widget( 'mystery', array( 'speed' => 5 ) ),
				widget( 'image', array( 'image' => array( 'id' => 999999, 'url' => 'https://example.com/gone.jpg', 'alt' => 'Gone "photo" <b>' ) ) ),
				widget( 'heading', array( 'title' => 'Five < six & seven > six <script>alert(1)</script> "quotes" --> <!-- wp:html -->', 'title_color' => 'red;}</style><script>alert(2)</script>' ) ),
				widget( 'text-editor', array( 'editor' => '<p>Unclosed <strong>bold<p>Next <a href="javascript:alert(3)" onclick="alert(4)">bad link</a> <img src=x onerror=alert(5)></p><div><p>In a div</p>loose words</div>[unknown_code id="1"] Українські слова 🚢' ) ),
				widget( 'button', array( 'text' => '<img src=x onerror=alert(6)>Click', 'link' => array( 'url' => 'javascript:alert(7)' ) ) ),
				widget( 'heading', array( 'title' => array( 'not', 'a', 'string' ) ) ),
				widget( 'html', array( 'html' => '<script>window.stamped = true;</script><p>Raw words</p>' ) ),
				'not an element',
				array( 'elType' => 'widget' ),
			)
		),
	),
);
