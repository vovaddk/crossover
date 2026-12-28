<?php
/**
 * Elementor V4: atomic elements with styles in classes.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

$prop   = static fn( $type, $value ) => array( '$$type' => $type, 'value' => $value );
$pixels = static fn( $size, $unit = 'px' ) => $prop( 'size', array( 'size' => $size, 'unit' => $unit ) );
// Elementor has changed the format of texts several times, so it is asked which one it wants.
$heading = '\Elementor\Modules\AtomicWidgets\Elements\Atomic_Heading\Atomic_Heading';
$format  = 'string';
if ( class_exists( $heading ) ) {
	$schema = $heading::get_props_schema()['title'];
	$format = method_exists( $schema, 'get_prop_types' ) ? key( array_diff_key( $schema->get_prop_types(), array( 'dynamic' => 1, 'overridable' => 1 ) ) ) : $schema->get_key();
}
$words   = static function ( $html ) use ( $prop, $format ) {
	switch ( $format ) {
		case 'html-v3':
			return $prop( $format, array( 'content' => $prop( 'string', $html ), 'children' => array() ) );
		case 'html-v2':
			return $prop( $format, array( 'content' => $html, 'children' => array() ) );
	}
	return $prop( $format, $html );
};
$element = static function ( $type, $settings, $children = array(), $variants = array() ) use ( $prop ) {
	$id     = id();
	$class  = 'e-' . $id . '-' . substr( md5( $id ), 0, 7 );
	$is_box = in_array( $type, array( 'e-flexbox', 'e-div-block', 'e-grid' ), true );
	$styles = array();
	if ( $variants ) {
		$settings['classes'] = $prop( 'classes', array( $class ) );
		$styles[ $class ]    = array( 'id' => $class, 'label' => 'local', 'type' => 'class', 'variants' => array() );
		foreach ( $variants as $device => $props ) {
			$styles[ $class ]['variants'][] = array( 'meta' => array( 'breakpoint' => $device, 'state' => null ), 'props' => $props, 'custom_css' => null );
		}
	}
	return array( 'id' => $id, 'elType' => $is_box ? $type : 'widget', 'isInner' => false, 'settings' => $settings, 'elements' => $children, 'styles' => $styles, 'editor_settings' => array(), 'version' => '0.0' ) + ( $is_box ? array() : array( 'widgetType' => $type ) );
};

return array(
	'title'    => 'Atomic page',
	'since'    => '4.0',
	'needs'    => array( 'container', 'e_atomic_elements', 'e_classes' ),
	'elements' => array(
		$element(
			'e-div-block',
			array( 'tag' => $prop( 'string', 'section' ) ),
			array(
				$element( 'e-heading', array( 'title' => $words( 'Atoms make boats' ), 'tag' => $prop( 'string', 'h1' ) ), array(), array( 'desktop' => array( 'color' => $prop( 'global-color-variable', 'e-gv-1a2b3c1' ), 'font-family' => $prop( 'global-font-variable', 'e-gv-1a2b3c2' ), 'font-size' => $pixels( 48 ), 'font-weight' => $prop( 'string', '700' ), 'text-align' => $prop( 'string', 'center' ) ), 'mobile' => array( 'font-size' => $pixels( 30 ) ) ) ),
				$element( 'e-paragraph', array( 'paragraph' => $words( 'The new editor keeps its styles in <strong>classes</strong>.' ) ), array(), array( 'desktop' => array( 'font-size' => $pixels( 18 ), 'text-align' => $prop( 'string', 'center' ) ) ) ),
			),
			array( 'desktop' => array( 'padding' => $pixels( 60 ), 'background' => $prop( 'background', array( 'color' => $prop( 'color', '#f6efe4' ) ) ) ) )
		),
		$element(
			'e-flexbox',
			array(),
			array(
				$element( 'e-image', array( 'image' => $prop( 'image', array( 'src' => $prop( 'image-src', array( 'id' => $prop( 'image-attachment-id', picture( 'harbour', 'A harbour at dawn' )['id'] ), 'url' => null ) ), 'size' => $prop( 'string', 'medium' ) ) ) ) ),
				$element( 'e-button', array( 'text' => $words( 'Sail away' ), 'link' => $prop( 'link', array( 'destination' => $prop( 'url', 'https://example.com/sail' ), 'isTargetBlank' => $prop( 'boolean', true ), 'tag' => $prop( 'string', 'a' ) ) ) ) ),
			),
			array( 'desktop' => array( 'gap' => $pixels( 24 ), 'align-items' => $prop( 'string', 'center' ), 'justify-content' => $prop( 'string', 'center' ), 'padding' => $pixels( 40 ) ) )
		),
		$element( 'e-divider', array() ),
	),
);
