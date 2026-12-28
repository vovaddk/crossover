<?php
/**
 * Everything a converter may need while a page is converted.
 *
 * @package Crossover
 */

namespace Crossover\Convert;

use Crossover\Block\Appearance;
use Crossover\Block\Block;
use Crossover\Block\Features;
use Crossover\Elementor\Kit;
use Crossover\Elementor\Node;
use Crossover\Elementor\Settings;
use Crossover\Report\Reasons;
use Crossover\Report\Report;
use Crossover\Style\Style;
use Crossover\Style\Tokens;

defined( 'ABSPATH' ) || exit;

/**
 * One object per page and pass.
 */
final class Context {

	/**
	 * Site design of Elementor.
	 *
	 * @var Kit
	 */
	public $kit;

	/**
	 * What this WordPress can do.
	 *
	 * @var Features
	 */
	public $features;

	/**
	 * Page that is converted.
	 *
	 * @var int
	 */
	public $post_id;

	/**
	 * Saved templates that became patterns: template id => pattern id, or 0 while it is only planned.
	 *
	 * @var array<int, int>
	 */
	public $patterns = array();

	/**
	 * Converters.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Puts looks on blocks.
	 *
	 * @var Appearance
	 */
	private $appearance;

	/**
	 * Report.
	 *
	 * @var Report
	 */
	private $report;

	/**
	 * Block factory.
	 *
	 * @var Factory
	 */
	private $factory;

	/**
	 * Container converter.
	 *
	 * @var Containers
	 */
	private $containers;

	/**
	 * Entries of the elements that are being converted, the innermost last.
	 *
	 * @var int[]
	 */
	private $entries = array();

	/**
	 * Builds the context.
	 *
	 * @param Kit      $kit      Site design.
	 * @param Features $features What this WordPress can do.
	 * @param Tokens   $tokens   Presets.
	 * @param Registry $registry Converters.
	 * @param Report   $report   Report.
	 * @param int      $post_id  Page.
	 */
	public function __construct( Kit $kit, Features $features, Tokens $tokens, Registry $registry, Report $report, int $post_id ) {
		$this->kit        = $kit;
		$this->features   = $features;
		$this->registry   = $registry;
		$this->report     = $report;
		$this->post_id    = $post_id;
		$this->appearance = new Appearance( $features, $tokens );
		$this->factory    = new Factory( $this );
		$this->containers = new Containers( $this );
	}

	/**
	 * Makes blocks.
	 */
	public function blocks(): Factory {
		return $this->factory;
	}

	/**
	 * Presets.
	 */
	public function tokens(): Tokens {
		return $this->appearance->tokens();
	}

	/**
	 * Says that something is not the same as before.
	 *
	 * @param string $code   Reason, see Reasons.
	 * @param string $detail Names, values.
	 */
	public function note( string $code, string $detail = '' ): void {
		if ( $this->entries ) {
			$this->report->note( end( $this->entries ), $code, $detail );
		} else {
			$this->report->page( $code, $detail );
		}
	}

	/**
	 * Puts a look on a block and reports what did not fit.
	 *
	 * @param Block $block Block.
	 * @param Style $style Look.
	 */
	public function style( Block $block, Style $style ): Block {
		foreach ( $this->appearance->apply( $block, $style ) as $missed ) {
			list( $name, $scope ) = array_pad( explode( '@', $missed, 2 ), 2, '' );
			if ( 'hover' === $scope ) {
				$this->note( 'hover', $name );
			} elseif ( '' !== $scope ) {
				$this->note( 'responsive', $name );
			} else {
				$this->note( 'design', $name );
			}
		}
		return $block;
	}

	/**
	 * Plain CSS value without references.
	 *
	 * @param string $value Value.
	 */
	public function css( string $value ): string {
		return $this->appearance->css( $value );
	}

	/**
	 * Spacing value for a block attribute, as a preset when there is one.
	 *
	 * @param string $value CSS length.
	 */
	public function spacing( string $value ): string {
		return $this->appearance->spacing( $value );
	}

	/**
	 * Blocks for HTML written by the author.
	 *
	 * @param string     $html HTML.
	 * @param Style|null $text Look of the text.
	 * @return Block[]
	 */
	public function html( string $html, ?Style $text = null ): array {
		return ( new HtmlToBlocks( $this, $text ?? new Style() ) )->convert( $html );
	}

	/**
	 * Blocks for the top level of a page.
	 *
	 * @param Node[] $nodes   Nodes.
	 * @param bool   $is_wide Whether the page template leaves the full width to the content.
	 * @return Block[]
	 */
	public function page( array $nodes, bool $is_wide ): array {
		return $this->containers->page( $nodes, $is_wide );
	}

	/**
	 * Blocks for elements inside a widget, stacked one below the other.
	 *
	 * @param Node[]     $nodes Nodes.
	 * @param Style|null $gap   Look with `row-gap`; the site gap without it.
	 * @return Block[]
	 */
	public function stack( array $nodes, ?Style $gap = null ): array {
		$gap = $gap ?? Style::of( array( 'row-gap' => $this->kit->gap()[0] ) );
		return $this->containers->stack( $this->convert( $nodes ), $gap );
	}

