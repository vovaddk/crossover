<?php
/**
 * Keeps the content of widgets that nobody can convert.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Block;
use Crossover\Elementor\Controls;
use Crossover\Elementor\Node;
use Crossover\Elementor\Printer;

defined( 'ABSPATH' ) || exit;

/**
 * The words, links and images of an unknown widget become plain blocks inside a marked group.
 */
final class Fallback implements Converter {

	const MARK = 'crossover-not-converted';

	/**
	 * Settings that usually hold something a visitor can read.
	 */
	const TEXTS = '/(^|_)(title|text|content|description|heading|subtitle|label|name|caption|html|editor|address|quote|question|answer|excerpt|message|price|prefix|suffix|job|position|features?|item|tab|cta)(_|$)/';

	/**
	 * Marked group with everything that could be read.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @return Block[]
	 */
	public function convert( Node $node, Context $context ): array {
		$node->settings->handled( ...array_map( 'strval', array_keys( is_array( $node->raw['settings'] ?? null ) ? $node->raw['settings'] : array() ) ) );
		if ( $node->children ) {
			$blocks = $context->stack( $node->children );
		} else {
			$html   = self::rendered( $node );
			$blocks = null === $html ? $this->from_settings( $node, $context ) : $context->html( $html );
		}
		$context->note( $blocks ? 'unknown' : 'unreadable', $node->type );
		return array( $context->blocks()->missing( $node->type, $blocks ) );
	}

	/**
	 * What Elementor prints for the widget, or null when it cannot.
	 *
	 * @param Node $node Widget.
	 */
	public static function rendered( Node $node ): ?string {
		if ( ! did_action( 'elementor/init' ) || ! class_exists( '\Elementor\Plugin' ) || empty( $node->raw['elType'] ) ) {
			return null;
		}
		$level = ob_get_level();
		ob_start();
		try {
			$element = \Elementor\Plugin::$instance->elements_manager->create_element_instance( $node->raw );
			if ( ! $element ) {
				return null;
			}
			Printer::run( static fn() => self::as_visitor( static fn() => $element->print_element() ) );
			return (string) ob_get_contents();
		} catch ( \Throwable $error ) {
			return null;
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	/**
	 * Runs something the way a visitor would see it. Otherwise a text like "signed in as ..." could end up in the page.
	 *
	 * @param callable $work Work.
	 * @return mixed Its result.
	 */
	public static function as_visitor( callable $work ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			return $work();
		} finally {
			wp_set_current_user( $user );
		}
	}

	/**
	 * Reads texts, links and images straight from the settings.
	 *
	 * @param Node    $node    Widget.
	 * @param Context $context Context.
	 * @return Block[]
	 */
	private function from_settings( Node $node, Context $context ): array {
		$blocks   = array();
		$settings = $node->raw['settings'] ?? array();
		$this->read( is_array( $settings ) ? $settings : array(), $context, $blocks );
		return $blocks;
	}

	/**
	 * Reads one level of settings.
	 *
	 * @param array<int|string, mixed> $values  Settings.
	 * @param Context                  $context Context.
	 * @param Block[]                  $blocks  Receives the blocks.
	 */
	private function read( array $values, Context $context, array &$blocks ): void {
		foreach ( $values as $key => $value ) {
			$key = (string) $key;
			if ( '' !== $key && '_' === $key[0] ) {
				continue;
			}
			if ( is_string( $value ) && preg_match( self::TEXTS, $key ) && ! preg_match( '/_(size|tag|align|color|typography|position|type|style|weight|family|unit|view|width)$|^#|^globals\//', $key ) && preg_match( '/\p{L}/u', wp_strip_all_tags( $value ) ) ) {
				array_push( $blocks, ...$context->html( $value ) );
				continue;
			}
			if ( ! is_array( $value ) ) {
				continue;
			}
			if ( isset( $value['url'] ) && is_string( $value['url'] ) ) {
				if ( array_key_exists( 'id', $value ) || array_key_exists( 'alt', $value ) ) {
					$image = '' === Controls::image_url( $value ) ? null : $context->blocks()->image( $value );
					if ( $image ) {
						$blocks[] = $image;
					}
				} else {
					$link = Factory::link( $value );
					if ( $link ) {
						$blocks[] = $context->blocks()->paragraph( Factory::linked( esc_html( $link['href'] ), $link ) );
					}
				}
				continue;
			}
			if ( isset( $value[0] ) && is_array( $value[0] ) ) {
				foreach ( $value as $row ) {
					if ( is_array( $row ) ) {
						$this->read( $row, $context, $blocks );
					}
				}
			}
		}
	}
}
