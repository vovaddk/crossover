<?php
/**
 * Social Icons widget.
 *
 * @package Crossover
 */

namespace Crossover\Convert\Widgets;

use Crossover\Convert\Context;
use Crossover\Convert\Converter;
use Crossover\Convert\Factory;
use Crossover\Convert\Icons;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Css;
use Crossover\Elementor\Node;
use Crossover\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Becomes Social Icons.
 */
final class SocialIcons implements Converter {

	/**
	 * Services the block knows by the same name.
	 */
	const SERVICES = array( 'amazon', 'bandcamp', 'behance', 'bluesky', 'codepen', 'deviantart', 'discord', 'dribbble', 'dropbox', 'etsy', 'facebook', 'flickr', 'foursquare', 'github', 'goodreads', 'google', 'gravatar', 'instagram', 'lastfm', 'linkedin', 'mastodon', 'medium', 'meetup', 'patreon', 'pinterest', 'reddit', 'skype', 'snapchat', 'soundcloud', 'spotify', 'telegram', 'threads', 'tiktok', 'tumblr', 'twitch', 'twitter', 'vimeo', 'vk', 'whatsapp', 'wordpress', 'yelp', 'youtube' );

	/**
	 * Other names of the same services.
	 */
	const NAMES = array(
		'facebook-f'  => 'facebook',
		'linkedin-in' => 'linkedin',
		'x-twitter'   => 'x',
		'500px'       => 'fivehundredpx',
		'envelope'    => 'mail',
		'rss'         => 'feed',
		'pinterest-p' => 'pinterest',
		'vimeo-v'     => 'vimeo',
		'medium-m'    => 'medium',
	);

	/**
	 * Blocks for the widget.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 */
	public function convert( Node $node, Context $context ): array {
		$settings = $node->settings;
		$links    = array();
		$opens    = false;
		foreach ( $context->rows( $settings, 'social_icon_list' ) as $row ) {
			$icon    = $row->items( 'social_icon' )['value'] ?? '';
			$name    = is_string( $icon ) ? preg_replace( '/-(square|alt|plus-g)$/', '', Icons::name( $icon ) ) : '';
			$service = self::NAMES[ $name ] ?? $name;
			if ( ! in_array( $service, self::SERVICES, true ) && ! in_array( $service, self::NAMES, true ) ) {
				$context->note( 'icon', is_string( $icon ) ? $icon : 'SVG' );
				$service = 'chain';
			}
			$link  = Factory::link( $row->get( 'link' ) );
			$opens = $opens || isset( $link['linkTarget'] );
			$row->handled( 'social', 'item_icon_*', '__fa4_migrated' );
			$context->leftovers( $row );
			$links[] = $context->blocks()->block(
				'core/social-link',
				array(
					'url'     => $link['href'] ?? '#',
					'service' => $service,
				)
			);
		}
		if ( ! $links ) {
			return array();
		}
		$attrs = array();
		if ( $opens ) {
			$attrs['openInNewTab'] = true;
		}
		$colors = new Style();
		if ( 'custom' === $settings->text( 'icon_color', 'default' ) ) {
			Controls::color( $settings, 'icon_primary_color', $colors, 'background' );
			Controls::color( $settings, 'icon_secondary_color', $colors, 'color' );
			if ( $colors->get( 'color' ) ) {
				$attrs['iconColorValue'] = $context->css( $colors->get( 'color' ) );
			}
			if ( $colors->get( 'background' ) ) {
				$attrs['iconBackgroundColorValue'] = $context->css( $colors->get( 'background' ) );
			}
		}
		$pixels = Css::pixels( Css::size( $settings->get( 'icon_size' ) ) ) ?? 25.0;
		if ( $pixels <= 18 ) {
			$attrs['size'] = 'has-small-icon-size';
		} elseif ( $pixels >= 42 ) {
			$attrs['size'] = 'has-huge-icon-size';
		} elseif ( $pixels >= 30 ) {
			$attrs['size'] = 'has-large-icon-size';
		}
		$context->note( 'close', 'circle' === $settings->text( 'shape', 'rounded' ) ? 'size' : 'round shape and size' );
		$settings->handled( 'icon_padding*', 'row_gap*', 'columns*', 'border_radius*', 'icon_size_*' );

		$place = Style::of( array( 'text-align' => 'center' ) );
		Heading::align( $settings, 'align', $place );
		$block = $context->blocks()->block( 'core/social-links', $attrs, array(), $links );
		$context->blocks()->justify( $block, $place );
		$gap = Css::size( $settings->get( 'icon_spacing' ) ) ?? '5px';
		return array(
			$context->style(
				$block,
				Style::of(
					array(
						'row-gap'    => $gap,
						'column-gap' => $gap,
					)
				)
			),
		);
	}
}
