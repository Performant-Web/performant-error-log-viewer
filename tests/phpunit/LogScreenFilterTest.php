<?php
/**
 * Admin\LogScreen filter bar, page links, by-plugin view and window choice (SPEC §8 F2, F4, F5).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Renders the screen's results part as an administrator.
 */
class LogScreenFilterTest extends WP_UnitTestCase {

	private const MIXED = "[01-Jan-2026 10:00:00 UTC] PHP Fatal error:  Uncaught Error: boom in /var/www/html/wp-content/plugins/acme/acme.php:10\n"
		. "[01-Jan-2026 10:01:00 UTC] PHP Parse error:  syntax error in /var/www/html/wp-content/plugins/acme/parse.php on line 3\n"
		. "[01-Jan-2026 10:02:00 UTC] PHP Warning:  Undefined variable \$x in /var/www/html/wp-content/plugins/other/other.php on line 20\n"
		. "[01-Jan-2026 10:03:00 UTC] PHP Notice:  Something odd in /var/www/html/wp-content/themes/twentytwentyfive/functions.php on line 2\n"
		. "[01-Jan-2026 10:04:00 UTC] PHP Deprecated:  Old call in /var/www/html/wp-includes/functions.php on line 4\n";

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		LogFixtures::cleanup();
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Locator-shaped array for a path.
	 *
	 * @param string $path Path.
	 * @return array<string,string>
	 */
	private function location( string $path ): array {
		return array(
			'source' => 'host',
			'path'   => $path,
			'folder' => dirname( $path ),
			'state'  => 'ok',
		);
	}

	/**
	 * Build and print the results the way the screen does, for a request.
	 *
	 * @param string              $path Log path.
	 * @param array<string,mixed> $get  Request values.
	 */
	private function render_for( string $path, array $get ): string {
		$model = LogScreen::build( $this->location( $path ), LogScreen::window_choice( $get ), $get );
		$print = new \ReflectionMethod( LogScreen::class, 'print_model' );
		$print->setAccessible( true );
		ob_start();
		$print->invoke( null, $model );
		return (string) ob_get_clean();
	}

	/**
	 * A log with $n distinct groups, spread over three plugins.
	 *
	 * @param int $n Groups.
	 */
	private function many( int $n ): string {
		$text = '';
		for ( $i = 0; $i < $n; $i++ ) {
			$word  = chr( 97 + intdiv( $i, 26 ) ) . chr( 97 + $i % 26 );
			$text .= '[01-Jan-2026 10:00:00 UTC] PHP Warning:  Problem ' . $word . ' in /var/www/html/wp-content/plugins/p' . ( $i % 3 ) . "/x.php on line 1\n";
		}
		return LogFixtures::sparse( strlen( $text ), $text );
	}

	/**
	 * Count rows in the results table.
	 *
	 * @param string $html Rendered HTML.
	 */
	private function rows( string $html ): int {
		return substr_count( $html, '<tr><td>' );
	}

