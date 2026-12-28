<?php
/**
 * What happened to every element of a page.
 *
 * @package Crossover
 */

namespace Crossover\Report;

use Crossover\Elementor\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Plain data: it is stored with the draft and shown in the admin, in WP-CLI and in the REST API.
 */
final class Report {

	const EXACT       = 'exact';
	const APPROXIMATE = 'approximate';
	const NONE        = 'none';

	/**
	 * Elements by id.
	 *
	 * @var array<int, array{id: string, kind: string, type: string, title: string, status: string, notes: array<int, array{0: string, 1: string}>}>
	 */
	private $elements = array();

	/**
	 * Notes about the page as a whole.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private $page = array();

	/**
	 * Starts an entry.
	 *
	 * @param Node $node Node.
	 * @return int Entry number.
	 */
	public function open( Node $node ): int {
		$this->elements[] = array(
			'id'     => $node->id,
			'kind'   => $node->kind,
			'type'   => $node->type,
			'title'  => $node->title(),
			'status' => self::EXACT,
			'notes'  => array(),
		);
		return count( $this->elements ) - 1;
	}

	/**
	 * Adds a note to an entry.
	 *
	 * @param int    $entry  Entry number.
	 * @param string $code   Reason, see Reasons.
	 * @param string $detail Names, values.
	 */
	public function note( int $entry, string $code, string $detail = '' ): void {
		foreach ( $this->elements[ $entry ]['notes'] as $index => $note ) {
			if ( $note[0] === $code ) {
				$known = '' === $note[1] ? array() : explode( ', ', $note[1] );
				if ( '' !== $detail && ! in_array( $detail, $known, true ) ) {
					$known[] = $detail;
				}
				$this->elements[ $entry ]['notes'][ $index ][1] = implode( ', ', array_unique( $known ) );
				return;
			}
		}
		$this->elements[ $entry ]['notes'][] = array( $code, $detail );
		if ( self::EXACT === $this->elements[ $entry ]['status'] && ! in_array( $code, Reasons::INFORMATION, true ) ) {
			$this->elements[ $entry ]['status'] = self::APPROXIMATE;
		}
	}

	/**
	 * Marks an element as not converted.
	 *
	 * @param int $entry Entry number.
	 */
	public function fail( int $entry ): void {
		$this->elements[ $entry ]['status'] = self::NONE;
	}

	/**
	 * Adds a note about the page.
	 *
	 * @param string $code   Reason.
	 * @param string $detail Names, values.
	 */
	public function page( string $code, string $detail = '' ): void {
		$this->page[] = array( $code, $detail );
	}

	/**
	 * Report as data.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		return array(
			'elements' => $this->elements,
			'page'     => $this->page,
			'totals'   => self::totals( $this->elements ),
		);
	}

	/**
	 * Counts elements by result, containers apart from widgets.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 * @return array<string, array<string, int>>
	 */
	public static function totals( array $elements ): array {
		$empty  = array(
			self::EXACT       => 0,
			self::APPROXIMATE => 0,
			self::NONE        => 0,
		);
		$totals = array(
			Node::WIDGET    => $empty,
			Node::CONTAINER => $empty,
		);
		foreach ( $elements as $element ) {
			++$totals[ $element['kind'] ][ $element['status'] ];
		}
		return $totals;
	}
}
