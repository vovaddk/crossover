<?php
/**
 * Plugin Name:       Crossover
 * Description:       Turns Elementor pages into ordinary, editable blocks and reports what did not carry over.
 * Version:           0.1.0
 * Requires at least: 7.2
 * Requires PHP:      7.4
 * Author:            vovaddk
 * Author URI:        https://github.com/vovaddk
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       crossover
 *
 * @package Crossover
 */

defined( 'ABSPATH' ) || exit;

define( 'CROSSOVER_VERSION', '0.1.0' );
define( 'CROSSOVER_FILE', __FILE__ );
define( 'CROSSOVER_DIR', __DIR__ );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Crossover\\' ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, 10 ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

require __DIR__ . '/src/functions.php';

add_action( 'plugins_loaded', array( Crossover\Plugin::class, 'boot' ) );
