<?php
/**
 * Admin screen.
 *
 * @package Crossover
 */

namespace Crossover\Admin;

use Crossover\Rest\Controller;
use Crossover\Style\SiteLook;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → Crossover.
 */
final class Screen {

	/**
	 * Adds the menu item.
	 */
	public static function register(): void {
		$hook = add_management_page( __( 'Crossover', 'crossover' ), __( 'Crossover', 'crossover' ), 'edit_pages', 'crossover', array( self::class, 'show' ) );
		if ( $hook ) {
			add_action( 'admin_print_scripts-' . $hook, array( self::class, 'scripts' ) );
		}
	}

	/**
	 * Loads the script and the style of the screen.
	 */
	public static function scripts(): void {
		wp_enqueue_style( 'crossover', plugins_url( 'assets/admin.css', CROSSOVER_FILE ), array(), CROSSOVER_VERSION );
		wp_enqueue_script( 'crossover', plugins_url( 'assets/admin.js', CROSSOVER_FILE ), array( 'wp-api-fetch', 'wp-i18n', 'wp-a11y', 'wp-dom-ready' ), CROSSOVER_VERSION, true );
		wp_set_script_translations( 'crossover', 'crossover' );
		wp_add_inline_script(
			'crossover',
			'window.crossover = ' . wp_json_encode(
				array(
					'root'    => Controller::SPACE,
					'look'    => current_user_can( 'edit_theme_options' ),
					'adopted' => SiteLook::is_adopted(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * Prints the frame; the script fills it.
	 */
	public static function show(): void {
		?>
		<div class="wrap crossover">
			<h1><?php esc_html_e( 'Crossover', 'crossover' ); ?></h1>
			<p class="crossover-lead"><?php esc_html_e( 'Turns Elementor pages into ordinary blocks. The result is a draft first; the Elementor page stays as it is until you put the blocks live, and you can go back at any time.', 'crossover' ); ?></p>
			<div id="crossover-app"><p><?php esc_html_e( 'Loading…', 'crossover' ); ?></p></div>
			<noscript><p><?php esc_html_e( 'This screen needs JavaScript. The command “wp crossover” does the same.', 'crossover' ); ?></p></noscript>
		</div>
		<?php
	}

	/**
	 * Shows a page in the comparison the way visitors get it: without the admin bar and the scripts of the editor.
	 * It runs after WordPress has checked whether the user may see the draft, and only takes rights away.
	 */
	public static function as_visitor(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Changes nothing on the site.
		if ( isset( $_GET['crossover_view'] ) && is_user_logged_in() ) {
			wp_set_current_user( 0 );
		}
	}
}