	public function test_form_has_labelled_fields() {
		$html = $this->render_for( LogFixtures::sparse( strlen( self::MIXED ), self::MIXED ), array() );
		$this->assertStringContainsString( '<form method="get"', $html );
		foreach ( array( 'severity', 'source', 's', 'view', 'window' ) as $name ) {
			$this->assertStringContainsString( 'name="' . $name . '"', $html );
			$this->assertStringContainsString( 'for="perferrlog-' . $name . '"', $html );
		}
		$this->assertStringContainsString( 'value="plugin:acme"', $html );
		$this->assertStringContainsString( 'Plugin: acme', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
	}

	public function test_severity_fatal_shows_fatal_and_parse_only() {
		$html = $this->render_for( LogFixtures::sparse( strlen( self::MIXED ), self::MIXED ), array( 'severity' => 'fatal' ) );
		$this->assertSame( 2, $this->rows( $html ) );
		$this->assertStringContainsString( '<tr><td>Fatal</td>', $html );
		$this->assertStringContainsString( '<tr><td>Parse error', $html );
		$this->assertStringNotContainsString( 'Undefined variable', $html );
	}

	public function test_source_and_case_insensitive_search() {
		$path = LogFixtures::sparse( strlen( self::MIXED ), self::MIXED );
		$html = $this->render_for( $path, array( 'source' => 'plugin:other' ) );
		$this->assertSame( 1, $this->rows( $html ) );
		$this->assertStringContainsString( 'Undefined variable', $html );

		$html = $this->render_for( $path, array( 's' => 'UNDEFINED' ) );
		$this->assertSame( 1, $this->rows( $html ) );
		$this->assertStringContainsString( 'Undefined variable', $html );
	}

	public function test_source_drop_down_lists_via_core_callers() {
		$text = '[01-Jan-2026 10:00:00 UTC] PHP Fatal error:  Uncaught TypeError: wp_unslash(): Argument #1 must be of type array in ' . ABSPATH . "wp-includes/formatting.php:100\n"
			. "Stack trace:\n"
			. '#0 ' . ABSPATH . "wp-includes/formatting.php(120): wp_unslash()\n"
			. '#1 ' . WP_PLUGIN_DIR . "/acme-seo/acme-seo.php(42): do_action()\n"
			. "#2 {main}\n"
			. '  thrown in ' . ABSPATH . "wp-includes/formatting.php on line 100\n";
		$html = $this->render_for( LogFixtures::sparse( strlen( $text ), $text ), array() );
		$this->assertStringContainsString( 'value="via-core:plugin:acme-seo"', $html );
		$this->assertStringContainsString( 'Plugin: acme-seo (via core)', $html );
	}

	public function test_no_match_says_so_with_read_size() {
		$path = LogFixtures::sparse( strlen( self::MIXED ), self::MIXED );
		$html = $this->render_for( $path, array( 's' => 'nothing like this' ) );
		$this->assertSame( 0, $this->rows( $html ) );
		$this->assertStringContainsString( 'No match in the part of the log read (' . size_format( strlen( self::MIXED ) ) . ').', $html );
	}

	public function test_paging_keeps_the_filter() {
		$path = $this->many( 120 );
		$get  = array(
			'severity' => 'warning',
			's'        => 'Problem',
			'source'   => 'plugin:p1',
			'view'     => 'groups',
		);
		$html = $this->render_for( $path, array( 'severity' => 'warning' ) );
		$this->assertSame( 50, $this->rows( $html ) );
		$this->assertStringContainsString( 'Page 1 of 3', $html );
		$this->assertStringContainsString( 'paged=2', $html );

		$html = $this->render_for( $path, array_merge( $get, array( 'source' => '' ) ) );
		preg_match_all( '/<a class="page-numbers" href="([^"]+)"/', $html, $links );
		$this->assertNotEmpty( $links[1] );
		foreach ( $links[1] as $url ) {
			$url = html_entity_decode( $url );
			$this->assertStringContainsString( 'severity=warning', $url );
			$this->assertStringContainsString( 's=Problem', $url );
			$this->assertStringContainsString( 'view=groups', $url );
		}

		$html = $this->render_for( $path, array( 'paged' => '3' ) );
		$this->assertSame( 20, $this->rows( $html ) );
		$this->assertStringContainsString( 'Page 3 of 3', $html );

		$html = $this->render_for( $path, array_merge( $get, array( 'paged' => '1' ) ) );
		$this->assertSame( 40, $this->rows( $html ) );
		$this->assertStringNotContainsString( 'page-numbers', $html );

		$big  = $this->many( 160 );
		$html = $this->render_for( $big, $get );
		preg_match( '/<a class="page-numbers" href="([^"]+)"/', $html, $one );
		$this->assertStringContainsString( 'source=plugin%3Ap1', html_entity_decode( $one[1] ) );
	}

	public function test_form_action_and_page_links_use_the_right_admin() {
		$html = $this->render_for( $this->many( 120 ), array() );
		$base = is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'tools.php' );
		preg_match( '/<form method="get" action="([^"]+)"/', $html, $form );
		$this->assertSame( $base, html_entity_decode( $form[1] ) );
		preg_match_all( '/(?:href|action)="([^"]+)"/', $html, $m );
		$urls = array_filter( array_map( 'html_entity_decode', $m[1] ), static fn( $u ) => str_contains( $u, 'page=perferrlog' ) );
		$this->assertNotEmpty( $urls );
		foreach ( $urls as $url ) {
			$this->assertStringStartsWith( $base, $url );
		}
	}

