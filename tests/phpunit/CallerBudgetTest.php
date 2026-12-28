<?php
/**
 * SPEC §10 budget for the caller lookup (F11): no query, no file read, at most 1 MB more memory on 2,000 entries.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Tests\Support\FileOpenCounter;
use WP_UnitTestCase;

/**
 * Measures the caller lookup against its budget.
 */
class CallerBudgetTest extends WP_UnitTestCase {

	/**
	 * One core fatal with a plugin frame in its trace. Lines come from tests/fixtures/logs/trace-core-fatal.log.
	 */
	private const ENTRY = "[01-Jan-2026 10:00:00 UTC] PHP Fatal error:  Uncaught TypeError: wp_unslash(): Argument #1 must be of type array, string given in /var/www/html/wp-includes/formatting.php:100\nStack trace:\n#0 /var/www/html/wp-includes/formatting.php(120): wp_unslash()\n#1 /var/www/html/wp-includes/class-wp-hook.php(324): WP_Hook->apply_filters()\n#2 /var/www/html/wp-content/plugins/acme-seo/acme-seo.php(42): do_action()\n#3 {main}\n  thrown in /var/www/html/wp-includes/formatting.php on line 100\n";

	public function tear_down(): void {
		FileOpenCounter::restore();
		parent::tear_down();
	}

	/**
	 * The counter must see an open, or the file-open assertion below proves nothing.
	 */
	public function test_file_open_counter_sees_an_open() {
		FileOpenCounter::swap();
		$handle = fopen( __FILE__, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		FileOpenCounter::restore();
		if ( is_resource( $handle ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$this->assertSame( 1, FileOpenCounter::$opens );
	}

	private function grouper(): Grouper {
		return new Grouper(
			new Normaliser( '/var/www/html/' ),
			new SourceResolver(
				array(
					'plugin'    => '/var/www/html/wp-content/plugins',
					'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
					'theme'     => '/var/www/html/wp-content/themes',
					'core'      => '/var/www/html/',
				)
			)
		);
	}

	/**
	 * Parsed entries for the MAX_ENTRIES cap: 2,000 core fatals, about 1 MB of log text.
	 *
	 * @return array{entries: list<array<string,mixed>>, bytes: int}
	 */
	private function two_thousand_entries(): array {
		$text = str_repeat( self::ENTRY, EntryParser::MAX_ENTRIES );
		$r    = EntryParser::parse( $text );
		return array(
			'entries' => $r['entries'],
			'bytes'   => strlen( $text ),
		);
	}

	/**
	 * The same entries with their traces removed: the grouper runs with no frame to walk.
	 *
	 * @param list<array<string,mixed>> $entries Parsed entries.
	 * @return list<array<string,mixed>>
	 */
	private function without_traces( array $entries ): array {
		return array_map(
			static fn( array $e ): array => array_merge(
				$e,
				array(
					'trace'     => array(),
					'trace_cut' => 0,
				)
			),
			$entries
		);
	}

	/**
	 * Bytes of peak memory that $fn adds on top of the peak already reached.
	 *
	 * @param callable $work Work to measure.
	 */
	private function peak_added( callable $work ): int {
		memory_reset_peak_usage();
		$before = memory_get_peak_usage();
		$result = $work();
		$added  = memory_get_peak_usage() - $before;
		unset( $result );
		return $added;
	}

	public function test_caller_lookup_budget_on_2000_entries() {
		if ( ! function_exists( 'memory_reset_peak_usage' ) ) {
			$this->markTestSkipped( 'memory_reset_peak_usage() needs PHP 8.2.' );
		}
		global $wpdb;
		$data    = $this->two_thousand_entries();
		$entries = $data['entries'];
		$flat    = $this->without_traces( $entries );
		$grouper = $this->grouper();

		$this->assertCount( EntryParser::MAX_ENTRIES, $entries );
		$this->assertGreaterThanOrEqual( 900000, $data['bytes'] );

		// Warm up: the first call loads classes and caches, which the budget should not count.
		$grouper->group( $entries );
		$grouper->group( $flat );

		$queries_before = $wpdb->num_queries;

		$with_callers = null;
		$t0           = hrtime( true );
		FileOpenCounter::swap();
		try {
			$with_added = $this->peak_added(
				function () use ( $grouper, $entries, &$with_callers ) {
					$with_callers = $grouper->group( $entries );
					return $with_callers;
				}
			);
			$with_ms    = ( hrtime( true ) - $t0 ) / 1e6;

			$t1         = hrtime( true );
			$flat_added = $this->peak_added(
				static fn() => $grouper->group( $flat )
			);
			$flat_ms    = ( hrtime( true ) - $t1 ) / 1e6;
		} finally {
			FileOpenCounter::restore();
		}
		$opens = FileOpenCounter::$opens;

		$this->assertSame( 'found', $with_callers[0]['caller']['state'], 'The run must reach the caller lookup, or it proves nothing.' );
		$this->assertSame( $queries_before, $wpdb->num_queries, 'Caller lookup ran a query.' );
		$this->assertSame( 0, $opens, 'Caller lookup opened a file.' );
		$this->assertLessThanOrEqual( 1048576, $with_added - $flat_added, 'Caller lookup added more than 1 MB of peak memory.' );

		// Recorded, not asserted: SPEC §10 judges time nightly.
		fwrite( STDERR, sprintf( "\nCallerBudget: with callers %.1f ms, without %.1f ms, peak +%d / +%d bytes\n", $with_ms, $flat_ms, $with_added, $flat_added ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.DevelopmentFunctions.error_log_fwrite
	}
}
