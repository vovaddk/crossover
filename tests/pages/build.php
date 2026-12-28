<?php
/**
 * Creates the test pages through Elementor itself, so the stored data is what this version of Elementor writes.
 *
 * Usage: node tools/site.mjs wp <site> eval-file tests/pages/build.php --user=admin [names...]
 *
 * All names, texts and pictures are made up for these tests.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

require __DIR__ . '/helpers.php';

$wanted = isset( $args ) ? $args : array();
$built  = array();

kit();
foreach ( names() as $name ) {
	if ( $wanted && ! in_array( $name, $wanted, true ) ) {
		continue;
	}
	$recipe = require __DIR__ . "/page-$name.php";
	foreach ( $recipe['needs'] ?? array() as $feature ) {
		enable( $feature );
	}
	$built[ $name ] = save( $name, $recipe );
}
echo wp_json_encode( $built ), "\n";
