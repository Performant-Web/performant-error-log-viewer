<?php
/**
 * Admin\LogScreen setup panel tests, through the screen (SPEC §8 F1, F3, F8).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Setup\ConfigCheck;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Drives LogScreen::render() and asserts on the "Set up logging" panel only.
 *
 * Logging is on when error_log points at a file and off when it is empty, so both states are set with ini_set().
 */
class LogScreenSetupTest extends WP_UnitTestCase {

	/**
	 * The error_log value to restore.
	 *
	 * @var string
	 */
	private string $error_log = '';

	/**
	 * The display_errors value to restore.
	 *
	 * @var string
	 */
	private string $display_errors = '';

	public function set_up(): void {
		parent::set_up();
		$this->error_log      = (string) ini_get( 'error_log' );
		$this->display_errors = (string) ini_get( 'display_errors' );

		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user ); // The screen is for super administrators on a network (SPEC §6.7).
		}
		wp_set_current_user( $user );
	}

	public function tear_down(): void {
		if ( '' === (string) ini_get( 'open_basedir' ) ) { // A restricted process cannot restore it, and ends with the test.
			ini_set( 'error_log', $this->error_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restoring the test value.
			$this->set_display_errors( $this->display_errors );
		}
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Set the display_errors ini, which ConfigCheck reads at runtime. A test value only; WP_DEBUG_DISPLAY is a constant and cannot be changed here.
	 *
	 * @param string $value ini value.
	 */
	private function set_display_errors( string $value ): void {
		ini_set( 'display_errors', $value ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- The setting under test.
	}

	/**
	 * Render the whole screen the way an administrator sees it.
	 */
	private function render_screen(): string {
		ob_start();
		LogScreen::render();
		return (string) ob_get_clean();
	}

	/**
	 * Logging off: no error_log configured.
	 */
	private function logging_off(): void {
		ini_set( 'error_log', '' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test.
	}

	/**
	 * Logging on: error_log points at a readable file.
	 */
	private function logging_on(): void {
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test.
	}

	/**
	 * The setup panel's markup from a rendered screen.
	 *
	 * @param string $html Rendered screen.
	 */
	private function panel( string $html ): string {
		$this->assertMatchesRegularExpression( '/<details class="perferrlog-setup"[^>]*>.*?<\/details>/s', $html );
		preg_match( '/<details class="perferrlog-setup"[^>]*>.*?<\/details>/s', $html, $match );
		return $match[0];
	}

	public function test_logging_off_opens_panel_with_lines_and_promise() {
		$this->logging_off();
		$panel = $this->panel( $this->render_screen() );
		$this->assertStringStartsWith( '<details class="perferrlog-setup" open>', $panel );
		$this->assertStringContainsString( '<pre>' . esc_html( implode( "\n", ConfigCheck::LINES_ON ) ) . '</pre>', $panel );
		$this->assertStringContainsString( 'Paste these lines above the line', $panel );
		$this->assertStringContainsString( 'This plugin never edits wp-config.php.', $panel );
		$this->assertStringContainsString( 'href="https://performantweb.com/guides"', $panel );
	}

	public function test_logging_on_closes_panel_with_off_lines_and_production_sentence() {
		$this->logging_on();
		$panel = $this->panel( $this->render_screen() );
		$this->assertStringStartsWith( '<details class="perferrlog-setup">', $panel );
		$this->assertStringContainsString( '<pre>' . esc_html( implode( "\n", ConfigCheck::LINES_OFF ) ) . '</pre>', $panel );
		$this->assertStringContainsString( 'To switch logging off, change these lines in wp-config.php:', $panel );
		$this->assertStringContainsString( 'Production sites should keep logging off when not troubleshooting.', $panel );
		$this->assertStringNotContainsString( 'This plugin never edits wp-config.php.', $panel );
	}

	public function test_logging_on_panel_sits_after_the_table() {
		$this->logging_on();
		$html = $this->render_screen();
		$this->assertStringContainsString( '<table class="widefat striped">', $html );
		$this->assertGreaterThan( strpos( $html, '</table>' ), strpos( $html, 'perferrlog-setup' ) );
	}

	public function test_not_active_check_says_so_and_gives_the_difference() {
		$this->logging_on();
		$this->set_display_errors( '1' );
		$panel = $this->panel( $this->render_screen() );
		$this->assertStringContainsString(
			'<li><code>' . esc_html( ConfigCheck::LINES_ON[3] ) . '</code> <strong>not active</strong>: display_errors is on: errors still show on pages</li>',
			$panel
		);
	}

	public function test_active_check_is_labelled_active_without_a_difference() {
		$this->logging_on();
		$this->set_display_errors( '0' );
		$panel = $this->panel( $this->render_screen() );
		$this->assertStringContainsString(
			'<li><code>' . esc_html( ConfigCheck::LINES_ON[3] ) . '</code> <strong>active</strong></li>',
			$panel
		);
		$this->assertStringNotContainsString( 'display_errors is on', $panel );
	}

	public function test_not_configured_state_opens_the_panel() {
		$this->logging_off(); // Not configured means no error_log, so logging is off too.
		$html = $this->render_screen();
		$this->assertStringContainsString( 'No PHP error log is configured.', $html );
		$this->assertStringStartsWith( '<details class="perferrlog-setup" open>', $this->panel( $html ) );
	}

	public function test_failed_read_opens_the_panel_even_when_logging_is_on() {
		$this->logging_on();
		add_filter(
			'perferrlog_normaliser_rules',
			static function () {
				throw new \RuntimeException( 'rule boom' );
			}
		);
		$html = $this->render_screen();
		$this->assertStringContainsString( 'Could not read the log', $html );
		$this->assertStringStartsWith( '<details class="perferrlog-setup" open>', $this->panel( $html ) );
	}
}
