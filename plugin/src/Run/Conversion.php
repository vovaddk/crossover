<?php
/**
 * Converts one page in memory.
 *
 * @package Crossover
 */

namespace Crossover\Run;

use Crossover\Block\Features;
use Crossover\Block\Markup;
use Crossover\Convert\Context;
use Crossover\Convert\Registry;
use Crossover\Elementor\Kit;
use Crossover\Elementor\Page;
use Crossover\Elementor\Parser;
use Crossover\Report\Report;
use Crossover\Style\GlobalStyles;
use Crossover\Style\Tokens;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is written here, so the same code serves the preview and the real run.
 */
final class Conversion {

	const SYSTEM_FONTS = array( 'arial', 'helvetica', 'georgia', 'times', 'times new roman', 'verdana', 'tahoma', 'trebuchet ms', 'courier new', 'system-ui', 'inherit', 'sans-serif', 'serif', 'monospace' );

	/**
	 * Post content with blocks.
	 *
	 * @var string
	 */
	public $content;

	/**
	 * Report data.
	 *
	 * @var array<string, mixed>
	 */
	public $report;

	/**
	 * Presets that have to be added to the site.
	 *
	 * @var array<string, array<string, array{name: string, value: string}>>
	 */
	public $presets;

	/**
	 * Our presets the page refers to.
	 *
	 * @var string[]
	 */
	public $referenced;

	/**
	 * Converts a page.
	 *
	 * @param Page            $page     Page.
	 * @param Registry        $registry Converters.
	 * @param array<int, int> $patterns Templates that already are patterns: template => pattern.
	 */
	public static function of( Page $page, Registry $registry, array $patterns = array() ): self {
		$kit      = Kit::active();
		$features = new Features();
		$may      = current_user_can( 'edit_theme_options' );
		$tokens   = new Tokens( $kit, $may && $features->presets(), GlobalStyles::existing(), $features->fluid_sizes() );

		// The first pass counts values, the second one writes. Both walk the same way through the page.
		self::pass( $page, $registry, $kit, $features, $tokens, new Report(), $patterns );
		$tokens->decide();
		$report = new Report();
		$blocks = self::pass( $page, $registry, $kit, $features, $tokens, $report, $patterns );
		self::about_page( $page, $kit, $features, $tokens, $report, $may );

		$result             = new self();
		$result->content    = ( new Markup( $features ) )->write( $blocks );
		$result->report     = $report->data();
		$result->presets    = $tokens->created();
		$result->referenced = $tokens->referenced();
		return $result;
	}

	/**
	 * One walk through the page.
	 *
	 * @param Page            $page     Page.
	 * @param Registry        $registry Converters.
	 * @param Kit             $kit      Site design.
	 * @param Features        $features What this WordPress can do.
	 * @param Tokens          $tokens   Presets.
	 * @param Report          $report   Report.
	 * @param array<int, int> $patterns Templates that already are patterns.
	 * @return \Crossover\Block\Block[]
	 */
	private static function pass( Page $page, Registry $registry, Kit $kit, Features $features, Tokens $tokens, Report $report, array $patterns ): array {
		$context           = new Context( $kit, $features, $tokens, $registry, $report, $page->post->ID );
		$context->patterns = $patterns;
		return $context->page( ( new Parser( $kit ) )->parse( $page->elements ), $page->is_wide() );
	}

	/**
	 * Notes about the page as a whole.
	 *
	 * @param Page     $page     Page.
	 * @param Kit      $kit      Site design.
	 * @param Features $features What this WordPress can do.
	 * @param Tokens   $tokens   Presets.
	 * @param Report   $report   Report.
	 * @param bool     $may      Whether the user may change the global styles.
	 */
	private static function about_page( Page $page, Kit $kit, Features $features, Tokens $tokens, Report $report, bool $may ): void {
		$report->page( 'theme' );
		if ( Page::CANVAS === $page->template ) {
			$report->page( 'canvas' );
		}
		if ( ! $may && $features->presets() ) {
			$report->page( 'presets' );
		}
		if ( '' !== trim( $page->settings->text( 'custom_css' ) ) ) {
			$report->page( 'page-css' );
		}
		$page->settings->handled( 'template', 'post_status', 'hide_title', 'post_title', 'post_excerpt', 'post_featured_image', 'template_*' );
		$unread = $page->settings->unread();
		if ( $unread ) {
			$report->page( 'page-look', implode( ', ', $unread ) );
		}
		$fonts = array_filter(
			$tokens->fonts(),
			static function ( $font ) {
				return ! in_array( strtolower( trim( explode( ',', $font )[0] ) ), self::SYSTEM_FONTS, true ) && ! self::has_font( $font );
			}
		);
		if ( $fonts ) {
			$report->page( 'fonts', implode( ', ', $fonts ) );
		}
		$old = $kit->breakpoints();
		$new = $features->breakpoints();
		if ( $old !== $new ) {
			$report->page( 'screens', $old['mobile'] . ' / ' . $old['tablet'] . '|' . $new['mobile'] . ' / ' . $new['tablet'] );
		}
	}

	/**
	 * Whether the theme or the font library loads a font.
	 *
	 * @param string $font Font name.
	 */
	private static function has_font( string $font ): bool {
		foreach ( wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $families ) {
			foreach ( is_array( $families ) ? $families : array() as $family ) {
				if ( ! empty( $family['fontFace'] ) && strtolower( trim( explode( ',', $family['fontFamily'] ?? '' )[0], " \"'" ) ) === strtolower( $font ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
