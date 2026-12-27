<?php
/**
 * The log fixtures and their helper (SPEC §12).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the lab.
 */
class LogFixturesTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_every_fixture_exists() {
		$names = array( 'small', 'trace-xdebug', 'trace-throwable', 'no-timestamp', 'iso-time', 'crlf', 'hostile', 'paths', 'memory', 'repeat', 'unknown-format', 'trace-core-fatal' );
		foreach ( $names as $name ) {
			$this->assertFileExists( dirname( __DIR__ ) . "/fixtures/logs/{$name}.log" );
		}
	}

	public function test_core_fatal_fixture_parses_to_ten_entries_with_the_expected_traces() {
		$text = (string) file_get_contents( LogFixtures::copy( 'trace-core-fatal.log' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		$r    = EntryParser::parse( $text );
		$this->assertCount( 10, $r['entries'] );
		// The parser lists newest first: file entry k (oldest first) is at index 10 - k.
		$this->assertSame( array(), $r['entries'][5]['trace'] ); // File entry 5: core fatal, no trace.
		$this->assertCount( 200, $r['entries'][4]['trace'] ); // File entry 6: 230-frame trace.
		$this->assertGreaterThan( 0, $r['entries'][4]['trace_cut'] );
	}

	public function test_crlf_has_crlf() {
		$this->assertStringContainsString( "\r\n", (string) file_get_contents( LogFixtures::copy( 'crlf.log' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
	}

	public function test_hostile_has_invalid_utf8_and_a_3mb_line() {
		$text = (string) file_get_contents( LogFixtures::hostile() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		$this->assertFalse( mb_check_encoding( $text, 'UTF-8' ) );
		$this->assertStringContainsString( '<script>', $text );
		$this->assertGreaterThan( 3 * 1024 * 1024, strlen( $text ) );
	}

	public function test_repeat_has_300_identical_headers_without_time() {
		$lines   = file( LogFixtures::copy( 'repeat.log' ), FILE_IGNORE_NEW_LINES );
		$headers = array();
		foreach ( $lines as $line ) {
			if ( str_starts_with( $line, '[' ) ) {
				$headers[ preg_replace( '/^\[[^\]]*\]/', '', $line ) ] = true;
			}
		}
		$this->assertCount( 300, array_filter( $lines, static fn( $l ) => str_starts_with( $l, '[' ) ) );
		$this->assertCount( 1, $headers );
	}

	public function test_sparse_file_has_size_and_tail_and_is_cleaned_up() {
		$tail = "known tail\n";
		$path = LogFixtures::sparse( 2 * 1024 ** 3, $tail );
		clearstatcache();
		$this->assertSame( 2 * 1024 ** 3, filesize( $path ) );
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A temporary test file.
		fseek( $handle, -strlen( $tail ), SEEK_END );
		$this->assertSame( $tail, fread( $handle, strlen( $tail ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- A temporary test file.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A temporary test file.
		LogFixtures::cleanup();
		$this->assertFileDoesNotExist( $path );
	}
}
