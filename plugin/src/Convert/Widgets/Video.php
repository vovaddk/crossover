<?php
/**
 * Video widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Embeds;
use Crossover\Convert\Factory;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes an Embed block, or a Video block for a file.
 */
final class Video implements Converter {

	/**
	 * Aspect ratios the Embed block has classes for.
	 */
	const RATIOS = array(
		'169' => '16-9',
		'219' => '21-9',
		'43'  => '4-3',
		'11'  => '1-1',
		'916' => '9-16',
	);

	/**
	 * Player options no embed block has.
	 */
	const OPTIONS = array( 'start', 'end', 'autoplay', 'mute', 'loop', 'cc_load_policy', 'yt_privacy', 'rel', 'color' );

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$type     = $settings->text( 'video_type', 'youtube' );
		if ( $settings->on( 'show_image_overlay' ) ) {
			$context->note( 'behaviour', 'the preview image is not shown before the video starts' );
			$settings->handled( 'image_overlay*', 'show_play_icon', 'play_icon*', 'lightbox*' );
		}
		$settings->handled( 'lazy_load', 'preload', 'showinfo', 'logo', 'vimeo_*', 'youtube_url', 'dailymotion_url', 'videopress_url', 'hosted_url', 'external_url', 'insert_url' );
		$ratio = str_replace( ':', '', $settings->text( 'aspect_ratio', '169' ) );
		return 'hosted' === $type ? $this->file( $node, $context, $ratio ) : $this->embed( $node, $context, $type, $ratio );
	}

	/**
	 * Video of a video service.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @param string  $type    Service.
	 * @param string  $ratio   Aspect ratio.
	 * @return \Crossover\Block\Block[]
	 */
	private function embed( Node $node, Context $context, string $type, string $ratio ): array {
		$settings = $node->settings;
		$media    = $settings->get( 'hosted_url' );
		$url      = 'videopress' === $type && ! $settings->on( 'insert_url' ) ? Controls::image_url( $media ) : $settings->text( $type . '_url' );
		if ( '' === $url ) {
			return array();
		}
		$options = array_filter( self::OPTIONS, static fn( $option ) => $settings->has( $option ) );
		if ( ! $settings->on( 'controls' ) && 'vimeo' !== $type ) {
			$options[] = 'controls';
		}
		if ( $options ) {
			$settings->handled( ...self::OPTIONS );
			$context->note( 'behaviour', 'player options ' . implode( ', ', $options ) );
		}
		$block = Embeds::block( $url, $context );
		if ( ! $block ) {
			$context->note( 'close', 'video as a link' );
			return array( $context->blocks()->paragraph( Factory::linked( esc_html( $url ), Factory::link( array( 'url' => $url ) ) ) ) );
		}
		if ( isset( self::RATIOS[ $ratio ] ) ) {
			$block->attrs['className'] = 'wp-embed-aspect-' . self::RATIOS[ $ratio ] . ' wp-has-aspect-ratio';
		} else {
			$context->note( 'close', 'aspect-ratio' );
		}
		return array( $block );
	}

	/**
	 * Video file.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @param string  $ratio   Aspect ratio.
	 * @return \Crossover\Block\Block[]
	 */
	private function file( Node $node, Context $context, string $ratio ): array {
		$settings = $node->settings;
		$media    = $settings->get( $settings->on( 'insert_url' ) ? 'external_url' : 'hosted_url' );
		$url      = Controls::image_url( $media );
		if ( '' === $url ) {
			return array();
		}
		foreach ( array( 'start', 'end', 'download_button' ) as $option ) {
			if ( $settings->has( $option ) ) {
				$context->note( 'behaviour', $option );
			}
			$settings->get( $option );
		}
		if ( '169' !== $ratio ) {
			$context->note( 'close', 'aspect-ratio' );
		}
		$poster  = Controls::image_url( $settings->get( 'poster' ) );
		$content = array(
			'src'         => $url,
			'controls'    => $settings->on( 'controls' ),
			'autoplay'    => $settings->on( 'autoplay' ),
			'loop'        => $settings->on( 'loop' ),
			'muted'       => $settings->on( 'mute' ),
			'playsInline' => $settings->on( 'autoplay' ),
			'poster'      => '' === $poster ? null : $poster,
		);
		$id      = is_array( $media ) && is_numeric( $media['id'] ?? null ) ? (int) $media['id'] : 0;
		return array( $context->blocks()->block( 'core/video', $id ? array( 'id' => $id ) : array(), $content ) );
	}
}
