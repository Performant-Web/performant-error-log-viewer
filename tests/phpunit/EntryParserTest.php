<?php
/**
 * Parse\EntryParser tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the entry parser.
 */
class EntryParserTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function parse_fixture( string $name ): array {
		return EntryParser::parse( (string) file_get_contents( LogFixtures::copy( $name ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
	}

	public function test_small_log_newest_first_with_times_as_written() {
		$r = $this->parse_fixture( 'small.log' );
		$this->assertTrue( $r['format_recognised'] );
		$this->assertCount( 5, $r['entries'] );
		$this->assertSame( 0, $r['entries'][0]['index'] );
		$this->assertSame( '01-Jan-2026 10:04:00 UTC', $r['entries'][0]['time'] );
		$this->assertSame( '01-Jan-2026 10:00:00 UTC', $r['entries'][4]['time'] );
		$this->assertStringStartsWith( 'PHP Warning:', $r['entries'][0]['message'] );
	}

	public function test_traces_stay_with_their_error() {
		$r = $this->parse_fixture( 'trace-throwable.log' );
		$this->assertCount( 2, $r['entries'] );
		$trace = $r['entries'][1]['trace'];
		$this->assertSame( 'Stack trace:', $trace[0] );
		$this->assertStringStartsWith( '#2 {main}', $trace[3] );
		$this->assertStringContainsString( 'thrown in', end( $trace ) );

		$x = $this->parse_fixture( 'trace-xdebug.log' );
		$this->assertCount( 2, $x['entries'] );
		$this->assertCount( 3, $x['entries'][1]['trace'] );
		$this->assertCount( 2, $x['entries'][0]['trace'] );
	}

	public function test_no_timestamp_iso_and_crlf() {
		$n = $this->parse_fixture( 'no-timestamp.log' );
		$this->assertCount( 4, $n['entries'] );
		$this->assertSame( '', $n['entries'][0]['time'] );

		$i = $this->parse_fixture( 'iso-time.log' );
		$this->assertCount( 3, $i['entries'] );
		$this->assertSame( '2026-01-01T10:02:00Z', $i['entries'][0]['time'] );

		$c = $this->parse_fixture( 'crlf.log' );
		$this->assertNotEmpty( $c['entries'] );
		foreach ( $c['entries'] as $e ) {
			$this->assertStringNotContainsString( "\r", $e['message'] );
			foreach ( $e['trace'] as $line ) {
				$this->assertStringNotContainsString( "\r", $line );
			}
		}
	}

	public function test_unknown_format_gives_raw_lines() {
		$r = $this->parse_fixture( 'unknown-format.log' );
		$this->assertFalse( $r['format_recognised'] );
		$this->assertSame( array(), $r['entries'] );
		$this->assertSame( array( 'this is not a php log', 'random words here', 'another line without a header' ), $r['raw'] );
		$many = EntryParser::parse( implode( "\n", range( 1, 300 ) ) . "\n" );
		$this->assertCount( 200, $many['raw'] );
		$this->assertSame( '101', $many['raw'][0] );
	}

	public function test_empty_text() {
		$r = EntryParser::parse( '' );
		$this->assertTrue( $r['format_recognised'] );
		$this->assertSame( array(), $r['entries'] );
		$this->assertSame( array(), $r['raw'] );
	}

	public function test_leading_continuation_lines_are_no_entry() {
		$r = EntryParser::parse( "#3 x\n#4 y\n[01-Jan-2026 10:00:00 UTC] PHP Warning:  a\n" );
		$this->assertTrue( $r['leading_partial'] );
		$this->assertCount( 1, $r['entries'] );
		$this->assertSame( array(), $r['entries'][0]['trace'] );
	}

	public function test_trace_cap_keeps_first_200() {
		$text = "[01-Jan-2026 10:00:00 UTC] PHP Fatal error:  x\n";
		for ( $i = 0; $i < 5000; $i++ ) {
			$text .= "#$i frame\n";
		}
		$e = EntryParser::parse( $text )['entries'][0];
		$this->assertCount( 200, $e['trace'] );
		$this->assertSame( '#0 frame', $e['trace'][0] );
		$this->assertSame( '#199 frame', $e['trace'][199] );
		$this->assertSame( 4800, $e['trace_cut'] );
	}

	public function test_entry_cap_keeps_newest() {
		$text = '';
		for ( $i = 0; $i < 2100; $i++ ) {
			$text .= "[01-Jan-2026 10:00:00 UTC] PHP Warning:  n$i\n";
		}
		$r = EntryParser::parse( $text );
		$this->assertCount( 2000, $r['entries'] );
		$this->assertSame( 100, $r['older_dropped'] );
		$this->assertSame( 'PHP Warning:  n2099', $r['entries'][0]['message'] );
		$this->assertSame( 'PHP Warning:  n100', $r['entries'][1999]['message'] );
	}

	public function test_hostile_log_parses_and_passes_bytes_through() {
		$text = (string) file_get_contents( LogFixtures::hostile() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		$r    = EntryParser::parse( $text );
		$this->assertTrue( $r['format_recognised'] );
		$this->assertGreaterThan( 3 * 1024 * 1024, strlen( $r['entries'][0]['message'] ) );
		$this->assertStringContainsString( "\xC3\x28", implode( "\n", array_merge( ...array_map( static fn( $e ) => array( $e['message'], ...$e['trace'] ), $r['entries'] ) ) ) );
	}
}
