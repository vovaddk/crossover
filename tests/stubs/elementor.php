<?php
/**
 * The few parts of Elementor that the plugin calls, for the static analysis only.
 *
 * @package Crossover
 */

namespace Elementor;

/**
 * Main class of Elementor.
 */
class Plugin {

	/**
	 * Instance. Null until Elementor has started.
	 *
	 * @var mixed
	 */
	public static $instance;
}
