<?php
/**
 * Admin\LogScreen "Copy for support" tests (SPEC §8 F9, §6.7, §6.10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use Performant\ErrorLogViewer\Tests\Support\RecordingStream;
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
		if ( in_array( 'perferrlogtest', stream_get_wrappers(), true ) ) {
			stream_wrapper_unregister( 'perferrlogtest' );
		}
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function screen(): string {
		ob_start();
		LogScreen::render();
		return (string) ob_get_clean();
	}

	/**
	 * The text inside the support textarea, unescaped.
	 */
	private function support_text(): string {
		$html = $this->screen();
		preg_match( '/<textarea[^>]*>(.*?)<\/textarea>/s', $html, $m );
		return html_entity_decode( $m[1] ?? '' );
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
		$text = $this->support_text();
		$this->assertStringContainsString( PERFERRLOG_VERSION, $text );
		$this->assertStringContainsString( PHP_VERSION, $text );
		$this->assertStringContainsString( 'Source:', $text );
		$this->assertStringNotContainsString( home_url(), $text );
		$this->assertStringNotContainsString( 'secretadmin@example.org', $text );
		$this->assertStringNotContainsString( 'secretadminname', $text );
		$this->assertStringNotContainsString( 'http', $text );
	}

	/**
	 * An editor is refused before the log is touched: no open, no read, no window (SPEC §6.7).
	 */
	public function test_editor_gets_403_and_nothing_is_read() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		RecordingStream::$opens    = 0;
		RecordingStream::$reads    = array();
		RecordingStream::$returned = 0;
		stream_wrapper_register( 'perferrlogtest', RecordingStream::class );
		ini_set( 'error_log', 'perferrlogtest://' . LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky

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
		remove_all_filters( 'wp_die_handler' );

		$this->assertSame( 403, $code );
		$this->assertSame( 0, RecordingStream::$opens, 'The log must not be opened for an editor.' );
		$this->assertSame( array(), RecordingStream::$reads, 'The log must not be read for an editor.' );
		$this->assertSame( 0, RecordingStream::$returned, 'No bytes of the log may be handed back to an editor.' );
	}

	/**
	 * The Errors section holds the newest 20 of 25 groups, newest first (F9, SPEC §6.10).
	 */
	public function test_errors_section_shows_only_the_newest_20_of_25_groups() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );

		// Group i has its own message and a later time than group i-1, so "newest" is known.
		$lines = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$letter  = chr( ord( 'a' ) + $i );
			$lines[] = sprintf(
				'[01-Jan-2026 10:%02d:00 UTC] PHP Warning:  Widget failure %s in /var/www/html/wp-content/plugins/acme/acme.php on line 20',
				$i,
				$letter
			);
		}
		file_put_contents( ini_get( 'error_log' ), implode( "\n", $lines ) . "\n" ); // phpcs:ignore WordPress.PHP.IniSet.Risky, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.

		$text   = $this->support_text();
		$errors = (string) strstr( $text, '### Errors' );
		$groups = array_values( array_filter( explode( "\n", $errors ), static fn( $line ) => str_contains( $line, ' | ' ) ) );
		$this->assertCount( 20, $groups, 'Exactly 20 group lines in the Errors section.' );
		$this->assertStringContainsString( 'Widget failure y in', $groups[0], 'The newest group comes first.' );
		$this->assertStringContainsString( 'Widget failure f in', $groups[19], 'The 20th group is the 20th newest.' );
		$this->assertStringNotContainsString( 'Widget failure e in', $errors, 'Groups older than the newest 20 are left out.' );
		$this->assertStringNotContainsString( 'Widget failure a in', $errors );
	}
}
