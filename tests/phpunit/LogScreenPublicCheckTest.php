<?php
/**
 * Admin\LogScreen "Check if this log is public" tests (SPEC §8 F6, §6.4).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\PublicCheckView;
use Performant\ErrorLogViewer\Setup\PublicCheck;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * The button, the admin-post handler and the result notice, with pre_http_request stubbed.
 */
class LogScreenPublicCheckTest extends WP_UnitTestCase {

	/**
	 * Requests recorded.
	 *
	 * @var array
	 */
	private array $requests = array();

	/**
	 * Saved or created value.
	 *
	 * @var string
	 */
	private string $previous_log = '';

	/**
	 * Saved or created value.
	 *
	 * @var string
	 */
	private string $web_log = '';

	public function set_up() {
		parent::set_up();
		$this->requests     = array();
		$this->previous_log = (string) ini_get( 'error_log' );
		$this->web_log      = ABSPATH . 'perferrlog-public-test.log';
		copy( dirname( __DIR__ ) . '/fixtures/logs/small.log', $this->web_log );
		ini_set( 'error_log', $this->web_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		delete_option( PublicCheck::OPTION );
		$_SERVER['REQUEST_METHOD'] = 'POST';
	}

	public function tear_down() {
		ini_set( 'error_log', $this->previous_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		if ( file_exists( $this->web_log ) ) {
			unlink( $this->web_log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		unset( $_REQUEST['_wpnonce'], $_POST['_wpnonce'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Stub the HTTP layer and record each request.
	 *
	 * @param int    $code Status code.
	 * @param string $body Body.
	 */
	private function stub_http( int $code, string $body ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $code, $body ) {
				$this->requests[] = array( $url, $args );
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	private function login( string $role ): void {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		if ( is_multisite() && 'administrator' === $role ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
	}

	private function press( bool $with_nonce = true ): string {
		if ( $with_nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'perferrlog_check_public' );
		}
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		);
		try {
			PublicCheckView::handle_check_public();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	private function screen(): string {
		ob_start();
		LogScreen::render();
		return (string) ob_get_clean();
	}

	public function test_redirect_goes_to_the_right_admin() {
		$this->login( 'administrator' );
		$this->stub_http( 200, 'x' );
		$location = $this->press();
		$base     = is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'tools.php' );
		$this->assertStringStartsWith( 'redirect:' . $base . '?page=perferrlog', $location );
	}

	public function test_administrator_press_stores_result_and_redirects() {
		$this->login( 'administrator' );
		$this->stub_http( 200, "[25-Dec-2026 10:00:00 UTC] PHP Warning:  Something in /x/y.php on line 3\n" );
		$this->assertStringContainsString( 'redirect:', $this->press() );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'public', get_option( PublicCheck::OPTION )['state'] );

		$html = $this->screen();
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'Anyone can download this log from', $html );
		$this->assertStringContainsString( 'WP_DEBUG_LOG', $html );
		$this->assertStringContainsString( 'Require all denied', $html );
		$this->assertStringContainsString( 'deny all;', $html );
		$this->assertStringContainsString( 'Checked', $html );
	}

	public function test_404_shows_not_downloadable() {
		$this->login( 'administrator' );
		$this->stub_http( 404, '' );
		$this->press();
		$this->assertStringContainsString( 'Not downloadable from outside', $this->screen() );
	}

	public function test_editor_wrong_nonce_and_get_change_nothing() {
		$this->stub_http( 200, 'x' );
		$this->login( 'editor' );
		try {
			$this->press();
		} catch ( \WPDieException $e ) {
			$this->assertSame( 403, 403 );
		}

		$this->login( 'administrator' );
		$_REQUEST['_wpnonce'] = 'wrong';
		try {
			PublicCheckView::handle_check_public();
			$this->fail( 'Expected wp_die.' );
		} catch ( \WPDieException $e ) {
			$this->assertNotEmpty( $e->getMessage() );
		}

		$_SERVER['REQUEST_METHOD'] = 'GET';
		try {
			$this->press();
			$this->fail( 'Expected wp_die.' );
		} catch ( \WPDieException $e ) {
			$this->assertNotEmpty( $e->getMessage() );
		}

		$this->assertSame( array(), $this->requests );
		$this->assertFalse( get_option( PublicCheck::OPTION ) );
	}

	public function test_log_outside_web_root_has_sentence_and_no_button() {
		$this->login( 'administrator' );
		$this->stub_http( 200, 'x' );
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$html = $this->screen();
		$this->assertStringContainsString( 'outside the web root', $html );
		$this->assertStringNotContainsString( 'perferrlog_check_public', $html );
		$this->assertSame( array(), $this->requests );
	}
}