	public function test_by_plugin_view_sums_counts_per_source() {
		$text = file_get_contents( dirname( __DIR__ ) . '/fixtures/logs/paths.log' ) . file_get_contents( dirname( __DIR__ ) . '/fixtures/logs/repeat.log' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixtures.
		$path = LogFixtures::sparse( strlen( $text ), $text );
		$html = $this->render_for( $path, array( 'view' => 'sources' ) );
		$this->assertStringContainsString( '<th scope="col">Error groups</th>', $html );
		$this->assertSame( 1, substr_count( $html, '<tr><td>Plugin: acme</td>' ) );
		$this->assertMatchesRegularExpression( '#<tr><td>Plugin: acme</td><td>(\d+)</td><td>2</td>#', $html );
		preg_match( '#<tr><td>Plugin: acme</td><td>(\d+)</td>#', $html, $m );
		$this->assertSame( 1 + substr_count( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/logs/repeat.log' ), 'acme.php on line 20' ), (int) $m[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
	}

	public function test_window_4_with_nonce_saves_and_reads_at_most_4_mb() {
		$path = LogFixtures::sparse( 2 * 1024 * 1024 * 1024, "[01-Jan-2026 10:00:00 UTC] PHP Warning:  tail in /x.php on line 1\n" );
		$get  = array(
			'window'   => '4',
			'_wpnonce' => wp_create_nonce( 'perferrlog_window' ),
		);
		$this->assertSame( 4194304, LogScreen::window_choice( $get ) );
		$this->assertSame( 4194304, (int) get_user_meta( get_current_user_id(), 'perferrlog_window', true ) );
		$model = LogScreen::build( $this->location( $path ), LogScreen::window_choice( array() ), array() );
		$this->assertLessThanOrEqual( 4194305, $model['bytes'] );
		$this->assertGreaterThan( 1048577, $model['bytes'] );
	}

	public function test_window_without_nonce_reads_but_does_not_save() {
		$this->assertSame( 4194304, LogScreen::window_choice( array( 'window' => '4' ) ) );
		$this->assertSame( '', get_user_meta( get_current_user_id(), 'perferrlog_window', true ) );
		$this->assertSame( 1048576, LogScreen::window_choice( array() ) );
	}

	public function test_invalid_window_values_give_1_mb() {
		$this->assertSame( 1048576, LogScreen::window_choice( array( 'window' => '64' ) ) );
		update_user_meta( get_current_user_id(), 'perferrlog_window', 'junk' );
		$this->assertSame( 1048576, LogScreen::window_choice( array() ) );
		update_user_meta( get_current_user_id(), 'perferrlog_window', 999 );
		$this->assertSame( 1048576, LogScreen::window_choice( array() ) );
	}

	public function test_hostile_values_render_unfiltered_first_page() {
		$path = $this->many( 60 );
		$html = $this->render_for(
			$path,
			array(
				'severity' => '<script>alert(1)</script>',
				'paged'    => '-4',
				's'        => '<script>x</script>',
				'source'   => '"><script>',
			)
		);
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( 'Page 1 of 2', $html );
		$this->assertSame( 50, $this->rows( $html ) );
	}
}
