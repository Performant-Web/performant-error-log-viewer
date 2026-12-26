<?php
/**
 * Setup\ConfigCheck tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Setup\ConfigCheck;
use WP_UnitTestCase;

/**
 * Covers the config check.
 */
class ConfigCheckTest extends WP_UnitTestCase {

	/**
	 * Recommended running values.
	 *
	 * @param array<string,mixed> $override Overrides.
	 * @return array<string,mixed>
	 */
	private function running( array $override = array() ): array {
		return array_merge(
			array(
				'WP_DEBUG'         => true,
				'WP_DEBUG_LOG'     => true,
				'WP_DEBUG_DISPLAY' => false,
				'display_errors'   => '0',
			),
			$override
		);
	}

	/**
	 * Evaluate with a source.
	 *
	 * @param array<string,mixed> $running Running values.
	 * @param string              $source  Locator source.
	 * @return array<string,mixed>
	 */
	private function eval_with( array $running, string $source = 'constant_true' ): array {
		return ConfigCheck::evaluate( $running, array( 'source' => $source ) );
	}

	public function test_lines_byte_for_byte(): void {
		$r = $this->eval_with( $this->running() );
		$this->assertSame(
			array( "define( 'WP_DEBUG', true );", "define( 'WP_DEBUG_LOG', true );", "define( 'WP_DEBUG_DISPLAY', false );", "@ini_set( 'display_errors', 0 );" ),
			$r['lines_on']
		);
		$this->assertSame(
			array( "define( 'WP_DEBUG', false );", "define( 'WP_DEBUG_LOG', false );", "define( 'WP_DEBUG_DISPLAY', false );", "@ini_set( 'display_errors', 0 );" ),
			$r['lines_off']
		);
	}

	public function test_all_recommended_is_active(): void {
		$r = $this->eval_with( $this->running() );
		$this->assertCount( 4, $r['checks'] );
		foreach ( $r['checks'] as $check ) {
			$this->assertTrue( $check['active'] );
			$this->assertSame( '', $check['difference'] );
		}
	}

	public function test_display_on(): void {
		$r = $this->eval_with( $this->running( array( 'WP_DEBUG_DISPLAY' => true ) ) );
		$this->assertFalse( $r['checks'][2]['active'] );
		$this->assertSame( 'WP_DEBUG_DISPLAY is on: errors still show on pages', $r['checks'][2]['difference'] );
	}

	public function test_display_undefined_is_not_active(): void {
		$r = $this->eval_with( $this->running( array( 'WP_DEBUG_DISPLAY' => null ) ) );
		$this->assertFalse( $r['checks'][2]['active'] );
	}

	public function test_debug_off(): void {
		$r = $this->eval_with( $this->running( array( 'WP_DEBUG' => false ) ) );
		$this->assertFalse( $r['checks'][0]['active'] );
		$this->assertSame( 'WP_DEBUG is off: WP_DEBUG_LOG has no effect', $r['checks'][0]['difference'] );
		$this->assertTrue( $r['checks'][1]['active'] );
	}

	public function test_log_off(): void {
		$r = $this->eval_with( $this->running( array( 'WP_DEBUG_LOG' => false ) ) );
		$this->assertSame( 'WP_DEBUG_LOG is off: nothing is written to debug.log', $r['checks'][1]['difference'] );
	}

	public function test_display_errors_values(): void {
		$r = $this->eval_with( $this->running( array( 'display_errors' => '1' ) ) );
		$this->assertSame( 'display_errors is on: errors still show on pages', $r['checks'][3]['difference'] );
		foreach ( array( '', '0', 'Off' ) as $value ) {
			$this->assertTrue( $this->eval_with( $this->running( array( 'display_errors' => $value ) ) )['checks'][3]['active'] );
		}
		$this->assertFalse( $this->eval_with( $this->running( array( 'display_errors' => 'stderr' ) ) )['checks'][3]['active'] );
	}

	public function test_log_path_is_active(): void {
		$r = $this->eval_with( $this->running( array( 'WP_DEBUG_LOG' => '/tmp/x.log' ) ) );
		$this->assertTrue( $r['checks'][1]['active'] );
	}

	public function test_logging_on_by_source(): void {
		foreach ( array( 'constant_true', 'constant_path', 'host' ) as $source ) {
			$this->assertTrue( $this->eval_with( $this->running(), $source )['logging_on'] );
		}
		foreach ( array( 'none', 'syslog' ) as $source ) {
			$this->assertFalse( $this->eval_with( $this->running(), $source )['logging_on'] );
		}
	}

