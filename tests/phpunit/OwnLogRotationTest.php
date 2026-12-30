<?php
/**
 * Rotation inside the must-use file of the own log (F12, SPEC §6.5).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Setup\OwnLog;
use WP_UnitTestCase;

/**
 * Includes the generated must-use file in a fresh process: its ini_set calls must not reach the test run.
 */
class OwnLogRotationTest extends WP_UnitTestCase {

	const TEN_MB = 10485760;

	/**
	 * Folders this process made, removed after each test.
	 *
	 * @var string[]
	 */
	private $dirs = array();

	public function tear_down(): void {
		foreach ( $this->dirs as $dir ) {
			foreach ( (array) glob( $dir . '/*' ) as $file ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		$this->dirs = array();
		parent::tear_down();
	}

	/**
	 * A new folder for the test, removed in tear_down.
	 */
	private function folder(): string {
		$dir = sys_get_temp_dir() . '/perferrlog-rot-' . strtolower( wp_generate_password( 10, false ) );
		mkdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		$this->dirs[] = $dir;
		return $dir;
	}

	/**
	 * A log file of the given size, made without writing its bytes.
	 *
	 * @param string $path Path.
	 * @param int    $size Bytes.
	 */
	private function sparse_log( string $path, int $size ): void {
		$handle = fopen( $path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		ftruncate( $handle, $size );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		clearstatcache();
	}

	/**
	 * Write the must-use file for $log into $mu_dir and include it; returns what it printed.
	 *
	 * @param string $log    Log path the file points PHP at.
	 * @param string $mu_dir Folder for the must-use file, kept apart from the log folder.
	 */
	private function include_must_use( string $log, string $mu_dir ): string {
		$mu = $mu_dir . '/perferrlog-own-log.php';
		file_put_contents( $mu, OwnLog::file_contents( $log, 'token' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		ob_start();
		include $mu;
		return (string) ob_get_clean();
	}

	/**
	 * Runs the must-use file in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_log_over_10_mb_is_renamed_to_dot_1() {
		$dir = $this->folder();
		$log = $dir . '/perferrlog-aaaaaaaaaaaa.log';
		$this->sparse_log( $log, self::TEN_MB + 1 );

		$this->include_must_use( $log, $this->folder() );

		clearstatcache();
		$this->assertFileDoesNotExist( $log );
		$this->assertSame( self::TEN_MB + 1, filesize( $log . '.1' ) );
	}

	/**
	 * Runs the must-use file in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_log_of_exactly_10_mb_is_kept() {
		$dir = $this->folder();
		$log = $dir . '/perferrlog-aaaaaaaaaaaa.log';
		$this->sparse_log( $log, self::TEN_MB );

		$this->include_must_use( $log, $this->folder() );

		clearstatcache();
		$this->assertFileExists( $log );
		$this->assertFileDoesNotExist( $log . '.1' );
	}

	/**
	 * Runs the must-use file in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_older_dot_1_is_replaced() {
		$dir = $this->folder();
		$log = $dir . '/perferrlog-aaaaaaaaaaaa.log';
		file_put_contents( $log . '.1', 'old' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->sparse_log( $log, self::TEN_MB + 1 );

		$this->include_must_use( $log, $this->folder() );

		clearstatcache();
		$this->assertSame( self::TEN_MB + 1, filesize( $log . '.1' ) );
	}

	/**
	 * Runs the must-use file in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_three_rotations_leave_at_most_two_files() {
		$dir = $this->folder();
		$log = $dir . '/perferrlog-aaaaaaaaaaaa.log';
		$mu  = $this->folder();
		for ( $i = 0; $i < 3; $i++ ) {
			$this->sparse_log( $log, self::TEN_MB + 1 );
			$this->include_must_use( $log, $mu );
		}

		clearstatcache();
		$names = array_map( 'basename', (array) glob( $dir . '/*' ) );
		sort( $names );
		$this->assertSame( array( basename( $log ) . '.1' ), $names );
	}

	/**
	 * Runs the must-use file in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_including_the_file_adds_no_hook_and_prints_nothing() {
		$dir = $this->folder();
		$log = $dir . '/perferrlog-aaaaaaaaaaaa.log';
		$this->sparse_log( $log, self::TEN_MB + 1 );
		$before = count( $GLOBALS['wp_filter'] );

		$out = $this->include_must_use( $log, $this->folder() );

		$this->assertSame( $before, count( $GLOBALS['wp_filter'] ) );
		$this->assertSame( '', $out );
	}
}
