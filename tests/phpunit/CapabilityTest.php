<?php
/**
 * Who may see the log screen (SPEC §6.7).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\ClearView;
use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\OwnLogView;
use Performant\ErrorLogViewer\Admin\PublicCheckView;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use Performant\ErrorLogViewer\Tests\Support\RecordingStream;
use WP_UnitTestCase;

/**
 * Covers the capability check.
 */
class CapabilityTest extends WP_UnitTestCase {

	/**
	 * Roles that must be refused.
	 *
	 * @return array<string,string[]>
	 */
	public static function refused_roles(): array {
		return array(
			'editor'     => array( 'editor' ),
			'subscriber' => array( 'subscriber' ),
		);
	}

	/**
	 * Others get a 403 and nothing is read.
	 *
	 * @dataProvider refused_roles
	 * @param string $role Role.
	 */
	public function test_others_get_a_403_and_nothing_is_read( string $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$reads = 0;
		add_filter(
			'perferrlog_window_bytes',
			static function ( $window ) use ( &$reads ) {
				++$reads;
				return $window;
			}
		);
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( 'die:' . ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				};
			}
		);
		try {
			LogScreen::render();
			$this->fail( 'Expected wp_die.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'die:403', $e->getMessage() );
		}
		$this->assertSame( 0, $reads, 'The window is only asked for once reading starts.' );
	}

	public function test_administrator_sees_it() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			$this->assertFalse( LogScreen::can_view() );
			return;
		}
		$this->assertTrue( LogScreen::can_view() );
		ob_start();
		LogScreen::render();
		$this->assertStringContainsString( '<h1>Error Log</h1>', (string) ob_get_clean() );
	}

	public function test_no_menu_on_a_network_site() {
		global $submenu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$submenu['tools.php'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A clean slate for the assertion.
		LogScreen::register_menu();
		if ( is_multisite() ) {
			$this->assertEmpty( $submenu['tools.php'] );
		} else {
			$this->assertNotEmpty( $submenu['tools.php'] );
		}
	}

	public function test_network_menu_sits_under_settings() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network only.' );
		}
		global $submenu;
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $user );
		wp_set_current_user( $user );
		$submenu['settings.php'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A clean slate for the assertion.
		LogScreen::register_network_menu();
		$this->assertSame( 'perferrlog', end( $submenu['settings.php'] )[2] );
	}

	public function test_site_administrator_is_refused_on_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network only.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$previous                  = (string) ini_get( 'error_log' );
		RecordingStream::$opens    = 0;
		RecordingStream::$reads    = array();
		RecordingStream::$returned = 0;
		stream_wrapper_register( 'perferrlogtest', RecordingStream::class );
		ini_set( 'error_log', 'perferrlogtest://' . LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( 'die:' . ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				};
			}
		);
		$handlers = array(
			'render'              => array( LogScreen::class, 'render' ),
			'handle_clear'        => array( ClearView::class, 'handle_clear' ),
			'handle_check_public' => array( PublicCheckView::class, 'handle_check_public' ),
			'handle_start'        => array( OwnLogView::class, 'handle_start' ),
			'handle_stop'         => array( OwnLogView::class, 'handle_stop' ),
		);
		foreach ( $handlers as $method => $callable ) {
			try {
				$callable();
				$this->fail( 'Expected wp_die for ' . $method );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'die:403', $e->getMessage() );
			}
			$this->assertSame( 0, RecordingStream::$opens, 'The log must not be opened by ' . $method );
		}
		stream_wrapper_unregister( 'perferrlogtest' );
		ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		LogFixtures::cleanup();
	}

	public function test_own_log_handlers_refuse_an_editor_and_write_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( 'die:' . ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				};
			}
		);
		$mu = WPMU_PLUGIN_DIR . '/perferrlog-own-log.php';
		foreach ( array( 'handle_start', 'handle_stop' ) as $method ) {
			try {
				OwnLogView::$method();
				$this->fail( 'Expected wp_die for ' . $method );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'die:403', $e->getMessage() );
			}
		}
		$this->assertFileDoesNotExist( $mu );
		$this->assertNull( \Performant\ErrorLogViewer\Setup\OwnLog::get() );
	}

	/**
	 * A site administrator on a network is refused by both own-log handlers, and the must-use folder is left as it was.
	 */
	public function test_site_administrator_cannot_start_or_stop_own_log_on_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network only.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( 'die:' . ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				};
			}
		);
		$before = $this->mu_folder_listing();
		foreach ( array( 'handle_start', 'handle_stop' ) as $method ) {
			try {
				OwnLogView::$method();
				$this->fail( 'Expected wp_die for ' . $method );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'die:403', $e->getMessage() );
			}
		}
		$this->assertSame( $before, $this->mu_folder_listing() );
		$this->assertNull( \Performant\ErrorLogViewer\Setup\OwnLog::get() );
	}

	/**
	 * Names in the must-use folder, or an empty list when it does not exist.
	 *
	 * @return string[]
	 */
	private function mu_folder_listing(): array {
		return is_dir( WPMU_PLUGIN_DIR ) ? array_values( array_diff( (array) scandir( WPMU_PLUGIN_DIR ), array( '.', '..' ) ) ) : array();
	}

	public function test_super_administrator_sees_the_screen_on_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network only.' );
		}
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $user );
		wp_set_current_user( $user );
		ob_start();
		LogScreen::render();
		$this->assertStringContainsString( '<h1>Error Log</h1>', (string) ob_get_clean() );
	}

	public function test_screen_url_points_at_the_right_admin() {
		$base = is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'tools.php' );
		$this->assertStringStartsWith( $base . '?page=perferrlog', LogScreen::screen_url() );
		$this->assertStringContainsString( 'perferrlog_action=support', LogScreen::screen_url( array( 'perferrlog_action' => 'support' ) ) );
	}
}
