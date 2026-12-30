<?php
/**
 * No flow creates a file or changes PHP's log setting (SPEC §6.5, P7, §12).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\ClearView;
use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\PublicCheckView;
use Performant\ErrorLogViewer\Setup\OwnLog;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Runs every flow between two snapshots of the folders a plugin could write to.
 */
class NoLogCreatedTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user ); // The screen is for super administrators on a network (SPEC §6.7).
		}
		wp_set_current_user( $user );
	}

	public function tear_down() {
		$_GET = array();
		unset( $_REQUEST['_wpnonce'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Every path under WP_CONTENT_DIR, plus the top level of ABSPATH and the temp folder.
	 *
	 * @return array<string,true> Path as key.
	 */
	private function snapshot(): array {
		$found = array();
		$this->walk( WP_CONTENT_DIR, true, $found );
		$this->walk( untrailingslashit( ABSPATH ), false, $found );
		$this->walk( untrailingslashit( get_temp_dir() ), false, $found );
		return $found;
	}

	/**
	 * Add the entries of a folder to $found.
	 *
	 * @param string             $dir       Folder to list.
	 * @param bool               $recursive Whether to descend into subfolders.
	 * @param array<string,true> $found     Collected paths, by reference.
	 */
	private function walk( string $dir, bool $recursive, array &$found ): void {
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An unreadable folder is simply empty here.
		if ( false === $entries ) {
			return;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$path = $dir . '/' . $entry;
			if ( $this->is_fixture_copy( $path ) ) {
				continue;
			}
			$found[ $path ] = true;
			if ( $recursive && is_dir( $path ) && ! is_link( $path ) ) {
				$this->walk( $path, true, $found );
			}
		}
	}

	/**
	 * Temporary copies the test makes through LogFixtures are not the screen's doing.
	 *
	 * @param string $path Path to check.
	 */
	private function is_fixture_copy( string $path ): bool {
		return untrailingslashit( get_temp_dir() ) === dirname( $path ) && str_starts_with( basename( $path ), 'perferrlog-' );
	}

	/**
	 * The two settings that decide where PHP's own errors go.
	 *
	 * @return array<string,string>
	 */
	private function log_settings(): array {
		return array(
			'error_log'  => (string) ini_get( 'error_log' ),
			'log_errors' => (string) ini_get( 'log_errors' ),
		);
	}

	/**
	 * Run a flow and fail if it made a file or folder, or changed PHP's log settings.
	 *
	 * @param callable $flow The flow under test.
	 */
	private function assert_flow_creates_nothing( callable $flow ): void {
		$before_paths    = $this->snapshot();
		$before_settings = $this->log_settings();

		$flow();

		$after_paths = $this->snapshot();
		$appeared    = array_keys( array_diff_key( $after_paths, $before_paths ) );
		$vanished    = array_keys( array_diff_key( $before_paths, $after_paths ) );
		$this->assertSame( array(), $appeared, 'A flow created: ' . implode( ', ', $appeared ) );
		$this->assertSame( array(), $vanished, 'A flow removed: ' . implode( ', ', $vanished ) );
		$this->assertSame( $before_settings, $this->log_settings(), 'A flow changed PHP\'s log setting.' );
	}

	/**
	 * Render the screen with the given error_log value, restoring it afterwards.
	 *
	 * @param string $error_log The error_log ini value to point the screen at.
	 * @param array  $get       Query values to set for the render.
	 */
	private function render_with( string $error_log, array $get = array() ): void {
		$previous = ini_get( 'error_log' );
		ini_set( 'error_log', $error_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_GET = $get;
		ob_start();
		LogScreen::render();
		ob_end_clean();
		$_GET = array();
		ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
	}

	public function test_every_read_state_creates_nothing() {
		$this->assert_flow_creates_nothing(
			function () {
				$this->render_with( '' ); // not_configured.
				$this->render_with( 'syslog' ); // syslog.
				$this->render_with( sys_get_temp_dir() . '/perferrlog-nowrite-missing.log' ); // missing.
				$this->render_with( LogFixtures::copy( 'small.log' ) ); // ok.
				$this->render_with( LogFixtures::copy( 'unknown-format.log' ) ); // raw.
				$this->render_with( sys_get_temp_dir() ); // not_a_file.
				$this->render_with( LogFixtures::copy( 'small.log' ), array( 'perferrlog_action' => 'support' ) );
			}
		);
	}

	public function test_failed_state_creates_nothing() {
		add_filter(
			'perferrlog_normaliser_rules',
			static function () {
				throw new \RuntimeException( 'rule boom' );
			}
		);
		$this->assert_flow_creates_nothing(
			function () {
				$this->render_with( LogFixtures::copy( 'small.log' ) ); // failed.
			}
		);
	}

	public function test_window_save_creates_nothing() {
		$path = LogFixtures::sparse( 2 * 1024 * 1024 * 1024, "[01-Jan-2026 10:00:00 UTC] PHP Warning:  tail in /x.php on line 1\n" );
		$this->assert_flow_creates_nothing(
			function () use ( $path ) {
				$this->render_with(
					$path,
					array(
						'window'   => '4',
						'_wpnonce' => wp_create_nonce( 'perferrlog_window' ),
					)
				);
			}
		);
	}

	public function test_filter_and_by_plugin_views_create_nothing() {
		$this->assert_flow_creates_nothing(
			function () {
				$this->render_with( LogFixtures::copy( 'paths.log' ), array( 'severity' => 'fatal' ) );
				$this->render_with( LogFixtures::copy( 'paths.log' ), array( 'view' => 'sources' ) );
			}
		);
	}

	public function test_confirm_clear_view_creates_nothing() {
		$this->assert_flow_creates_nothing(
			function () {
				$this->render_with( LogFixtures::copy( 'small.log' ), array( 'perferrlog_action' => 'confirm_clear' ) );
			}
		);
	}

	public function test_clear_handler_creates_nothing() {
		$log = LogFixtures::copy( 'small.log' );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		);
		$this->assert_flow_creates_nothing(
			function () use ( $log ) {
				$previous = ini_get( 'error_log' );
				ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
				$_SERVER['REQUEST_METHOD'] = 'POST';
				$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_clear' );
				try {
					ClearView::handle_clear();
				} catch ( \RuntimeException $e ) {
					unset( $e ); // The redirect after clearing; the log itself may shrink, never appear or vanish.
				}
				$_SERVER['REQUEST_METHOD'] = 'GET';
				ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			}
		);
	}

	public function test_public_check_handler_creates_nothing() {
		add_filter(
			'pre_http_request',
			static function () {
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 404,
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		);
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		$this->assert_flow_creates_nothing(
			function () {
				$previous = ini_get( 'error_log' );
				ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
				$_SERVER['REQUEST_METHOD'] = 'POST';
				$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_check_public' );
				try {
					PublicCheckView::handle_check_public();
				} catch ( \RuntimeException $e ) {
					unset( $e ); // The redirect after the check.
				}
				$_SERVER['REQUEST_METHOD'] = 'GET';
				ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			}
		);
	}

	/**
	 * F12's start is the one flow allowed to create files: our folder holds the log and two guards, nothing else.
	 */
	public function test_own_log_start_keeps_only_our_files() {
		$made_mu_dir = ! is_dir( WPMU_PLUGIN_DIR );
		if ( $made_mu_dir ) {
			mkdir( WPMU_PLUGIN_DIR, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		$r = OwnLog::start();
		$this->assertTrue( $r['ok'], $r['message'] );
		$folder = dirname( OwnLog::log_path( OwnLog::get() ) );
		$names  = array_values( array_diff( (array) scandir( $folder ), array( '.', '..' ) ) ); // scandir, not glob: glob skips .htaccess.
		sort( $names );
		$this->assertSame( array( '.htaccess', 'index.php', basename( OwnLog::log_path( OwnLog::get() ) ) ), $names );

		OwnLog::remove_all();
		if ( $made_mu_dir ) {
			rmdir( WPMU_PLUGIN_DIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}

	public function test_source_never_calls_ini_set() {
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src' ) );
		foreach ( $iterator as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Source scan in a test.
			$this->assertStringNotContainsString( 'ini_set(', $code, $file->getPathname() . ' changes PHP settings.' );
		}
	}
}
