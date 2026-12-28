<?php
/**
 * Loads a real WordPress with a real Elementor: a site made with `node tools/site.mjs create <name>`.
 *
 * @package Crossover
 */

$crossover_site = getenv( 'CROSSOVER_SITE' );
$crossover_load = dirname( __DIR__, 2 ) . '/.sites/' . $crossover_site . '/wp-load.php';
if ( ! $crossover_site || ! is_file( $crossover_load ) ) {
	// A missing site is an error, not a reason to skip: a test that did not run must not look like one that passed.
	fwrite( STDERR, "Set CROSSOVER_SITE to the name of a site from tools/site.mjs.\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']       = '127.0.0.1';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD']  = 'GET';
define( 'WP_USE_THEMES', false );
require $crossover_load;
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/pages/helpers.php';

// Elementor removes all REST hooks when it asks itself something before the server exists. In a real request it exists.
rest_get_server();

if ( ! defined( 'ELEMENTOR_VERSION' ) || ! class_exists( 'Crossover\Plugin' ) ) {
	fwrite( STDERR, "Elementor and Crossover must be active on the site.\n" );
	exit( 1 );
}
printf( "WordPress %s, Elementor %s, PHP %s, %s\n\n", esc_html( get_bloginfo( 'version' ) ), esc_html( ELEMENTOR_VERSION ), PHP_VERSION, defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ? 'SQLite' : 'MySQL' );
