<?php
/**
 * The screen never writes wp-config.php (SPEC §6.3, §12).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\PublicCheckView;
use Performant\ErrorLogViewer\Admin\ClearView;
use Performant\ErrorLogViewer\Setup\OwnLog;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Renders the screen in every read state and checks wp-config.php is untouched.
 */
class NoWriteTest extends WP_UnitTestCase {

	/**
	 * Hash and modification time of wp-config.php, or 'absent' when neither place has one.
	 */
	private function config_fingerprint(): string {
		$path = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		if ( ! file_exists( $path ) ) {
			return 'absent';
		}
		clearstatcache();
		return md5_file( $path ) . ':' . filemtime( $path );
	}

	/**
	 * Render the screen with the given error_log value.
	 *
	 * @param string $error_log The error_log ini value to point the screen at.
	 */
	private function render_with( string $error_log ): void {
		$previous = ini_get( 'error_log' );
		ini_set( 'error_log', $error_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		ob_start();
		LogScreen::render();
		ob_end_clean();
		ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
	}

	public function tear_down() {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_wp_config_is_unchanged_in_every_state() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user ); // The screen is for super administrators on a network (SPEC §6.7).
		}
		wp_set_current_user( $user );
		$before = $this->config_fingerprint();

		$this->render_with( '' ); // not_configured.
		$this->render_with( 'syslog' ); // syslog.
		$this->render_with( sys_get_temp_dir() . '/perferrlog-nowrite-missing.log' ); // missing.
		$this->render_with( LogFixtures::copy( 'small.log' ) ); // ok.
		$this->render_with( sys_get_temp_dir() ); // not_a_file.

		add_filter(
			'perferrlog_normaliser_rules',
			static function () {
				throw new \RuntimeException( 'rule boom' );
			}
		);
		$this->render_with( LogFixtures::copy( 'small.log' ) ); // failed.

		$this->assertSame( $before, $this->config_fingerprint() );
	}

	public function test_wp_config_is_unchanged_after_the_public_check_handler() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		$before = $this->config_fingerprint();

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
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_check_public' );
		try {
			PublicCheckView::handle_check_public();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertSame( $before, $this->config_fingerprint() );
	}

	public function test_wp_config_is_unchanged_after_the_clear_handler() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		$before   = $this->config_fingerprint();
		$previous = ini_get( 'error_log' );
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_clear' );
		try {
			ClearView::handle_clear();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$_SERVER['REQUEST_METHOD'] = 'GET';
		ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		$this->assertSame( $before, $this->config_fingerprint() );
	}

	public function test_support_view_writes_no_option() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		$before                    = wp_load_alloptions( true );
		$_GET['perferrlog_action'] = 'support';
		$this->render_with( LogFixtures::copy( 'small.log' ) );
		unset( $_GET['perferrlog_action'] );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertSame( $before, wp_load_alloptions( true ) );
	}

	public function test_wp_config_is_unchanged_by_the_own_log() {
		$made = ! is_dir( WPMU_PLUGIN_DIR );
		if ( $made ) {
			mkdir( WPMU_PLUGIN_DIR, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		$before = $this->config_fingerprint();
		OwnLog::start();
		OwnLog::stop();
		OwnLog::remove_all();
		$this->assertSame( $before, $this->config_fingerprint() );
		if ( $made ) {
			rmdir( WPMU_PLUGIN_DIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}
