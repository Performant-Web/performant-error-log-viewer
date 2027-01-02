<?php
/**
 * SPEC §10 budgets for the whole screen on the 2 GB file, and for the own-log must-use file (F2, F12).
 * Memory is asserted. Time is written to STDERR for the nightly run and never asserted.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Setup\OwnLog;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Measures one administrator render of the screen on the 2 GB sparse file, and the must-use file.
 */
class ScreenBudgetTest extends WP_UnitTestCase {

	private const ONE_MB      = 1048576;
	private const FOUR_MB     = 4194304;
	private const TWO_GB      = 2147483648;
	private const MEMORY_1MB  = 12582912; // 12 MB, SPEC §10.
	private const MEMORY_4MB  = 41943040; // 40 MB, SPEC §10.
	private const INCLUDES    = 1000;
	private const TIMING_RUNS = 5;

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * A 2 GB sparse file whose last 4 MB are real entries: copies of small.log, enough to fill the
	 * 4 MB window past the parser's 2,000-entry cap.
	 */
	private function sparse_file_with_tail(): string {
		$block = (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/logs/small.log' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A fixture.
		$tail  = str_repeat( $block, (int) ceil( self::FOUR_MB / strlen( $block ) ) );
		return LogFixtures::sparse( self::TWO_GB, $tail );
	}

	/**
	 * Locator-shaped array for a path, as LogScreenTest builds it.
	 *
	 * @param string $path Log path.
	 * @return array<string,string>
	 */
	private function location( string $path ): array {
		return array(
			'source' => 'host',
			'path'   => $path,
			'folder' => dirname( $path ),
			'state'  => 'ok',
		);
	}

	/**
	 * One render: the model build and the print, the same path the screen takes.
	 *
	 * @param string $path   Log path.
	 * @param int    $window Read window in bytes.
	 * @return array<string,mixed> The view model.
	 */
	private function render( string $path, int $window ): array {
		$model = LogScreen::build( $this->location( $path ), $window );
		$print = perferrlog_accessible( new \ReflectionMethod( LogScreen::class, 'print_model' ) );
		ob_start();
		$print->invoke( null, $model );
		ob_end_clean();
		return $model;
	}

	/**
	 * Bytes of peak memory that one render adds on top of the peak already reached.
	 *
	 * @param string $path   Log path.
	 * @param int    $window Read window in bytes.
	 */
	private function peak_added( string $path, int $window ): int {
		$this->render( $path, $window ); // Warm-up: autoloading and caches are not the screen's cost.
		memory_reset_peak_usage();
		$before = memory_get_peak_usage();
		$this->render( $path, $window );
		return memory_get_peak_usage() - $before;
	}

	/**
	 * Median wall-clock milliseconds of TIMING_RUNS renders.
	 *
	 * @param string $path   Log path.
	 * @param int    $window Read window in bytes.
	 */
	private function median_ms( string $path, int $window ): float {
		$times = array();
		for ( $i = 0; $i < self::TIMING_RUNS; $i++ ) {
			$t = hrtime( true );
			$this->render( $path, $window );
			$times[] = ( hrtime( true ) - $t ) / 1e6;
		}
		sort( $times );
		return $times[ intdiv( self::TIMING_RUNS, 2 ) ];
	}

	public function test_tail_fills_the_parser_cap_in_both_windows() {
		$path = $this->sparse_file_with_tail();
		foreach ( array( self::ONE_MB, self::FOUR_MB ) as $window ) {
			$model = $this->render( $path, $window );
			$this->assertSame( 'ok', $model['state'] );
			$this->assertSame( EntryParser::MAX_ENTRIES, $model['entries'], 'The render must reach the parser cap, or the memory budget proves nothing.' );
		}
	}

	public function test_screen_memory_on_2gb_file_within_budget() {
		if ( ! function_exists( 'memory_reset_peak_usage' ) ) {
			$this->markTestSkipped( 'memory_reset_peak_usage() needs PHP 8.2.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$path = $this->sparse_file_with_tail();

		$added_1mb = $this->peak_added( $path, self::ONE_MB );
		$added_4mb = $this->peak_added( $path, self::FOUR_MB );

		$this->assertLessThanOrEqual( self::MEMORY_1MB, $added_1mb, 'One render at the 1 MB window added more than 12 MB of peak memory.' );
		$this->assertLessThanOrEqual( self::MEMORY_4MB, $added_4mb, 'One render at the 4 MB window added more than 40 MB of peak memory.' );

		// Recorded, not asserted: SPEC §10 judges time nightly.
		$ms_1mb = $this->median_ms( $path, self::ONE_MB );
		$ms_4mb = $this->median_ms( $path, self::FOUR_MB );
		fwrite( STDERR, sprintf( "\nScreenBudget: 2 GB file, 1 MB window %.1f ms, 4 MB window %.1f ms, peak +%d / +%d\n", $ms_1mb, $ms_4mb, $added_1mb, $added_4mb ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.DevelopmentFunctions.error_log_fwrite
	}

	/**
	 * Every registered hook and callback, so an include that adds one shows up as a change.
	 */
	private function hook_total(): int {
		return array_sum(
			array_map(
				static fn( $hook ): int => array_sum( array_map( 'count', $hook->callbacks ) ),
				$GLOBALS['wp_filter']
			)
		);
	}

	/**
	 * Includes the generated must-use file many times. Its ini_set calls change error_log and log_errors,
	 * so both are put back afterwards; a child process would lose the STDERR line the nightly run reads.
	 */
	public function test_own_log_must_use_file_is_silent_and_adds_no_hook() {
		$log = LogFixtures::copy( 'small.log' );
		$mu  = LogFixtures::copy( 'small.log' ); // A temporary file, overwritten with the must-use body.
		file_put_contents( $mu, OwnLog::file_contents( $log, 'token' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.

		$hooks_before = $this->hook_total();

		$saved = array(
			'error_log'  => ini_get( 'error_log' ),
			'log_errors' => ini_get( 'log_errors' ),
		);
		ob_start();
		try {
			$t = hrtime( true );
			for ( $i = 0; $i < self::INCLUDES; $i++ ) {
				include $mu;
			}
			$us = ( hrtime( true ) - $t ) / 1e3;
		} finally {
			$out = (string) ob_get_clean();
			ini_set( 'error_log', (string) $saved['error_log'] ); // phpcs:ignore WordPress.PHP.IniSet -- Restores what the include changed.
			ini_set( 'log_errors', (string) $saved['log_errors'] ); // phpcs:ignore WordPress.PHP.IniSet -- As above.
		}

		$this->assertSame( '', $out, 'The must-use file printed something.' );
		$this->assertSame( $hooks_before, $this->hook_total(), 'The must-use file registered a hook.' );

		// Recorded, not asserted: SPEC §10 judges time nightly.
		fwrite( STDERR, sprintf( "\nScreenBudget: own-log must-use file %.1f µs per request\n", $us / self::INCLUDES ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.DevelopmentFunctions.error_log_fwrite
	}
}
