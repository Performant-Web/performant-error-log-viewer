<?php
/**
 * Parse\CallerResolver tests (SPEC §8 F11).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Parse\CallerResolver;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the caller of a core fatal.
 *
 * The cases pick entries by position in trace-core-fatal.log (0 is the oldest entry).
 * Each position is pinned to the first line it must hold, so a reordered or edited
 * fixture fails with a clear message instead of testing the wrong entry.
 */
class CallerResolverTest extends WP_UnitTestCase {

	/**
	 * First line (as EntryParser rebuilds it) of the entry at each position.
	 */
	private const FIRST_LINES = array(
		0 => '[01-Jan-2026 10:00:00 UTC] PHP Fatal error:  Uncaught TypeError: wp_unslash',
		1 => '[01-Jan-2026 10:01:00 UTC] PHP Fatal error:  Uncaught TypeError: wp_unslash',
		2 => '[01-Jan-2026 10:02:00 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function st_helper()',
		3 => '[01-Jan-2026 10:03:00 UTC] PHP Fatal error:  Uncaught Exception: Something failed',
		4 => '[01-Jan-2026 10:04:00 UTC] PHP Fatal error:  Uncaught Error: Class "WP_Missing" not found',
		5 => '[01-Jan-2026 10:05:00 UTC] PHP Fatal error:  Uncaught Error: Maximum function nesting level',
		6 => '[01-Jan-2026 10:06:00 UTC] PHP Fatal error:  Uncaught TypeError: wp_cache_get(): bad key',
		7 => '[01-Jan-2026 10:07:00 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function acme_missing()',
		8 => '[01-Jan-2026 10:08:00 UTC] PHP Fatal error:  Uncaught Exception: run failed',
	);

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * The nth entry (file order, 0-based) of the fixture, after checking it is the one the test expects.
	 *
	 * @param int $n Entry number.
	 * @return array
	 */
	private function entry( int $n ): array {
		$r       = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( 'trace-core-fatal.log' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		$entries = array_reverse( $r['entries'] );
		$entry   = $entries[ $n ];
		$line    = '[' . $entry['time'] . '] ' . $entry['message'];
		$this->assertStringContainsString(
			self::FIRST_LINES[ $n ],
			$line,
			sprintf( 'Fixture entry %d is no longer the expected one; trace-core-fatal.log changed order or content.', $n )
		);
		return $entry;
	}

	/**
	 * Caller result for the nth entry (file order, 0-based) of the fixture.
	 *
	 * @param int $n Entry number.
	 * @return array
	 */
	private function caller( int $n ): array {
		$sources = new SourceResolver(
			array(
				'plugin'    => '/var/www/html/wp-content/plugins',
				'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
				'theme'     => '/var/www/html/wp-content/themes',
				'core'      => '/var/www/html/',
			)
		);
		$win     = new SourceResolver(
			array(
				'plugin'    => 'C:\inetpub\wwwroot\wp-content\plugins',
				'mu-plugin' => 'C:\inetpub\wwwroot\wp-content\mu-plugins',
				'theme'     => 'C:\inetpub\wwwroot\wp-content\themes',
				'core'      => 'C:\inetpub\wwwroot\\',
			)
		);
		if ( 7 === $n ) {
			$sources = new SourceResolver(
				array(
					'plugin' => '/srv/plugins',
					'core'   => '/var/www/html/',
				)
			);
		}
		if ( 6 === $n ) {
			$sources = $win;
		}
		$entry = $this->entry( $n );
		return ( new CallerResolver( $sources ) )->caller( $entry, $sources->resolve( $entry['message'] ) );
	}

	public function test_throwable_plugin() {
		$c = $this->caller( 0 );
		$this->assertSame( 'found', $c['state'] );
		$this->assertSame( 'Plugin: acme-seo', SourceResolver::label( $c['source'] ) );
	}

	public function test_theme() {
		$c = $this->caller( 1 );
		$this->assertSame( 'found', $c['state'] );
		$this->assertSame( 'Theme: twentyx', SourceResolver::label( $c['source'] ) );
	}

	public function test_xdebug_mu_plugin() {
		$c = $this->caller( 2 );
		$this->assertSame( 'found', $c['state'] );
		$this->assertSame( 'Must-use: site-tweaks.php', SourceResolver::label( $c['source'] ) );
	}

	public function test_none_and_no_trace() {
		$this->assertSame( 'none', $this->caller( 3 )['state'] );
		$this->assertSame( 'none', $this->caller( 4 )['state'] );
	}

	public function test_cut() {
		$c = $this->caller( 5 );
		$this->assertSame( 'cut', $c['state'] );
		$this->assertNull( $c['source'] );
	}

	public function test_windows() {
		$c = $this->caller( 6 );
		$this->assertSame( 'found', $c['state'] );
		$this->assertSame( 'Plugin: acme-seo', SourceResolver::label( $c['source'] ) );
	}

	public function test_custom_folder_after_abspath_file() {
		$c = $this->caller( 7 );
		$this->assertSame( 'found', $c['state'] );
		$this->assertSame( 'Plugin: acme-seo', SourceResolver::label( $c['source'] ) );
	}

	public function test_own_source_plugin_is_not_core() {
		$this->assertSame( 'not-core', $this->caller( 8 )['state'] );
	}
}