	/**
	 * Blocks for each node. Every inner list belongs to one node.
	 *
	 * @param Node[] $nodes Nodes.
	 * @return array<int, Block[]>
	 */
	public function convert( array $nodes ): array {
		return array_map( array( $this, 'node' ), $nodes );
	}

	/**
	 * Blocks for one node, framed and with everything about it reported.
	 *
	 * @param Node $node Node.
	 * @return Block[]
	 */
	public function node( Node $node ): array {
		$this->open( $node );
		if ( Node::CONTAINER === $node->kind ) {
			$blocks = $this->containers->convert( $node );
		} else {
			$blocks = $this->containers->frame( $this->widget( $node ), $node );
		}
		$this->close( $node );
		return $blocks;
	}

	/**
	 * Starts the report of a node.
	 *
	 * @param Node $node Node.
	 */
	public function open( Node $node ): void {
		$this->entries[] = $this->report->open( $node );
		foreach ( $node->lost as $note ) {
			$this->note( $note[0], $note[1] );
		}
		$this->resolve_dynamic( $node->settings );
	}

	/**
	 * Ends the report of a node with everything nobody has asked for.
	 *
	 * @param Node $node Node.
	 */
	public function close( Node $node ): void {
		$this->leftovers( $node->settings );
		array_pop( $this->entries );
	}

	/**
	 * Reports settings that nobody has asked for.
	 *
	 * @param Settings $settings Settings of a node, or of one row of a repeater.
	 */
	public function leftovers( Settings $settings ): void {
		foreach ( $settings->unread() as $setting ) {
			$this->note( Reasons::of_setting( $setting ), $setting );
		}
	}

	/**
	 * Marks the current element as not converted.
	 */
	public function fail(): void {
		if ( $this->entries ) {
			$this->report->fail( end( $this->entries ) );
		}
	}

	/**
	 * Rows of a repeater.
	 *
	 * @param Settings $settings Settings.
	 * @param string   $key      Name of the repeater.
	 * @return Settings[]
	 */
	public function rows( Settings $settings, string $key ): array {
		$rows = array_map( static fn( $row ) => new Settings( $row ), array_values( array_filter( $settings->items( $key ), 'is_array' ) ) );
		foreach ( $rows as $row ) {
			$this->resolve_dynamic( $row );
		}
		return $rows;
	}

	/**
	 * Blocks of a widget.
	 *
	 * @param Node $node Node.
	 * @return Block[]
	 */
	private function widget( Node $node ): array {
		$convert = $this->registry->find( $node->type );
		if ( $convert ) {
			try {
				$blocks = $convert( $node, $this );
				if ( is_array( $blocks ) ) {
					return array_values( array_filter( $blocks, static fn( $block ) => $block instanceof Block ) );
				}
				$problem = 'no list of blocks';
			} catch ( \Throwable $error ) {
				$problem = $error->getMessage();
			}
			$this->note( 'failed', $problem );
		}
		$this->fail();
		return ( new Fallback() )->convert( $node, $this );
	}

	/**
	 * Copies the current value of settings that Elementor fills from another place.
	 *
	 * @param Settings $settings Settings of a node, or of one row of a repeater.
	 */
	private function resolve_dynamic( Settings $settings ): void {
		foreach ( $settings->site_values() as $key => $link ) {
			list( $group, $id ) = explode( '/', $link, 2 );
			if ( ! ( 'colors' === $group ? $this->kit->color( '@colors/' . $id ) : $this->kit->font( $id ) ) ) {
				$this->note( 'empty', $key . ' (' . $id . ')' );
			}
		}
		$raw = $settings->items( '__dynamic__' );
		foreach ( $settings->dynamic() as $key => $tag ) {
			$value = $this->current_value(
				static function ( $tags ) use ( $raw, $key ) {
					$read = static fn( $id, $name, $options ) => $tags->get_tag_data_content( $id, $name, $options );
					return $tags->parse_tags_text( $raw[ $key ], array(), $read );
				},
				$key . ' (' . $tag . ')'
			);
			if ( null !== $value ) {
				$settings->set( $key, $value );
			}
		}
		$settings->fill(
			fn( string $tag, array $options, string $key ) => $this->current_value(
				static fn( $tags ) => $tags->get_tag_data_content( null, $tag, $options ),
				$key . ' (' . $tag . ')'
			)
		);
	}

	/**
	 * Asks Elementor for a value and reports where it came from.
	 *
	 * @param callable $read Receives the manager of dynamic tags.
	 * @param string   $name What to call it in the report.
	 * @return mixed Null when there is none.
	 */
	private function current_value( callable $read, string $name ) {
		$value = null;
		if ( did_action( 'elementor/init' ) && isset( \Elementor\Plugin::$instance->dynamic_tags ) ) {
			try {
				$value = Fallback::as_visitor( static fn() => $read( \Elementor\Plugin::$instance->dynamic_tags ) );
			} catch ( \Throwable $error ) {
				$value = null;
			}
		}
		if ( Settings::is_blank( $value ) ) {
			$this->note( 'empty', $name );
			return null;
		}
		$this->note( 'dynamic', $name );
		return $value;
	}
}
