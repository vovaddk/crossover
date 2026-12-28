<?php
/**
 * How one part of an element looks: CSS properties by device and state.
 *
 * @package Crossover
 */

namespace Crossover\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Values are CSS strings. A colour or a font that belongs to the whole site is written as `@name`
 * (see Kit), so that it can become a preset instead of a copied value.
 */
final class Style {

	const DEVICES = array( 'desktop', 'tablet', 'mobile' );
	const SIDES   = array( 'top', 'right', 'bottom', 'left' );
	const CORNERS = array( 'top-left', 'top-right', 'bottom-right', 'bottom-left' );

	/**
	 * Device or `:hover` => property => value.
	 *
	 * @var array<string, array<string, string>>
	 */
	private $rules = array();

	/**
	 * Creates a look from desktop values.
	 *
	 * @param array<string, string|null> $properties CSS properties.
	 */
	public static function of( array $properties ): Style {
		$style = new self();
		foreach ( $properties as $name => $value ) {
			$style->set( $name, $value );
		}
		return $style;
	}

	/**
	 * Sets a value. Empty values are ignored.
	 *
	 * @param string          $name  CSS property.
	 * @param string|null|int $value CSS value.
	 * @param string          $scope Device, or `:hover`.
	 */
	public function set( string $name, $value, string $scope = 'desktop' ): Style {
		if ( null !== $value && '' !== $value ) {
			$this->rules[ $scope ][ $name ] = (string) $value;
		}
		return $this;
	}

	/**
	 * Value written for exactly this device.
	 *
	 * @param string $name  CSS property.
	 * @param string $scope Device, or `:hover`.
	 */
	public function get( string $name, string $scope = 'desktop' ): ?string {
		return $this->rules[ $scope ][ $name ] ?? null;
	}

	/**
	 * Value a device ends up with: a smaller device takes the value of the larger one.
	 *
	 * @param string $name   CSS property.
	 * @param string $device Device.
	 */
	public function effective( string $name, string $device ): ?string {
		$value = null;
		foreach ( self::DEVICES as $step ) {
			$value = $this->rules[ $step ][ $name ] ?? $value;
			if ( $step === $device ) {
				break;
			}
		}
		return $value;
	}

	/**
	 * All values of one device or state.
	 *
	 * @param string $scope Device, or `:hover`.
	 * @return array<string, string>
	 */
	public function all( string $scope = 'desktop' ): array {
		return $this->rules[ $scope ] ?? array();
	}

	/**
	 * Devices and states that have values.
	 *
	 * @return string[]
	 */
	public function scopes(): array {
		return array_keys( array_filter( $this->rules ) );
	}

	/**
	 * Whether there is nothing in it.
	 */
	public function is_empty(): bool {
		return ! $this->scopes();
	}

	/**
	 * Whether any of the properties has a value on any device.
	 *
	 * @param string ...$prefixes Property names or their beginnings.
	 */
	public function has( string ...$prefixes ): bool {
		foreach ( $this->rules as $properties ) {
			foreach ( array_keys( $properties ) as $name ) {
				foreach ( $prefixes as $prefix ) {
					if ( 0 === strpos( $name, $prefix ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Copy with only the properties that start with one of the prefixes.
	 *
	 * @param string ...$prefixes Property names or their beginnings.
	 */
	public function only( string ...$prefixes ): Style {
		return $this->filter(
			static function ( $name ) use ( $prefixes ) {
				foreach ( $prefixes as $prefix ) {
					if ( 0 === strpos( $name, $prefix ) ) {
						return true;
					}
				}
				return false;
			}
		);
	}

	/**
	 * Copy without the properties that start with one of the prefixes.
	 *
	 * @param string ...$prefixes Property names or their beginnings.
	 */
	public function without( string ...$prefixes ): Style {
		return $this->filter(
			static function ( $name ) use ( $prefixes ) {
				foreach ( $prefixes as $prefix ) {
					if ( 0 === strpos( $name, $prefix ) ) {
						return false;
					}
				}
				return true;
			}
		);
	}

	/**
	 * Copy with the values of another look on top.
	 *
	 * @param Style $over Wins where both have a value.
	 */
	public function merge( Style $over ): Style {
		$copy = clone $this;
		foreach ( $over->rules as $scope => $properties ) {
			$copy->rules[ $scope ] = array_merge( $copy->rules[ $scope ] ?? array(), $properties );
		}
		return $copy;
	}

	/**
	 * Copy where missing desktop values are taken from a list of defaults.
	 *
	 * @param array<string, string|null> $defaults CSS properties.
	 */
	public function defaults( array $defaults ): Style {
		return self::of( $defaults )->merge( $this );
	}

	/**
	 * Copy with the properties a test accepts.
	 *
	 * @param callable $keep Receives a property name.
	 */
	private function filter( callable $keep ): Style {
		$copy = new self();
		foreach ( $this->rules as $scope => $properties ) {
			$copy->rules[ $scope ] = array_filter( $properties, $keep, ARRAY_FILTER_USE_KEY );
		}
		$copy->rules = array_filter( $copy->rules );
		return $copy;
	}
}
