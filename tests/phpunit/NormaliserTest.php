<?php
/**
 * Parse\Normaliser tests: one test per rule of SPEC §9, each with its fixture line.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the group key.
 */
class NormaliserTest extends WP_UnitTestCase {

	private const WP_FOLDER = '/var/www/html/';

	public function tear_down(): void {
		remove_all_filters( 'perferrlog_normaliser_rules' );
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Key of one message with the test WordPress folder.
	 *
	 * @param string $message First line of an entry.
	 * @return string
	 */
	private function key( string $message ): string {
		return ( new Normaliser( self::WP_FOLDER ) )->key( $message );
	}

	/**
	 * Messages of a fixture, time already removed by the entry parser.
	 *
	 * @param string $name Fixture file name.
	 * @return list<string>
	 */
	private function messages( string $name ): array {
		$r = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( $name ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		return array_column( $r['entries'], 'message' );
	}

	public function test_unix_path_loses_the_wordpress_folder() {
		$this->assertSame(
			'PHP Warning: In a plugin in wp-content/plugins/acme/acme.php on line 1',
			$this->key( 'PHP Warning:  In a plugin in /var/www/html/wp-content/plugins/acme/acme.php on line 1' )
		);
	}

	public function test_windows_path_loses_the_wordpress_folder() {
		$normaliser = new Normaliser( 'C:\inetpub\wwwroot\\' );
		$this->assertSame(
			'PHP Warning: On Windows in wp-content/plugins/acme/acme.php on line 7',
			$normaliser->key( 'PHP Warning:  On Windows in C:\inetpub\wwwroot\wp-content\plugins\acme\acme.php on line 7' )
		);
	}

	public function test_memory_errors_differing_only_in_bytes_share_a_key() {
		$keys = array_map( fn( $m ) => $this->key( $m ), $this->messages( 'memory.log' ) );
		$this->assertCount( 3, $keys );
		$this->assertCount( 1, array_unique( $keys ) );
		$this->assertSame(
			'PHP Fatal error: Allowed memory size of N bytes exhausted (tried to allocate N bytes) in wp-content/plugins/acme/acme.php on line 9',
			$keys[0]
		);
	}

	public function test_hex_addresses_and_object_ids_become_hash() {
		$this->assertSame(
			'PHP Fatal error: Object at # in x.php',
			$this->key( 'PHP Fatal error: Object at 0x7f3a2b10 in x.php' )
		);
		$this->assertSame(
			'PHP Notice: Object # gone',
			$this->key( 'PHP Notice: Object #123 gone' )
		);
	}

	public function test_runs_of_whitespace_collapse_and_trim() {
		$this->assertSame(
			'PHP Warning: Undefined variable $x',
			$this->key( "  PHP Warning:   Undefined  variable \t\$x  " )
		);
	}

	public function test_line_numbers_are_kept() {
		$this->assertNotSame(
			$this->key( 'PHP Warning:  Undefined variable $x in a.php on line 10' ),
			$this->key( 'PHP Warning:  Undefined variable $x in a.php on line 11' )
		);
	}

	public function test_every_repeat_line_gives_one_key() {
		$keys = array_map( fn( $m ) => $this->key( $m ), $this->messages( 'repeat.log' ) );
		$this->assertCount( 300, $keys );
		$this->assertCount( 1, array_unique( $keys ) );
	}

	public function test_filter_adding_a_rule_changes_the_key() {
		add_filter(
			'perferrlog_normaliser_rules',
			static function ( $rules ) {
				$rules['/Warning/'] = 'Notice';
				return $rules;
			}
		);
		$this->assertSame(
			'PHP Notice: Undefined variable $x',
			$this->key( 'PHP Warning:  Undefined variable $x' )
		);
	}

	public function test_filter_returning_a_string_gives_the_built_in_behaviour() {
		$message  = 'PHP Warning:  In a plugin in /var/www/html/wp-content/plugins/acme/acme.php on line 1';
		$expected = $this->key( $message );
		add_filter(
			'perferrlog_normaliser_rules',
			static fn() => 'not an array'
		);
		$this->assertSame( $expected, $this->key( $message ) );
	}

	public function test_rule_with_invalid_pattern_is_skipped_without_a_warning() {
		$message  = 'PHP Warning:  Undefined variable $x';
		$expected = $this->key( $message );
		add_filter(
			'perferrlog_normaliser_rules',
			static function ( $rules ) {
				$rules['/(unclosed/'] = 'broken';
				return $rules;
			}
		);
		$this->assertSame( $expected, $this->key( $message ) );
	}

	public function test_invalid_utf8_returns_a_string_without_a_warning() {
		$key = $this->key( "PHP Warning:  bad \xC3\x28 bytes in /var/www/html/wp-content/x.php" );
		$this->assertIsString( $key );
		$this->assertSame( 'PHP Warning: bad ' . "\xC3\x28" . ' bytes in wp-content/x.php', $key );
	}
}
