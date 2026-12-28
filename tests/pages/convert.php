<?php
/**
 * Converts the test pages and prints how much was carried over.
 *
 * Usage: node tools/site.mjs wp <site> eval-file tests/pages/convert.php --user=admin [details]
 *
 * @package Crossover
 */

use Crossover\Plugin;
use Crossover\Report\Reasons;
use Crossover\Run\Migrator;
use function Crossover\Tests\Pages\names;

require_once __DIR__ . '/helpers.php';

$crossover_details = in_array( 'details', $args ?? array(), true );
$crossover_sums    = array();
foreach ( names() as $crossover_name ) {
	$crossover_page = get_page_by_path( $crossover_name, OBJECT, 'page' );
	if ( ! $crossover_page ) {
		WP_CLI::error( "The test page $crossover_name is missing. Run tests/pages/build.php first." );
	}
	$crossover_draft = Plugin::migrator()->draft( $crossover_page->ID, true );
	if ( is_wp_error( $crossover_draft ) ) {
		WP_CLI::error( $crossover_name . ': ' . $crossover_draft->get_error_message() );
	}
	$crossover_report  = Migrator::report( $crossover_page->ID );
	$crossover_content = $crossover_report['content'];
	$crossover_row     = array( 'page' => $crossover_name );
	foreach ( $crossover_report['totals'] as $crossover_kind => $crossover_counts ) {
		foreach ( $crossover_counts as $crossover_status => $crossover_count ) {
			$crossover_row[ $crossover_kind . ' ' . $crossover_status ] = $crossover_count;
		}
	}
	$crossover_row['words']      = $crossover_content ? $crossover_content['words'][0] : 0;
	$crossover_row['words kept'] = $crossover_content ? $crossover_content['words'][1] : 0;
	$crossover_sums[]            = $crossover_row;
	if ( ! $crossover_details ) {
		continue;
	}
	WP_CLI::line( "== $crossover_name" );
	foreach ( $crossover_report['elements'] as $crossover_element ) {
		if ( 'exact' !== $crossover_element['status'] ) {
			WP_CLI::line( "  {$crossover_element['status']} {$crossover_element['type']}: " . implode( ' ', array_map( static fn( $note ) => Reasons::text( $note[0], $note[1] ), $crossover_element['notes'] ) ) );
		}
	}
	foreach ( $crossover_content ? array_filter( $crossover_content['missing'] ) : array() as $crossover_kind => $crossover_items ) {
		WP_CLI::line( "  missing $crossover_kind: " . implode( ' | ', $crossover_items ) );
	}
}
if ( ! $crossover_sums ) {
	WP_CLI::error( 'There are no test pages. Run tests/pages/build.php first.' );
}
$crossover_total = array( 'page' => 'all' );
foreach ( array_slice( array_keys( $crossover_sums[0] ), 1 ) as $crossover_key ) {
	$crossover_total[ $crossover_key ] = array_sum( array_column( $crossover_sums, $crossover_key ) );
}
$crossover_sums[] = $crossover_total;
WP_CLI\Utils\format_items( 'table', $crossover_sums, array_keys( $crossover_total ) );

// `rough` has broken data that Elementor itself cannot show, so there is nothing to compare it with.
$crossover_lost = array_filter( $crossover_sums, static fn( $row ) => $row['words kept'] < $row['words'] || ( 0 === $row['words'] && 'rough' !== $row['page'] ) );
if ( $crossover_lost ) {
	WP_CLI::error( 'Words got lost: ' . implode( ', ', array_column( $crossover_lost, 'page' ) ) );
}
