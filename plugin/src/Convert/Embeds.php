<?php
/**
 * Video addresses.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the public address of a video, because the Embed block wants the page and not the player.
 */
final class Embeds {

	const PROVIDERS = array(
		'youtube'     => '~^(?:https?:)?//(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~i',
		'vimeo'       => '~^(?:https?:)?//(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:/([0-9a-f]{6,})|[^#]*[?&]h=([0-9a-f]{6,}))?~i',
		'dailymotion' => '~^(?:https?:)?//(?:www\.)?(?:dailymotion\.com/(?:embed/)?video|dai\.ly)/([a-z0-9]+)~i',
		'videopress'  => '~^(?:https?:)?//(?:www\.)?(?:videopress\.com|video\.wordpress\.com)/(?:v|embed)/(\w+)~i',
	);

	const PAGES = array(
		'youtube'     => 'https://www.youtube.com/watch?v=%s',
		'vimeo'       => 'https://vimeo.com/%s',
		'dailymotion' => 'https://www.dailymotion.com/video/%s',
		'videopress'  => 'https://videopress.com/v/%s',
	);

	/**
	 * Embed block for a video address, or null when the provider is unknown.
	 *
	 * @param string  $url     Address.
	 * @param Context $context Context.
	 */
	public static function block( string $url, Context $context ): ?Block {
		foreach ( self::PROVIDERS as $provider => $pattern ) {
			if ( ! preg_match( $pattern, trim( $url ), $match ) ) {
				continue;
			}
			$page = sprintf( self::PAGES[ $provider ], $match[1] );
			if ( 'vimeo' === $provider ) {
				// Videos that are not listed open only with their secret.
				$secret = ( $match[2] ?? '' ) . ( $match[3] ?? '' );
				$page  .= '' === $secret ? '' : '/' . $secret;
			}
			return $context->blocks()->block(
				'core/embed',
				array(
					'url'              => $page,
					'type'             => 'video',
					'providerNameSlug' => $provider,
					'responsive'       => true,
					'className'        => 'wp-embed-aspect-16-9 wp-has-aspect-ratio',
				)
			);
		}
		return null;
	}
}
