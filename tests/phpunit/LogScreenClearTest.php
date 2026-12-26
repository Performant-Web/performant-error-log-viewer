<?php
/**
 * Admin\LogScreen "Clear log" tests (SPEC §8 F7, §6.9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\ClearView;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use Performant\ErrorLogViewer\Tests\Support\UnwritableStream;
use WP_UnitTestCase;

/**
 * The button, the large-file notice, the confirm view and the admin-post handler.
 */
class LogScreenClearTest extends WP_UnitTestCase {

	/**
	 * Saved value.
	 *
	 * @var string
	 */
	private string $previous_log = '';

	/**
	 * Log under test.
	 *
	 * @var string
	 */
	private string $log = '';

	public function set_up() {
		parent::set_up();
		$this->previous_log = (string) ini_get( 'error_log' );
		$this->log          = LogFixtures::copy( 'small.log' );
		ini_set( 'error_log', $this->log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->login( 'administrator' );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->previous_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		unset( $_REQUEST['_wpnonce'], $_GET['perferrlog_action'], $_GET['perferrlog_clear'], $_GET['perferrlog_bytes'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		if ( file_exists( $this->log ) ) {
			chmod( $this->log, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function login( string $role ): void {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		if ( is_multisite() && 'administrator' === $role ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
	}

	private function screen(): string {
		ob_start();
		LogScreen::render();
		return (string) ob_get_clean();
	}

	private function press( bool $with_nonce = true ): string {
		if ( $with_nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'perferrlog_clear' );
		}
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		);
		try {
			ClearView::handle_clear();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	public function test_large_file_notice_over_the_filtered_limit() {
		add_filter(
			'perferrlog_large_file_bytes',
			static function () {
				return 1024;
			}
		);
		file_put_contents( $this->log, str_repeat( "[25-Dec-2026 10:00:00 UTC] PHP Warning:  x in /a.php on line 1\n", 30 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$html = $this->screen();
		$this->assertStringContainsString( 'Logging left on makes it grow without end', $html );
		$this->assertStringContainsString( 'confirm_clear', $html );
	}

	public function test_small_log_has_button_but_no_large_notice() {
		file_put_contents( $this->log, "[25-Dec-2026 10:00:00 UTC] PHP Warning:  x in /a.php on line 1\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$html = $this->screen();
		$this->assertStringNotContainsString( 'grow without end', $html );
		$this->assertStringContainsString( 'Clear log', $html );
	}

	public function test_confirm_view_names_path_and_size_and_changes_nothing() {
		$size                      = filesize( $this->log );
		$_GET['perferrlog_action'] = 'confirm_clear';
		$html                      = $this->screen();
		$this->assertStringContainsString( esc_html( $this->log ), $html );
		$this->assertStringContainsString( 'perferrlog_clear', $html );
		$this->assertStringContainsString( 'Cancel', $html );
		clearstatcache();
		$this->assertSame( $size, filesize( $this->log ) );
	}

	public function test_redirect_goes_to_the_right_admin() {
		$this->login( 'administrator' );
		$location = $this->press();
		$base     = is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'tools.php' );
		$this->assertStringStartsWith( 'redirect:' . $base . '?page=perferrlog', $location );
	}

	public function test_administrator_post_with_nonce_truncates_and_screen_shows_result() {
		$size     = filesize( $this->log );
		$location = $this->press();
		$this->assertStringContainsString( 'perferrlog_clear=cleared', $location );
		$this->assertStringContainsString( 'perferrlog_bytes=' . $size, $location );
		clearstatcache();
		$this->assertFileExists( $this->log );
		$this->assertSame( 0, filesize( $this->log ) );

		$_GET['perferrlog_clear'] = 'cleared';
		$_GET['perferrlog_bytes'] = (string) $size;
		$html                     = $this->screen();
		$this->assertStringContainsString( 'Log cleared', $html );
		$this->assertStringContainsString( 'No errors logged yet', $html );
	}

	public function test_get_missing_nonce_wrong_nonce_and_editor_change_nothing() {
		$size = filesize( $this->log );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_clear' );
		$this->assertDies();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		unset( $_REQUEST['_wpnonce'] );
		$this->assertDies();

		$_REQUEST['_wpnonce'] = 'wrong';
		$this->assertDies();

		$this->login( 'editor' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perferrlog_clear' );
		$this->assertDies();

		clearstatcache();
		$this->assertSame( $size, filesize( $this->log ) );
	}

	private function assertDies(): void {
		try {
			ClearView::handle_clear();
			$this->fail( 'Expected wp_die.' );
		} catch ( \WPDieException $e ) {
			$this->assertNotEmpty( $e->getMessage() );
		}
	}

	public function test_unwritable_log_shows_folder_whoever_runs_the_tests() {
		$scheme = 'perferrlogunwritable';
		stream_wrapper_register( $scheme, UnwritableStream::class );
		try {
			$path = $scheme . '://log';
			ini_set( 'error_log', $path ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test.
			$this->assertStringContainsString( 'perferrlog_clear=not_writable', $this->press() );
			$_GET['perferrlog_clear'] = 'not_writable';
			$html                     = $this->screen();
			$this->assertStringContainsString( 'not writable by the web server', $html );
			$this->assertStringContainsString( esc_html( dirname( $path ) ), $html );
		} finally {
			stream_wrapper_unregister( $scheme );
		}
	}

	public function test_not_writable_log_shows_folder_and_keeps_size() {
		chmod( $this->log, 0444 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		clearstatcache();
		if ( is_writable( $this->log ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			$this->markTestSkipped( 'This user can write a 0444 file (running as root).' );
		}
		$size = filesize( $this->log );
		$this->assertStringContainsString( 'perferrlog_clear=not_writable', $this->press() );
		$_GET['perferrlog_clear'] = 'not_writable';
		$html                     = $this->screen();
		$this->assertStringContainsString( 'not writable by the web server', $html );
		$this->assertStringContainsString( esc_html( dirname( $this->log ) ), $html );
		clearstatcache();
		$this->assertSame( $size, filesize( $this->log ) );
	}
}
