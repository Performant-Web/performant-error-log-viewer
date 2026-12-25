<?php
/**
 * Admin\LogScreen setup panel tests (SPEC §8 F1, F3, F8).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Setup\ConfigCheck;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the "Set up logging" panel, built from ConfigCheck::evaluate() with stubbed running values.
 */
class LogScreenSetupTest extends WP_UnitTestCase {

	/**
	 * Running values where every recommended line is active.
	 *
	 * @return array<string,mixed>
	 */
	private function all_on(): array {
		return array(
			'WP_DEBUG'         => true,
			'WP_DEBUG_LOG'     => true,
			'WP_DEBUG_DISPLAY' => false,
			'display_errors'   => '0',
		);
	}

	/**
	 * Evaluate running values for a locator source.
	 *
	 * @param array<string,mixed> $running Running values.
	 * @param string              $source  Locator source.
	 * @return array<string,mixed>
	 */
	private function check( array $running, string $source ): array {
		return ConfigCheck::evaluate( $running, array( 'source' => $source ) );
	}

	/**
	 * Print the setup panel the way the screen does.
	 *
	 * @param array<string,mixed> $check Config check result.
	 * @param string              $state Read state.
	 */
	private function render_setup( array $check, string $state = 'ok' ): string {
		$print = new \ReflectionMethod( LogScreen::class, 'print_setup' );
		$print->setAccessible( true );
		ob_start();
		$print->invoke( null, $check, $state );
		return (string) ob_get_clean();
	}

	public function test_logging_off_opens_panel_with_lines_and_promise() {
		$html = $this->render_setup( $this->check( array( 'WP_DEBUG' => false ), 'none' ) );
		$this->assertStringContainsString( '<details class="perferrlog-setup" open>', $html );
		foreach ( ConfigCheck::LINES_ON as $line ) {
			$this->assertStringContainsString( esc_html( $line ), $html );
		}
		$this->assertStringContainsString( 'Paste these lines above the line', $html );
		$this->assertStringContainsString( 'This plugin never edits wp-config.php.', $html );
		$this->assertStringContainsString( 'href="https://performantweb.com/guides"', $html );
		$this->assertStringNotContainsString( esc_html( ConfigCheck::LINES_OFF[0] ), $html );
	}

	public function test_logging_on_closes_panel_with_off_lines_and_production_sentence() {
		$html = $this->render_setup( $this->check( $this->all_on(), 'constant_true' ) );
		$this->assertStringContainsString( '<details class="perferrlog-setup">', $html );
		$this->assertStringNotContainsString( ' open>', $html );
		foreach ( ConfigCheck::LINES_OFF as $line ) {
			$this->assertStringContainsString( esc_html( $line ), $html );
		}
		$this->assertStringContainsString( 'Production sites should keep logging off when not troubleshooting.', $html );
		$this->assertStringContainsString( 'href="https://performantweb.com/guides"', $html );
	}

	public function test_not_active_check_says_so_and_gives_the_difference() {
		$running = array_merge( $this->all_on(), array( 'WP_DEBUG_DISPLAY' => true ) );
		$html    = $this->render_setup( $this->check( $running, 'constant_true' ) );
		$this->assertStringContainsString( 'not active', $html );
		$this->assertStringContainsString( 'WP_DEBUG_DISPLAY is on: errors still show on pages', $html );
	}

	public function test_active_checks_are_labelled_active() {
		$html = $this->render_setup( $this->check( $this->all_on(), 'constant_true' ) );
		$this->assertSame( 4, substr_count( $html, '<strong>active</strong>' ) );
		$this->assertStringNotContainsString( 'not active', $html );
	}

	public function test_not_configured_and_failed_states_open_the_panel_even_when_logging_is_on() {
		$check = $this->check( $this->all_on(), 'constant_true' );
		$this->assertStringContainsString( '<details class="perferrlog-setup" open>', $this->render_setup( $check, 'not_configured' ) );
		$this->assertStringContainsString( '<details class="perferrlog-setup" open>', $this->render_setup( $check, 'failed' ) );
	}

	public function test_screen_renders_the_panel_after_a_failed_read() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user ); // The screen is for super administrators on a network (SPEC §6.7).
		}
		wp_set_current_user( $user );
		$previous = ini_get( 'error_log' );
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		add_filter(
			'perferrlog_normaliser_rules',
			static function () {
				throw new \RuntimeException( 'rule boom' );
			}
		);
		ob_start();
		LogScreen::render();
		$html = (string) ob_get_clean();
		ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		LogFixtures::cleanup();
		$this->assertStringContainsString( 'Could not read the log', $html );
		$this->assertStringContainsString( '<details class="perferrlog-setup" open>', $html );
	}
}
