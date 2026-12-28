<?php
/**
 * Converters by widget name.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * A converter registered later replaces an earlier one, so other code can also change how known widgets are converted.
 */
final class Registry {

	/**
	 * Converters.
	 *
	 * @var array<string, callable|Converter|string>
	 */
	private $converters = array();

	/**
	 * Adds a converter.
	 *
	 * @param string                    $widget    Widget name.
	 * @param callable|Converter|string $converter Converter, a function, or the name of a Converter class.
	 * @throws \InvalidArgumentException When it is none of these.
	 */
	public function add( string $widget, $converter ): void {
		$is_class = is_string( $converter ) && is_subclass_of( $converter, Converter::class );
		if ( ! $converter instanceof Converter && ! $is_class && ! is_callable( $converter ) ) {
			throw new \InvalidArgumentException( esc_html( "The converter for $widget is neither a function nor a Converter." ) );
		}
		$this->converters[ $widget ] = $converter;
	}

	/**
	 * Function that converts a widget.
	 *
	 * @param string $widget Widget name.
	 */
	public function find( string $widget ): ?callable {
		$converter = $this->converters[ $widget ] ?? null;
		if ( null === $converter ) {
			return null;
		}
		if ( is_string( $converter ) && is_subclass_of( $converter, Converter::class ) ) {
			$converter                   = new $converter();
			$this->converters[ $widget ] = $converter;
		}
		return $converter instanceof Converter ? array( $converter, 'convert' ) : $converter;
	}

	/**
	 * Names of all widgets that can be converted.
	 *
	 * @return string[]
	 */
	public function names(): array {
		$names = array_keys( $this->converters );
		sort( $names );
		return $names;
	}
}
