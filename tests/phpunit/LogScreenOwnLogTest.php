<?php
/**
 * Start logging and Stop logging on the screen (SPEC §8 F12, §6.7, §6.9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\OwnLogView;
use Performant\ErrorLogViewer\Setup\OwnLog;
use Performant\ErrorLogViewer\Setup\PublicCheck;
use WP_UnitTestCase;

/**
 * The button, the handlers, the check on the next load and the notices.
 */
class LogScreenOwnLogTest extends WP_UnitTestCase {

	/**
	 * Saved error_log.
	 *
	 * @var string
	 */
	private string $previous_log = '';

	/**
	 * Whether this test made the mu-plugins folder.
	 *
	 * @var bool
	 */
	private bool $made_mu_dir = false;

	public function set_up(): void {
		parent::set_up();
		$this->previous_log = (string) ini_get( 'error_log' );
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) {
			mkdir( WPMU_PLUGIN_DIR, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			$this->made_mu_dir = true;
		}
		ini_set( 'error_log', '' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Logging off.
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$user                      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'blocked', 'No requests in tests.' ) );
	}

	public function tear_down(): void {
		OwnLog::remove_all();
		$mu = WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;
		if ( is_file( $mu ) ) {
			unlink( $mu ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( $this->made_mu_dir && is_dir( WPMU_PLUGIN_DIR ) ) {
			rmdir( WPMU_PLUGIN_DIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		ini_set( 'error_log', $this->previous_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		unset( $_REQUEST['_wpnonce'], $_GET['perferrlog_action'], $_GET['perferrlog_own_log'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		parent::tear_down();
	}

	private function screen(): string {
		ob_start();
		LogScreen::render();
		return (string) ob_get_clean();
	}

	/**
	 * Run a handler with a nonce (or not) and return what it threw: the redirect or the die code.
	 *
	 * @param callable $handler Handler.
	 * @param string   $nonce   Nonce action, '' for none.
	 */
	private function press( callable $handler, string $nonce ): string {
		unset( $_REQUEST['_wpnonce'] );
		if ( '' !== $nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce );
		}
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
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
			$handler();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	private function start(): string {
		return $this->press( array( OwnLogView::class, 'handle_start' ), 'perferrlog_start_logging' );
	}

	public function test_button_nonce_and_note_when_logging_is_off() {
		$html = $this->screen();
		$this->assertStringContainsString( 'name="action" value="perferrlog_start_logging"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringContainsString( 'Errors that happen before must-use plugins load are not written to this log.', $html );
	}

	public function test_no_button_when_the_mu_folder_is_missing() {
		$missing = sys_get_temp_dir() . '/perferrlog-no-mu-' . uniqid();
		ob_start();
		OwnLogView::print_start_control( array( 'logging_on' => false ), $missing );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'perferrlog_start_logging', $html );
		$this->assertStringContainsString( 'does not exist or is not writable, so use the lines above', $html );
	}

	public function test_no_button_when_logging_is_already_on_from_wp_config() {
		ob_start();
		OwnLogView::print_start_control( array( 'logging_on' => true ) );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'perferrlog_start_logging', $html );
		$this->assertStringContainsString( 'Another log is already active, so there is nothing to start.', $html );
	}

	/**
	 * Each fixed result key prints its own notice text, and nothing else.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function failure_notices(): array {
		return array(
			'failed_folder' => array( 'failed_folder', 'Logging did not start: Could not create the log folder.' ),
			'failed_file'   => array( 'failed_file', 'Logging did not start: Could not write the must-use file.' ),
			'exists'        => array( 'exists', 'Logging did not start: A file named perferrlog-own-log.php is already in the must-use plugins folder.' ),
			'stop_failed'   => array( 'stop_failed', 'Could not stop logging: the must-use file could not be removed.' ),
		);
	}

	/**
	 * Each fixed result key prints its notice.
	 *
	 * @dataProvider failure_notices
	 * @param string $key  Result key the handler redirects back with.
	 * @param string $text Notice text the screen must print.
	 */
	public function test_each_failure_key_prints_its_notice( string $key, string $text ) {
		$_GET['perferrlog_own_log'] = $key;
		$html                       = $this->screen();
		$this->assertStringContainsString( $text, $html );
		foreach ( self::failure_notices() as $other ) {
			if ( $other[0] !== $key ) {
				$this->assertStringNotContainsString( $other[1], $html );
			}
		}
	}

	/**
	 * OwnLog::start()'s failure messages must map to the keys the notices are printed for.
	 */
	public function test_start_failure_messages_map_to_their_result_keys() {
		$method = perferrlog_accessible( new \ReflectionMethod( OwnLogView::class, 'start_key' ) );
		$this->assertSame( 'failed_folder', $method->invoke( null, 'Could not create the log folder.' ) );
		$this->assertSame( 'failed_file', $method->invoke( null, 'Could not write the must-use file.' ) );
		$this->assertSame( 'exists', $method->invoke( null, 'A file named perferrlog-own-log.php is already in the must-use plugins folder.' ) );
	}

	public function test_start_goes_pending_then_the_next_load_confirms() {
		$this->assertSame( 'redirect:' . LogScreen::screen_url( array( 'perferrlog_own_log' => 'pending' ) ), $this->start() );
		$this->assertSame( 'pending', OwnLog::get()['state'] );
		ini_set( 'error_log', OwnLog::log_path( OwnLog::get() ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$html = $this->screen();
		$this->assertStringContainsString( 'Logging started. New errors go to', $html );
		$this->assertStringContainsString( 'On nginx, add this rule', $html );
		$this->assertSame( 'on', OwnLog::get()['state'] );
		$this->assertNotNull( PublicCheck::last( time() ) );
		$this->assertStringContainsString( 'Stop logging', $html );
	}

	public function test_next_load_with_another_path_says_it_did_not_start_and_removes_the_file() {
		$this->start();
		ini_set( 'error_log', '/tmp/somewhere-else.log' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$html = $this->screen();
		$this->assertStringContainsString( 'Logging did not start on this host.', $html );
		$this->assertStringContainsString( 'Your host ignores the setting from a must-use file.', $html );
		$this->assertFileDoesNotExist( WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE );
	}

	public function test_stop_confirm_changes_nothing_and_post_removes_only_our_file() {
		$this->start();
		ini_set( 'error_log', OwnLog::log_path( OwnLog::get() ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$this->screen();
		$other = WPMU_PLUGIN_DIR . '/other-plugin.php';
		file_put_contents( $other, "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET['perferrlog_action'] = 'confirm_stop_logging';
		$html                      = $this->screen();
		$this->assertStringContainsString( 'Stop logging? The must-use file is removed', $html );
		$this->assertFileExists( WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$result                    = $this->press( array( OwnLogView::class, 'handle_stop' ), 'perferrlog_stop_logging' );
		$this->assertStringContainsString( 'perferrlog_own_log=stopped', $result );
		$this->assertFileDoesNotExist( WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE );
		$this->assertFileExists( $other );
		unlink( $other ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$_GET['perferrlog_own_log'] = 'stopped';
		unset( $_GET['perferrlog_action'] );
		$this->assertStringContainsString( 'Logging stopped.', $this->screen() );
	}

	public function test_handlers_refuse_get_and_a_missing_nonce() {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertSame( 'die:405', $this->press( array( OwnLogView::class, 'handle_start' ), 'perferrlog_start_logging' ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertSame( 'die:403', $this->press( array( OwnLogView::class, 'handle_start' ), '' ) );
		$this->assertSame( 'die:403', $this->press( array( OwnLogView::class, 'handle_stop' ), '' ) );
		$this->assertFileDoesNotExist( WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE );
		$this->assertNull( OwnLog::get() );
	}

	public function test_unknown_result_key_prints_nothing_from_the_request() {
		$_GET['perferrlog_own_log'] = '<script>alert(1)</script>';
		$this->assertStringNotContainsString( 'alert(1)', $this->screen() );
	}
}
