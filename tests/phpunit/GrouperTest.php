<?php
/**
 * Group\Grouper tests (SPEC §8 F1, F4).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers grouping and per-source totals.
 */
class GrouperTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function grouper(): Grouper {
		return new Grouper(
			new Normaliser( '/var/www/html/' ),
			new SourceResolver(
				array(
					'plugin'    => '/var/www/html/wp-content/plugins',
					'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
					'theme'     => '/var/www/html/wp-content/themes',
					'core'      => '/var/www/html/',
				)
			)
		);
	}

	private function entries( string $fixture ): array {
		$r = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( $fixture ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		return $r['entries'];
	}

	public function test_repeat_is_one_group() {
		$groups = $this->grouper()->group( $this->entries( 'repeat.log' ) );
		$this->assertCount( 1, $groups );
		$this->assertSame( 300, $groups[0]['count'] );
		$this->assertSame( '01-Jan-2026 10:00:00 UTC', $groups[0]['first_seen'] );
		$this->assertSame( '01-Jan-2026 14:59:00 UTC', $groups[0]['last_seen'] );
		$this->assertSame( 0, $groups[0]['newest_index'] );
		$this->assertSame( 'warning', $groups[0]['severity'] );
	}

	public function test_memory_errors_form_one_group() {
		$entries = $this->entries( 'memory.log' );
		$groups  = $this->grouper()->group( $entries );
		$this->assertLessThan( count( $entries ), count( $groups ) );
		$this->assertSame( count( $entries ), array_sum( array_column( $groups, 'count' ) ) );
		$this->assertGreaterThan( 1, max( array_column( $groups, 'count' ) ) );
	}

	public function test_paths_groups_and_sources() {
		$grouper = $this->grouper();
		$entries = $this->entries( 'paths.log' );
		$groups  = $grouper->group( $entries );
		$this->assertCount( count( $entries ), $groups );
		$this->assertSame( range( 0, count( $entries ) - 1 ), array_column( $groups, 'newest_index' ) );

		$rows = $grouper->by_source( $groups );
		$this->assertSame( array_sum( array_column( $rows, 'count' ) ), count( $entries ) );
		$labels = array_map( fn( $r ) => SourceResolver::label( $r['source'] ), $rows );
		$this->assertSame( array_unique( $labels ), $labels );
		$this->assertSame( array_column( $rows, 'newest_index' ), array_values( array_unique( array_column( $rows, 'newest_index' ) ) ) );
		$sorted = array_column( $rows, 'newest_index' );
		sort( $sorted );
		$this->assertSame( $sorted, array_column( $rows, 'newest_index' ) );
		foreach ( $rows as $row ) {
			$this->assertSame( $groups[ $row['newest_index'] ]['last_seen'], $row['last_seen'] );
		}
		$core = array_values( array_filter( $rows, fn( $r ) => 'WordPress core' === SourceResolver::label( $r['source'] ) ) );
		$this->assertSame( 2, $core[0]['count'] );
	}

	public function test_small_is_newest_first() {
		$entries = $this->entries( 'small.log' );
		$groups  = $this->grouper()->group( $entries );
		$this->assertCount( 5, $groups );
		$this->assertSame( array( 0, 1, 2, 3, 4 ), array_column( $groups, 'newest_index' ) );
		foreach ( $groups as $g ) {
			$this->assertNotSame( '', $g['severity'] );
			$this->assertNotSame( '', $g['message'] );
			$this->assertNotSame( '', $g['last_seen'] );
		}
	}

	public function test_same_time_keeps_file_order_and_empty_input() {
		$entry  = array(
			'time'      => 'T',
			'trace'     => array(),
			'trace_cut' => 0,
		);
		$groups = $this->grouper()->group(
			array(
				array(
					'index'   => 0,
					'message' => 'PHP Warning:  B',
				) + $entry,
				array(
					'index'   => 1,
					'message' => 'PHP Warning:  A',
				) + $entry,
			)
		);
		$this->assertSame( array( 'PHP Warning:  B', 'PHP Warning:  A' ), array_column( $groups, 'message' ) );
		$this->assertSame( array(), $this->grouper()->group( array() ) );
		$this->assertSame( array(), $this->grouper()->by_source( array() ) );
	}
}
