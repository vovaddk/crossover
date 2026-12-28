<?php
/**
 * Prints the addresses of the test pages and their drafts for tools/check.mjs.
 *
 * @package Crossover
 */

use Crossover\Run\Migrator;
use function Crossover\Tests\Pages\names;

require_once __DIR__ . '/helpers.php';

// The comparison is about what visitors see, and they have no toolbar.
update_user_meta( get_current_user_id(), 'show_admin_bar_front', 'false' );

$crossover_list = array();
foreach ( names() as $crossover_name ) {
	$crossover_page = get_page_by_path( $crossover_name, OBJECT, 'page' );
	$crossover_id   = $crossover_page ? Migrator::draft_of( $crossover_page->ID ) : 0;
	if ( ! $crossover_id ) {
		WP_CLI::error( "The test page $crossover_name has no draft. Run tests/pages/build.php and tests/pages/convert.php first." );
	}
	$crossover_list[ $crossover_name ] = array(
		'before' => add_query_arg( 'crossover_view', 1, get_permalink( $crossover_page ) ),
		// The plain address of a draft is enough for its signed-in author.
		'after'  => add_query_arg( 'crossover_view', 1, add_query_arg( 'preview', 'true', get_permalink( $crossover_id ) ) ),
		'draft'  => $crossover_id,
	);
}
echo wp_json_encode( $crossover_list, JSON_UNESCAPED_SLASHES ), "\n";
