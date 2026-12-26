<?php
/**
 * Admin\LogScreen tests (SPEC §8 F1, F2, F8, F10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the read states and the table.
 */
class LogScreenTest extends WP_UnitTestCase {

	/**
	 * Locator-shaped array for a path.
	 *
	 * @param string $path  Path.
	 * @param string $state Locator state.
	 * @return array<string,string>
	 */
	private function location( string $path, string $state = 'ok' ): array {
		return array(
			'source' => 'host',
			'path'   => $path,
			'folder' => dirname( $path ),
			'state'  => $state,
		);
	}

	/**
	 * Render a model the way the screen does.
	 *
	 * @param array<string,string> $location Location.
	 */
	private function render_for( array $location ): string {
		$model = LogScreen::build( $location, 1048576 );
		$print = new \ReflectionMethod( LogScreen::class, 'print_model' );
		$print->setAccessible( true );
		ob_start();
		$print->invoke( null, $model );
		return (string) ob_get_clean();
	}

	public function tear_down() {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_small_log_shows_rows_with_severity_time_message_source() {
		$html = $this->render_for( $this->location( LogFixtures::copy( 'small.log' ) ) );
		$this->assertSame( 5, substr_count( $html, '<tr><td>' ) );
		$this->assertStringContainsString( 'Showing all', $html );
		$this->assertMatchesRegularExpression( '/\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2} UTC/', $html );
		$this->assertMatchesRegularExpression( '/<td>(Warning|Notice|Fatal error|Deprecated)/', $html );
	}

	public function test_missing_file() {
		$path = sys_get_temp_dir() . '/perferrlog-nope.log';
		$html = $this->render_for( $this->location( $path, 'missing' ) );
		$this->assertStringContainsString( 'No errors logged yet', $html );
		$this->assertStringContainsString( 'Watching: ' . $path, $html );
	}

	public function test_none_and_syslog() {
		$none = $this->render_for(
			array(
				'source' => 'none',
				'path'   => '',
				'folder' => '',
				'state'  => 'not_configured',
			)
		);
		$this->assertStringContainsString( 'No PHP error log is configured.', $none );
		$sys = $this->render_for(
			array(
				'source' => 'syslog',
				'path'   => '',
				'folder' => '',
				'state'  => 'syslog',
			)
		);
		$this->assertStringContainsString( 'syslog', $sys );
	}

	public function test_unreadable_names_folder_and_fix() {
		$path = LogFixtures::copy( 'small.log' );
		chmod( $path, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		if ( is_readable( $path ) ) {
			$this->markTestSkipped( 'Running as a user that ignores file modes.' );
		}
		$html = $this->render_for( $this->location( $path, 'unreadable' ) );
		$this->assertStringContainsString( 'PHP cannot read the log file in ' . dirname( $path ), $html );
		$this->assertStringContainsString( 'Ask your host', $html );
	}

	public function test_sparse_two_gb_summary_and_partial_entry() {
		$tail = "tail of an older entry\n[01-Jan-2026 10:00:00 UTC] PHP Warning:  late in /var/www/html/wp-content/plugins/foo/foo.php on line 3\n";
		$path = LogFixtures::sparse( 2 * 1024 * 1024 * 1024, $tail );
		$html = $this->render_for( $this->location( $path ) );
		$this->assertStringContainsString( 'Showing the last 1 MB of 2.0 GB.', $html );
		$this->assertStringContainsString( 'One older partial entry was skipped.', $html );
	}

	public function test_unknown_format_shows_raw_lines() {
		$html = $this->render_for( $this->location( LogFixtures::copy( 'unknown-format.log' ) ) );
		$this->assertStringContainsString( 'Format not recognised, showing raw lines', $html );
	}

	public function test_a_throwing_rule_filter_shows_could_not_read() {
		add_filter(
			'perferrlog_normaliser_rules',
			static function () {
				throw new \RuntimeException( 'rule boom' );
			}
		);
		$html = $this->render_for( $this->location( LogFixtures::copy( 'small.log' ) ) );
		$this->assertStringContainsString( 'Could not read the log', $html );
		$this->assertStringContainsString( 'rule boom', $html );
	}

	public function test_hostile_log_is_escaped() {
		$html = $this->render_for( $this->location( LogFixtures::copy( 'hostile.log' ) ) );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertDoesNotMatchRegularExpression( '/[\x00-\x08\x0B-\x1F\x7F]/', $html );
	}

	public function test_screen_links_use_the_right_admin() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		$previous = (string) ini_get( 'error_log' );
		ini_set( 'error_log', LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		ob_start();
		LogScreen::render();
		$html = (string) ob_get_clean();
		ini_set( 'error_log', $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$base = is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'tools.php' );
		preg_match_all( '/(?:href|action)="([^"]+)"/', $html, $m );
		$urls = array_filter( array_map( 'html_entity_decode', $m[1] ), static fn( $u ) => str_contains( $u, 'page=perferrlog' ) );
		$this->assertNotEmpty( $urls );
		foreach ( $urls as $url ) {
			$this->assertStringStartsWith( $base, $url );
		}
	}

	public function test_menu_and_other_pages_cost_nothing() {
		global $wpdb, $submenu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = $wpdb->num_queries;
		LogScreen::register_menu();
		$this->assertSame( $before, $wpdb->num_queries );
		if ( is_multisite() ) {
			$this->assertEmpty( $submenu['tools.php'] ?? array() );
			return;
		}
		$this->assertSame( 'perferrlog', end( $submenu['tools.php'] )[2] );
	}

	public function test_screen_stays_within_five_queries() {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = $wpdb->num_queries;
		$this->render_for( $this->location( LogFixtures::copy( 'small.log' ) ) );
		$this->assertLessThanOrEqual( 5, $wpdb->num_queries - $before );
	}
}
