<?php
/**
 * The plugin sends nothing off the site (SPEC §6.4, §12, §13).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\ClearView;
use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\PublicCheckView;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Records every request through pre_http_request.
 */
class NoOutboundTest extends WP_UnitTestCase {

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

	public function set_up() {
		parent::set_up();
		$this->requests     = array();
		$this->previous_log = (string) ini_get( 'error_log' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array( $url, $args );
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 404,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->previous_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_SERVER['REQUEST_METHOD'] = 'GET';
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_rendering_in_every_state_makes_no_request() {
		$web = ABSPATH . 'perferrlog-nooutbound.log';
		copy( dirname( __DIR__ ) . '/fixtures/logs/small.log', $web );
		foreach ( array( '', 'syslog', sys_get_temp_dir() . '/perferrlog-none.log', LogFixtures::copy( 'small.log' ), $web, sys_get_temp_dir() ) as $value ) {
			ini_set( 'error_log', $value ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			ob_start();
			LogScreen::render();
			ob_end_clean();
		}
		unlink( $web ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$this->assertSame( array(), $this->requests );
	}

	public function test_handler_makes_one_get_to_own_site_with_no_body() {
		$web = ABSPATH . 'perferrlog-nooutbound.log';
		copy( dirname( __DIR__ ) . '/fixtures/logs/small.log', $web );
		ini_set( 'error_log', $web ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_check_public' );
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		try {
			PublicCheckView::handle_check_public();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		unlink( $web ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$this->assertCount( 1, $this->requests );
		list( $url, $args ) = $this->requests[0];
		$this->assertSame( wp_parse_url( site_url(), PHP_URL_HOST ), wp_parse_url( $url, PHP_URL_HOST ) );
		$this->assertNull( wp_parse_url( $url, PHP_URL_QUERY ) );
		$this->assertSame( 'GET', $args['method'] );
		$this->assertEmpty( $args['body'] ?? '' );
	}

	public function test_clear_handler_makes_no_request() {
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST['_wpnonce']      = wp_create_nonce( 'perferrlog_clear' );
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		try {
			ClearView::handle_clear();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_support_view_makes_no_request() {
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_GET['perferrlog_action'] = 'support';
		ob_start();
		LogScreen::render();
		ob_end_clean();
		unset( $_GET['perferrlog_action'] );
		$this->assertSame( array(), $this->requests );
	}
}
