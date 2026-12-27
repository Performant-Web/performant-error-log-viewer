<?php
/**
 * Group\Filter tests (SPEC §8 F5).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Group\Filter;
use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers sanitising, filtering, searching and paging.
 */
class FilterTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function filter(): Filter {
		return new Filter( new Grouper( new Normaliser( '/var/www/html/' ), new SourceResolver( array( 'plugin' => '/p' ) ) ) );
	}

	private function group( int $i, string $severity, string $slug = 'a', string $message = 'msg', array $trace = array() ): array {
		return array(
			'key'          => "k$i",
			'message'      => $message . $i,
			'severity'     => $severity,
			'source'       => array(
				'type' => 'plugin',
				'slug' => $slug,
				'key'  => 'plugin:' . $slug,
			),
			'count'        => 1,
			'first_seen'   => '',
			'last_seen'    => '',
			'newest_index' => $i,
			'trace'        => $trace,
			'trace_cut'    => 0,
		);
	}

	private function args( array $over = array() ): array {
		return array_merge(
			array(
				'severity' => '',
				'source'   => '',
				's'        => '',
				'view'     => 'groups',
				'paged'    => 1,
			),
			$over
		);
	}

	private function mixed(): array {
		return array(
			$this->group( 0, 'fatal' ),
			$this->group( 1, 'parse', 'b' ),
			$this->group( 2, 'warning' ),
			$this->group( 3, 'notice', 'b' ),
			$this->group( 4, 'deprecated' ),
			$this->group( 5, 'database' ),
			$this->group( 6, 'other' ),
		);
	}

	public function test_severity_choices() {
		$f = $this->filter();
		$this->assertSame( array( 0, 1 ), array_column( $f->apply( $this->mixed(), $this->args( array( 'severity' => 'fatal' ) ) )['rows'], 'newest_index' ) );
		foreach ( array(
			'warning'    => 2,
			'notice'     => 3,
			'deprecated' => 4,
			'database'   => 5,
			'other'      => 6,
		) as $sev => $idx ) {
			$this->assertSame( array( $idx ), array_column( $f->apply( $this->mixed(), $this->args( array( 'severity' => $sev ) ) )['rows'], 'newest_index' ) );
		}
	}

	public function test_source() {
		$r = $this->filter()->apply( $this->mixed(), $this->args( array( 'source' => 'plugin:b' ) ) );
		$this->assertSame( array( 1, 3 ), array_column( $r['rows'], 'newest_index' ) );
		$s = $this->filter()->sanitize( array( 'source' => 'plugin:zzz' ), $this->mixed() );
		$this->assertSame( '', $s['source'] );
		$s = $this->filter()->sanitize( array( 'source' => 'plugin:b' ), $this->mixed() );
		$this->assertSame( 'plugin:b', $s['source'] );
	}

	public function test_search() {
		$groups = array(
			$this->group( 0, 'warning', 'a', 'Undefined variable $x' ),
			$this->group( 1, 'warning', 'a', 'other', array( '#0 deep_function()' ) ),
		);
		$f      = $this->filter();
		$this->assertSame( 1, $f->apply( $groups, $this->args( array( 's' => 'UNDEFINED' ) ) )['total'] );
		$this->assertSame( 0, $f->apply( $groups, $this->args( array( 's' => '.*' ) ) )['total'] );
		$this->assertSame( 1, $f->apply( $groups, $this->args( array( 's' => 'DEEP_function' ) ) )['total'] );
		$none = $f->apply( $groups, $this->args( array( 's' => 'nomatch' ) ) );
		$this->assertSame( 0, $none['total'] );
		$this->assertTrue( $none['filtered'] );
		$this->assertFalse( $f->apply( $groups, $this->args() )['filtered'] );
		$this->assertSame( 1, $f->apply( array( $this->group( 0, 'notice', 'a', 'Literal .* here' ) ), $this->args( array( 's' => '.*' ) ) )['total'] );
	}

	public function test_paging() {
		$groups = array();
		for ( $i = 0; $i < 120; $i++ ) {
			$groups[] = $this->group( $i, 0 === $i % 2 ? 'warning' : 'notice' );
		}
		$f  = $this->filter();
		$p1 = $f->apply( $groups, $this->args() );
		$this->assertCount( 50, $p1['rows'] );
		$this->assertSame( 0, $p1['rows'][0]['newest_index'] );
		$this->assertSame( 3, $p1['pages'] );
		$this->assertCount( 20, $f->apply( $groups, $this->args( array( 'paged' => 3 ) ) )['rows'] );
		$p9 = $f->apply( $groups, $this->args( array( 'paged' => 9 ) ) );
		$this->assertSame( 3, $p9['paged'] );
		$wargs = $this->args(
			array(
				'severity' => 'warning',
				'paged'    => 9,
			)
		);
		$w     = $f->apply( $groups, $wargs );
		$this->assertSame( 60, $w['total'] );
		$this->assertSame( 2, $w['pages'] );
		$this->assertCount( 10, $w['rows'] );
		$this->assertSame( 1, $f->apply( array(), $this->args() )['pages'] );
	}

	public function test_via_core_source_keeps_the_callers_core_fatals() {
		$grouper = new Grouper(
			new Normaliser( '/var/www/html/' ),
			new SourceResolver(
				array(
					'plugin' => '/srv/plugins',
					'theme'  => '/var/www/html/wp-content/themes',
					'core'   => '/var/www/html/',
				)
			)
		);
		$entries = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( 'trace-core-fatal.log' ) ) )['entries']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		$groups  = $grouper->group( $entries );
		$filter  = new Filter( $grouper );

		$via = $filter->apply( $groups, $this->args( array( 'source' => 'via-core:plugin:acme-seo' ) ) )['rows'];
		$this->assertNotEmpty( $via );
		foreach ( $via as $group ) {
			$this->assertSame( 'found', $group['caller']['state'] );
			$this->assertSame( 'plugin:acme-seo', $group['caller']['source']['key'] );
		}

		foreach ( $filter->apply( $groups, $this->args( array( 'source' => 'core' ) ) )['rows'] as $group ) {
			$this->assertNotSame( 'found', $group['caller']['state'] );
		}
		$plugin = $filter->apply( $groups, $this->args( array( 'source' => 'plugin:acme-seo' ) ) )['rows'];
		foreach ( $plugin as $group ) {
			$this->assertSame( 'plugin:acme-seo', $group['source']['key'] );
		}

		$s = $filter->sanitize( array( 'source' => 'via-core:plugin:acme-seo' ), $groups );
		$this->assertSame( 'via-core:plugin:acme-seo', $s['source'] );
		$s = $filter->sanitize( array( 'source' => 'via-core:plugin:nope' ), $groups );
		$this->assertSame( '', $s['source'] );
		$this->assertSame( 'sources', $filter->sanitize( array( 'view' => 'sources' ), $groups )['view'] );
		$sources = $filter->apply(
			$groups,
			$this->args(
				array(
					'source' => 'via-core:plugin:acme-seo',
					'view'   => 'sources',
				)
			)
		);
		$this->assertSame( 1, $sources['total'] );
	}

	public function test_sanitize() {
		$s = $this->filter()->sanitize(
			array(
				'severity' => '<script>',
				'paged'    => '-4',
				's'        => str_repeat( 'a', 500 ),
			),
			$this->mixed()
		);
		$this->assertSame( '', $s['severity'] );
		$this->assertSame( 1, $s['paged'] );
		$this->assertSame( 200, strlen( $s['s'] ) );
		$s = $this->filter()->sanitize(
			array(
				's'    => 'it\\\'s',
				'view' => 'sources',
			),
			array()
		);
		$this->assertSame( "it's", $s['s'] );
		$this->assertSame( 'sources', $s['view'] );
	}

	public function test_sources_view() {
		$sargs = $this->args(
			array(
				'view'     => 'sources',
				'severity' => 'fatal',
			)
		);
		$r     = $this->filter()->apply( $this->mixed(), $sargs );
		$this->assertSame( 2, $r['total'] );
		$this->assertArrayHasKey( 'groups', $r['rows'][0] );
		$this->assertSame( 1, $r['rows'][0]['count'] );
	}
}
