<?php
/**
 * Admin\LogScreen "Copy for support" tests (SPEC §8 F9, §6.7, §6.10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * The support view.
 */
class LogScreenSupportTest extends WP_UnitTestCase {

	/**
	 * Saved value.
	 *
	 * @var string
	 */
	private string $previous_log = '';

	public function set_up() {
		parent::set_up();
		$this->previous_log = (string) ini_get( 'error_log' );
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$_GET['perferrlog_action'] = 'support';
	}

	public function tear_down() {
		ini_set( 'error_log', $this->previous_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		unset( $_GET['perferrlog_action'] );
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function screen(): string {
		ob_start();
		LogScreen::render();
		return (string) ob_get_clean();
	}

	public function test_administrator_sees_a_labelled_readonly_textarea_without_personal_data() {
		$user = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'secretadminname',
				'user_email' => 'secretadmin@example.org',
			)
		);
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		$html = $this->screen();

		$this->assertMatchesRegularExpression( '/<label for="perferrlog-support">/', $html );
		$this->assertMatchesRegularExpression( '/<textarea readonly[^>]*id="perferrlog-support"/', $html );
		preg_match( '/<textarea[^>]*>(.*?)<\/textarea>/s', $html, $m );
		$text = html_entity_decode( $m[1] );
		$this->assertStringContainsString( PERFERRLOG_VERSION, $text );
		$this->assertStringContainsString( PHP_VERSION, $text );
		$this->assertStringContainsString( 'Source:', $text );
		$this->assertStringNotContainsString( home_url(), $text );
		$this->assertStringNotContainsString( 'secretadmin@example.org', $text );
		$this->assertStringNotContainsString( 'secretadminname', $text );
		$this->assertStringNotContainsString( 'http', $text );
	}

	public function test_editor_gets_403_and_nothing_is_read() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$code = 0;
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new \RuntimeException( esc_html( (string) $args['response'] ) );
			}
		);
		$level = ob_get_level();
		try {
			$this->screen();
		} catch ( \RuntimeException $e ) {
			$code = (int) $e->getMessage();
		}
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		$this->assertSame( 403, $code );
	}
}
