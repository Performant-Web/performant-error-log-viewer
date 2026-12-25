<?php
/**
 * Who may see the log screen (SPEC §6.7).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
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
}
