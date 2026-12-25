<?php
/**
 * Log\TailReader tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Log\TailReader;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use Performant\ErrorLogViewer\Tests\Support\RecordingStream;
use Performant\ErrorLogViewer\Tests\Support\UnreadableStream;
use WP_UnitTestCase;

/**
 * Covers the tail reader.
 */
class TailReaderTest extends WP_UnitTestCase {

	public function tear_down(): void {
		remove_all_filters( 'perferrlog_window_bytes' );
		// A failing test must not leave its wrapper behind for the next one.
		foreach ( array( 'perferrlogtest', 'perferrlogunreadable' ) as $scheme ) {
			if ( in_array( $scheme, stream_get_wrappers(), true ) ) {
				stream_wrapper_unregister( $scheme );
			}
		}
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Runs $fn with a stream wrapper registered; the wrapper is removed even if $fn throws.
	 *
	 * @param string   $scheme        Wrapper name.
	 * @param string   $wrapper_class Wrapper class.
	 * @param callable $body          Test body.
	 */
	private function with_wrapper( string $scheme, string $wrapper_class, callable $body ): void {
		stream_wrapper_register( $scheme, $wrapper_class );
		try {
			$body();
		} finally {
			stream_wrapper_unregister( $scheme );
		}
	}

	private function file( string $content ): string {
		$path = LogFixtures::sparse( 0, '' );
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		return $path;
	}

	public function test_reads_only_the_window_of_a_2_gb_file() {
		$tail = "\n[01-Jan-2026 10:00:00 UTC] PHP Warning:  the end\n";
		$path = LogFixtures::sparse( 2 * 1024 * 1024 * 1024, $tail );
		$r    = TailReader::read( $path, 1048576 );
		$this->assertSame( 'ok', $r['state'] );
		$this->assertSame( 2147483648, $r['file_size'] );
		$this->assertLessThanOrEqual( 1048577, $r['bytes_read'] );
		$this->assertStringEndsWith( substr( $tail, 1 ), $r['text'] );
	}

	public function test_peak_memory_within_budget() {
		if ( ! function_exists( 'memory_reset_peak_usage' ) ) {
			$this->markTestSkipped( 'memory_reset_peak_usage() needs PHP 8.2.' );
		}
		$path = LogFixtures::sparse( 2 * 1024 * 1024 * 1024, "x\n" );
		foreach ( array( array( 1048576, 12 ), array( 4194304, 40 ) ) as list( $window, $mb ) ) {
			memory_reset_peak_usage();
			$before = memory_get_peak_usage();
			$r      = TailReader::read( $path, $window );
			$this->assertLessThanOrEqual( $mb * 1048576, memory_get_peak_usage() - $before );
			unset( $r );
		}
	}

	public function test_no_read_over_64k() {
		// 1 MB, so a read of the whole file is well past the bound below.
		$path = $this->file( str_repeat( "line of text\n", 80000 ) );

		RecordingStream::$reads    = array();
		RecordingStream::$returned = 0;
		$this->with_wrapper(
			'perferrlogtest',
			RecordingStream::class,
			function () use ( $path ) {
				$h = fopen( 'perferrlogtest://' . $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Test stream.
				TailReader::read_handle( $h, (int) filesize( $path ), 200000 );
				fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Test stream.
			}
		);
		$this->assertNotEmpty( RecordingStream::$reads );
		$this->assertLessThanOrEqual( 65536, max( RecordingStream::$reads ) );
		// The window is 200 KB; the stream layer may read ahead by one 8 KB buffer, never the whole 1 MB.
		$this->assertLessThanOrEqual( 200000 + 65536, RecordingStream::$returned );
	}

	public function test_wrapper_removed_even_when_the_body_throws() {
		try {
			$this->with_wrapper(
				'perferrlogtest',
				RecordingStream::class,
				static function () {
					throw new \RuntimeException( 'Thrown inside a registered wrapper.' );
				}
			);
			$this->fail( 'The exception should reach the caller.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Thrown inside a registered wrapper.', $e->getMessage() );
		}
		$this->assertNotContains( 'perferrlogtest', stream_get_wrappers() );
	}

	public function test_unreadable_state_without_chmod() {
		$this->with_wrapper(
			'perferrlogunreadable',
			UnreadableStream::class,
			function () {
				$this->assertFalse( is_readable( 'perferrlogunreadable://log' ) );
				$this->assertSame( 'unreadable', TailReader::read( 'perferrlogunreadable://log', 1024 )['state'] );
			}
		);
	}

	public function test_partial_first_line_dropped() {
		$path = $this->file( "aaaa\nbbbb\ncccc\n" );
		$r    = TailReader::read( $path, 8 ); // Starts inside "bbbb".
		$this->assertSame( "cccc\n", $r['text'] );
		$this->assertTrue( $r['skipped_partial'] );
		$this->assertLessThanOrEqual( 9, $r['bytes_read'] );
	}

	public function test_window_starting_after_newline_keeps_everything() {
		$path = $this->file( "aaaa\nbbbb\ncccc\n" );
		$r    = TailReader::read( $path, 10 );
		$this->assertSame( "bbbb\ncccc\n", $r['text'] );
		$this->assertFalse( $r['skipped_partial'] );
	}

	public function test_small_file_whole() {
		$path = $this->file( "aaaa\nbbbb" );
		$r    = TailReader::read( $path, 1048576 );
		$this->assertSame( "aaaa\nbbbb", $r['text'] );
		$this->assertSame( 0, $r['start'] );
		$this->assertFalse( $r['skipped_partial'] );
	}

	public function test_one_byte_and_empty() {
		$r = TailReader::read( $this->file( 'x' ), 1048576 );
		$this->assertSame( array( 'ok', 'x' ), array( $r['state'], $r['text'] ) );
		$this->assertSame( 'empty', TailReader::read( $this->file( '' ), 1048576 )['state'] );
	}

	public function test_window_bytes() {
		$this->assertSame( 1048576, TailReader::window_bytes( 1048576 ) );
		$this->assertSame( 4194304, TailReader::window_bytes( 4194304 ) );
		foreach ( array( array( 64 * 1048576, 4194304 ), array( 0, 1048576 ), array( -1, 1048576 ) ) as list( $value, $expected ) ) {
			add_filter( 'perferrlog_window_bytes', static fn() => $value );
			$this->assertSame( $expected, TailReader::window_bytes( 1048576 ) );
			remove_all_filters( 'perferrlog_window_bytes' );
		}
		add_filter( 'perferrlog_window_bytes', static fn() => 'abc' );
		$this->assertSame( 1048576, TailReader::window_bytes( 4194304 ) );
	}

	public function test_beyond_seek_limit() {
		$gb = 1073741824;
		$this->assertTrue( TailReader::is_beyond_seek_limit( 4, 3 * $gb ) );
		$this->assertFalse( TailReader::is_beyond_seek_limit( 8, 3 * $gb ) );
		$this->assertFalse( TailReader::is_beyond_seek_limit( 4, 1024 ) );
	}

	public function test_file_shrunk_after_fstat() {
		$path = $this->file( str_repeat( "line\n", 100 ) );
		$a    = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A temporary test file.
		$size = (int) fstat( $a )['size'];
		$b    = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Truncates.
		fwrite( $b, "new\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A temporary test file.
		fclose( $b ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A temporary test file.
		$r = TailReader::read_handle( $a, $size, 100 );
		fclose( $a ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A temporary test file.
		$this->assertSame( 'ok', $r['state'] );
		$this->assertLessThanOrEqual( 4, strlen( $r['text'] ) );
	}

	public function test_missing_directory_unreadable() {
		$this->assertSame( 'missing', TailReader::read( get_temp_dir() . 'perferrlog-nope', 1024 )['state'] );
		$this->assertSame( 'not_a_file', TailReader::read( get_temp_dir(), 1024 )['state'] );
		$path = $this->file( 'secret' );
		chmod( $path, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A temporary test file.
		clearstatcache();
		if ( is_readable( $path ) ) {
			$this->markTestSkipped( 'Running as a user that can read anything.' );
		}
		$this->assertSame( 'unreadable', TailReader::read( $path, 1024 )['state'] );
	}
}