	/**
	 * Reports the running display_errors.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_running_values(): void {
		ini_set( 'display_errors', '1' ); // phpcs:ignore WordPress.PHP.IniSet -- Test.
		$r = ConfigCheck::check();
		$this->assertFalse( $r['checks'][3]['active'] );
		$this->assertSame( 'display_errors is on: errors still show on pages', $r['checks'][3]['difference'] );
	}

	/**
	 * Runs check() in this process with the constant defined as given.
	 *
	 * A constant can be defined once per process, so when the test bootstrap has already defined it,
	 * this evaluates the given value instead (the running value cannot be changed here).
	 *
	 * @param string $name  Constant name.
	 * @param mixed  $value Value to define.
	 * @return array<string,mixed>
	 */
	private function check_defining( string $name, $value ): array {
		if ( ! defined( $name ) ) {
			define( $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- WordPress's own constant, by name.
			return ConfigCheck::check();
		}
		return ConfigCheck::evaluate( $this->running( array( $name => $value ) ), array( 'source' => 'constant_true' ) );
	}

	/**
	 * Reads the constants this process really has and checks check() reports the same state.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_check_reports_the_running_constants(): void {
		$r       = ConfigCheck::check();
		$debug   = defined( 'WP_DEBUG' ) ? WP_DEBUG : null;
		$log     = defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : null;
		$display = defined( 'WP_DEBUG_DISPLAY' ) ? WP_DEBUG_DISPLAY : null;

		$log_active     = true === $log || ( is_string( $log ) && '' !== $log );
		$display_active = null !== $display && false === $display;

		$this->assertSame( true === $debug, $r['checks'][0]['active'] );
		$this->assertSame( true === $debug ? '' : 'WP_DEBUG is off: WP_DEBUG_LOG has no effect', $r['checks'][0]['difference'] );
		$this->assertSame( $log_active, $r['checks'][1]['active'] );
		$this->assertSame( $log_active ? '' : 'WP_DEBUG_LOG is off: nothing is written to debug.log', $r['checks'][1]['difference'] );
		$this->assertSame( $display_active, $r['checks'][2]['active'] );
		$this->assertSame( $display_active ? '' : 'WP_DEBUG_DISPLAY is on: errors still show on pages', $r['checks'][2]['difference'] );
	}

	/**
	 * Checks WP_DEBUG defined in a fresh process, as wp-config.php would define it (SPEC §12 F3).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_debug_true_in_process_is_active(): void {
		$r = $this->check_defining( 'WP_DEBUG', true );
		$this->assertTrue( $r['checks'][0]['active'] );
		$this->assertSame( '', $r['checks'][0]['difference'] );
	}

	/**
	 * Checks WP_DEBUG defined false in a fresh process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_debug_false_in_process_is_reported(): void {
		$r = $this->check_defining( 'WP_DEBUG', false );
		$this->assertFalse( $r['checks'][0]['active'] );
		$this->assertSame( 'WP_DEBUG is off: WP_DEBUG_LOG has no effect', $r['checks'][0]['difference'] );
	}

	/**
	 * Checks WP_DEBUG_LOG defined true in a fresh process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_log_true_in_process_is_active(): void {
		$r = $this->check_defining( 'WP_DEBUG_LOG', true );
		$this->assertTrue( $r['checks'][1]['active'] );
		$this->assertSame( '', $r['checks'][1]['difference'] );
	}

	/**
	 * Checks WP_DEBUG_LOG defined as a path in a fresh process; a non-empty string is active.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_log_path_in_process_is_active(): void {
		$r = $this->check_defining( 'WP_DEBUG_LOG', sys_get_temp_dir() . '/perferrlog-config-check.log' );
		$this->assertTrue( $r['checks'][1]['active'] );
		$this->assertSame( '', $r['checks'][1]['difference'] );
	}

	/**
	 * Checks WP_DEBUG_LOG defined false in a fresh process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_log_false_in_process_is_reported(): void {
		$r = $this->check_defining( 'WP_DEBUG_LOG', false );
		$this->assertFalse( $r['checks'][1]['active'] );
		$this->assertSame( 'WP_DEBUG_LOG is off: nothing is written to debug.log', $r['checks'][1]['difference'] );
	}

	/**
	 * Checks WP_DEBUG_DISPLAY defined true in a fresh process: errors would show on pages.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_display_true_in_process_is_reported(): void {
		$r = $this->check_defining( 'WP_DEBUG_DISPLAY', true );
		$this->assertFalse( $r['checks'][2]['active'] );
		$this->assertSame( 'WP_DEBUG_DISPLAY is on: errors still show on pages', $r['checks'][2]['difference'] );
	}

	/**
	 * Checks WP_DEBUG_DISPLAY defined false in a fresh process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_display_false_in_process_is_active(): void {
		$r = $this->check_defining( 'WP_DEBUG_DISPLAY', false );
		$this->assertTrue( $r['checks'][2]['active'] );
		$this->assertSame( '', $r['checks'][2]['difference'] );
	}

	public function test_check_writes_nothing(): void {
		$file   = ABSPATH . 'wp-load.php';
		$before = filemtime( $file );
		$opts   = wp_load_alloptions();
		ConfigCheck::check();
		clearstatcache();
		$this->assertSame( $before, filemtime( $file ) );
		$this->assertSame( $opts, wp_load_alloptions() );
	}
}
