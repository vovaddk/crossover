<?php
/**
 * Why something looks or works differently after the conversion.
 *
 * @package Crossover
 */

namespace Crossover\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Notes are stored as codes with a detail, so that a report can be shown in the language of the reader.
 */
final class Reasons {

	/**
	 * Setting names that belong to one reason. The first match wins.
	 */
	const SETTINGS = array(
		'dynamic'     => '/^__dynamic__/',
		'breakpoints' => '/_(widescreen|laptop|tablet_extra|mobile_extra)$/',
		'custom-css'  => '/custom_css$/',
		'attributes'  => '/^_?attributes$|custom_attributes$/',
		'motion'      => '/^(motion_fx|_?background_motion_fx|sticky|handle_motion|scroll_)/',
		'transform'   => '/^_?transform_|_transform_/',
		'mask'        => '/^_mask/',
		'animation'   => '/animation|_transition/',
		'hover'       => '/hover|_active_|_focus|:hover/',
		'position'    => '/^_?(position|z_index|offset_)|^_offset/',
		'shape'       => '/^shape_divider/',
		'background'  => '/^_?background(_overlay)?_(video|slideshow|play_once|privacy)/',
		'filter'      => '/css_filter|blend_mode|_(blur|brightness|contrast|saturate|hue)$/',
		'icon'        => '/icon/',
	);

	/**
	 * Notes that inform but do not make an element less exact.
	 */
	const INFORMATION = array( 'merged', 'lightbox', 'pattern' );

	/**
	 * Reason for a setting that nobody has read.
	 *
	 * @param string $setting Setting name.
	 */
	public static function of_setting( string $setting ): string {
		foreach ( self::SETTINGS as $code => $pattern ) {
			if ( preg_match( $pattern, $setting ) ) {
				return $code;
			}
		}
		return 'setting';
	}

	/**
	 * Sentence for a note.
	 *
	 * @param string $code   Reason.
	 * @param string $detail Names, values.
	 */
	public static function text( string $code, string $detail = '' ): string {
		$texts = array(
			/* translators: %s: names or values. */
			'design'      => __( 'This block has no setting for: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'close'       => __( 'Set to the closest value: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'responsive'  => __( 'Different values for tablets or phones are not kept: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'breakpoints' => __( 'WordPress has no such screen size: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'hover'       => __( 'The look on hover, or while something is open, is not kept: %s.', 'crossover' ),
			'animation'   => __( 'Entrance animations are not kept.', 'crossover' ),
			'motion'      => __( 'Scrolling, mouse and sticky effects are not kept.', 'crossover' ),
			'transform'   => __( 'Rotation, scale and shift are not kept.', 'crossover' ),
			'mask'        => __( 'The mask is not kept.', 'crossover' ),
			'custom-css'  => __( 'Custom CSS is not kept, because its selectors belong to Elementor.', 'crossover' ),
			/* translators: %s: names or values. */
			'attributes'  => __( 'Custom HTML attributes are not kept: %s.', 'crossover' ),
			'position'    => __( 'Absolute or fixed position is not kept: the element is in the normal flow.', 'crossover' ),
			'shape'       => __( 'The shape divider is not kept.', 'crossover' ),
			'background'  => __( 'Background video, slideshow or several background layers are not kept.', 'crossover' ),
			'filter'      => __( 'CSS filters and blend modes are not kept.', 'crossover' ),
			'order'       => __( 'The order of elements on small screens is not kept.', 'crossover' ),
			'overflow'    => __( 'Overflow is not kept.', 'crossover' ),
			/* translators: %s: names or values. */
			'link'        => __( 'The whole box was a link; the address was: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'icon'        => __( 'The icon is not kept: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'dynamic'     => __( 'The value came from another place and was copied as it is now: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'empty'       => __( 'The value comes from another place and is empty here: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'behaviour'   => __( 'It works differently now: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'setting'     => __( 'Settings that have no equivalent: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'unknown'     => __( 'There is no converter for this widget. Its content was kept as ordinary blocks: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'unreadable'  => __( 'There is no converter for this widget and no content could be read from it: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'failed'      => __( 'The converter stopped with an error; the content was kept as ordinary blocks: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'template'    => __( 'The saved template was not found: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'copied'      => __( 'The content came from the site itself and was copied as it is now: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'script'      => __( 'The content is made by a script in the browser or by another plugin: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'kept-html'   => __( 'A part has no block and stays as HTML: %s.', 'crossover' ),
			'merged'      => __( 'Drawn by its parent: a box without a look of its own needs no block.', 'crossover' ),
			'lightbox'    => __( 'The lightbox of WordPress is used.', 'crossover' ),
			/* translators: %s: names or values. */
			'pattern'     => __( 'Saved as a synced pattern, so it is still edited in one place: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'outdated'    => __( 'The pattern was edited by hand or is already live on another page, so later changes of the saved template are not in it: %s.', 'crossover' ),
			/* translators: %s: names or values. */
			'inside'      => __( 'Inside the saved template: %s', 'crossover' ),
			/* translators: %s: names or values. */
			'fonts'       => __( 'Elementor loaded these fonts itself. Install them in Appearance → Fonts, or the page falls back to a similar font: %s.', 'crossover' ),
			'theme'       => __( 'Links inside texts, captions and the space between paragraphs follow the theme now.', 'crossover' ),
			'canvas'      => __( 'The page used the Elementor Canvas, which has no header and footer. The theme shows them again.', 'crossover' ),
			'page-css'    => __( 'The page has custom CSS in Elementor that is not kept.', 'crossover' ),
			/* translators: %s: names or values. */
			'page-look'   => __( 'Page settings that have no equivalent: %s.', 'crossover' ),
			/* translators: 1: pixels in Elementor, 2: pixels in WordPress. */
			'screens'     => __( 'Elementor changes the layout at %1$s pixels, WordPress at %2$s.', 'crossover' ),
			'filtered'    => __( 'WordPress removed code that your user role may not save.', 'crossover' ),
			'presets'     => __( 'Your user role may not change the global styles, so colours and fonts are stored in the blocks.', 'crossover' ),
		);
		$text  = $texts[ $code ] ?? $code;
		if ( 'screens' === $code ) {
			return vsprintf( $text, array_pad( explode( '|', $detail, 2 ), 2, '' ) );
		}
		if ( false === strpos( $text, '%s' ) ) {
			return $text;
		}
		return '' === $detail ? trim( preg_replace( '/\s*[:;][^:;]*%s\.?$/', '.', $text ) ) : str_replace( '%s', $detail, $text );
	}
}
