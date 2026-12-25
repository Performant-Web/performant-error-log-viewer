<?php
/**
 * Parse\Severity tests (SPEC §8 F1, F5, F10, §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Severity;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the severity of an entry and its word.
 */
class SeverityTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Message prefixes as PHP and WordPress write them, with the severity each one maps to.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function prefix_provider(): array {
		return array(
			'fatal'                => array( 'PHP Fatal error:  Uncaught Error', Severity::FATAL ),
			'recoverable fatal'    => array( 'PHP Recoverable fatal error:  Argument', Severity::FATAL ),
			'catchable fatal'      => array( 'PHP Catchable fatal error:  Object', Severity::FATAL ),
			'parse'                => array( 'PHP Parse error:  syntax error, unexpected end', Severity::PARSE ),
			'warning'              => array( 'PHP Warning:  Undefined variable $x', Severity::WARNING ),
			'notice'               => array( 'PHP Notice:  Undefined index: id', Severity::NOTICE ),
			'deprecated'           => array( 'PHP Deprecated:  Function old_thing is deprecated', Severity::DEPRECATED ),
			'database'             => array( "WordPress database error Table 'wp.wp_posts' doesn't exist for query SELECT 1", Severity::DATABASE ),
			'plain text'           => array( 'Something the plugin did not write', Severity::OTHER ),
			'strict standards'     => array( 'PHP Strict Standards:  Declaration should be compatible', Severity::OTHER ),
			'leading spaces'       => array( '   PHP Warning:  indented', Severity::WARNING ),
			'prefix without space' => array( 'PHP Warnings are a word here', Severity::OTHER ),
		);
	}

	/**
	 * Each prefix maps to its severity.
	 *
	 * @dataProvider prefix_provider
	 *
	 * @param string $message  Entry message.
	 * @param string $expected Severity expected.
	 */
	public function test_message_maps_to_severity( string $message, string $expected ): void {
		$this->assertSame( $expected, Severity::of( $message ) );
	}

	public function test_small_log_first_lines_map_to_their_fixture_severity(): void {
		$parsed = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( 'small.log' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		// The parser lists newest first; back to file order.
		$messages = array_reverse( array_column( $parsed['entries'], 'message' ) );
		$this->assertSame(
			array( Severity::FATAL, Severity::WARNING, Severity::NOTICE, Severity::DEPRECATED, Severity::WARNING ),
			array_map( array( Severity::class, 'of' ), $messages )
		);
	}

	public function test_every_severity_has_a_non_empty_word(): void {
		$all = array( Severity::FATAL, Severity::PARSE, Severity::WARNING, Severity::NOTICE, Severity::DEPRECATED, Severity::DATABASE, Severity::OTHER );
		foreach ( $all as $severity ) {
			$this->assertNotSame( '', Severity::label( $severity ), $severity );
		}
	}

	public function test_words_are_the_ones_the_screen_shows(): void {
		$this->assertSame( 'Fatal', Severity::label( Severity::FATAL ) );
		$this->assertSame( 'Parse error', Severity::label( Severity::PARSE ) );
		$this->assertSame( 'Warning', Severity::label( Severity::WARNING ) );
		$this->assertSame( 'Notice', Severity::label( Severity::NOTICE ) );
		$this->assertSame( 'Deprecated', Severity::label( Severity::DEPRECATED ) );
		$this->assertSame( 'Database', Severity::label( Severity::DATABASE ) );
		$this->assertSame( 'Other', Severity::label( Severity::OTHER ) );
	}

	public function test_constant_values_are_the_stored_strings(): void {
		$this->assertSame( 'fatal', Severity::FATAL );
		$this->assertSame( 'parse', Severity::PARSE );
		$this->assertSame( 'warning', Severity::WARNING );
		$this->assertSame( 'notice', Severity::NOTICE );
		$this->assertSame( 'deprecated', Severity::DEPRECATED );
		$this->assertSame( 'database', Severity::DATABASE );
		$this->assertSame( 'other', Severity::OTHER );
	}
}
