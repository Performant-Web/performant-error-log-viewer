<?php
/**
 * Log\Truncator tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Log\Truncator;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use Performant\ErrorLogViewer\Tests\Support\UnwritableStream;
use WP_UnitTestCase;

/**
 * Covers the truncator.
 */
class TruncatorTest extends WP_UnitTestCase {

	/**
	 * Warnings seen during a test.
	 *
	 * @var string[]
	 */
	private $warnings = array();

	public function set_up(): void {
		parent::set_up();
		$this->warnings = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Turns warnings into failures.
			function ( $no, $str ) {
				$this->warnings[] = $str;
				return true;
			}
		);
	}

	public function tear_down(): void {
		restore_error_handler();
		$this->assertSame( array(), $this->warnings );
		remove_all_filters( 'perferrlog_large_file_bytes' );
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_clears_to_zero_bytes_and_keeps_the_file() {
		$path = LogFixtures::copy( 'small.log' );
		$size = filesize( $path );
		$r    = Truncator::truncate( array( 'path' => $path ) );
		clearstatcache();
		$this->assertSame( 'cleared', $r['state'] );
		$this->assertSame( $size, $r['bytes_removed'] );
		$this->assertFileExists( $path );
		$this->assertSame( 0, filesize( $path ) );
	}

	public function test_only_the_one_file_changes() {
		$a = LogFixtures::copy( 'small.log' );
		$b = LogFixtures::copy( 'small.log' );
		touch( $b, time() - 1000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		clearstatcache();
		$size  = filesize( $b );
		$mtime = filemtime( $b );
		Truncator::truncate( array( 'path' => $a ) );
		clearstatcache();
		$this->assertSame( $size, filesize( $b ) );
		$this->assertSame( $mtime, filemtime( $b ) );
	}

	public function test_empty_path_is_missing() {
		$this->assertSame( 'missing', Truncator::truncate( array( 'path' => '' ) )['state'] );
	}

	public function test_absent_file_is_missing() {
		$this->assertSame( 'missing', Truncator::truncate( array( 'path' => get_temp_dir() . 'perferrlog-nope-' . wp_rand() ) )['state'] );
	}

	public function test_directory_is_not_a_file() {
		$this->assertSame( 'not_a_file', Truncator::truncate( array( 'path' => get_temp_dir() ) )['state'] );
	}

	public function test_read_only_file_is_left_alone() {
		$path = LogFixtures::copy( 'small.log' );
		$size = filesize( $path );
		chmod( $path, 0444 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		clearstatcache();
		if ( is_writable( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			$this->markTestSkipped( 'This user can write a 0444 file (root), so not_writable cannot be produced.' );
		}
		$this->assertSame( 'not_writable', Truncator::truncate( array( 'path' => $path ) )['state'] );
		clearstatcache();
		$this->assertSame( $size, filesize( $path ) );
	}

	public function test_unwritable_file_is_not_writable_even_as_root() {
		$scheme = 'perferrlogunwritable';
		stream_wrapper_register( $scheme, UnwritableStream::class );
		try {
			$path = $scheme . '://log';
				$this->assertFalse( is_writable( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Holds for root too: the root shortcut is for plain files only.
			$this->assertSame( 'not_writable', Truncator::truncate( array( 'path' => $path ) )['state'] );
		} finally {
			stream_wrapper_unregister( $scheme );
		}
	}

	public function test_locked_file_is_busy() {
		$path = LogFixtures::copy( 'small.log' );
		$size = filesize( $path );
		$h    = fopen( $path, 'r+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		flock( $h, LOCK_EX );
		$r = Truncator::truncate( array( 'path' => $path ) );
		flock( $h, LOCK_UN );
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		clearstatcache();
		$this->assertSame( 'busy', $r['state'] );
		$this->assertSame( $size, filesize( $path ) );
	}

	public function test_large_file_threshold() {
		$this->assertSame( 52428800, Truncator::large_file_bytes() );
		add_filter( 'perferrlog_large_file_bytes', fn() => 1024 );
		$this->assertTrue( Truncator::is_large( 1025 ) );
		$this->assertFalse( Truncator::is_large( 1024 ) );
	}

	public function test_bad_filter_value_gives_the_default() {
		add_filter( 'perferrlog_large_file_bytes', fn() => 'abc' );
		$this->assertSame( 52428800, Truncator::large_file_bytes() );
	}
}
