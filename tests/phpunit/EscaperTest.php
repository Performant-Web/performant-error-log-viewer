<?php
/**
 * Output\Escaper tests (SPEC §6.2, §8 F1, F2, §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Output\Escaper;
use Performant\ErrorLogViewer\Support\Redactor;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers cleaning (UTF-8, control characters, 8 KB cap) and HTML escaping of log text.
 */
class EscaperTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Every non-empty line of hostile.log, as the screen would receive it.
	 *
	 * @return list<string>
	 */
	private function hostile_lines(): array {
		$lines = explode( "\n", (string) file_get_contents( LogFixtures::copy( 'hostile.log' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return array_values( array_filter( $lines, static fn( string $line ): bool => '' !== $line ) );
	}

	public function test_html_output_of_hostile_lines_has_no_raw_markup(): void {
		foreach ( $this->hostile_lines() as $line ) {
			$out = Escaper::html( $line );
			$this->assertStringNotContainsString( '<', $out );
			$this->assertStringNotContainsString( '>', $out );
			$this->assertStringNotContainsString( '"', $out );
			$this->assertTrue( mb_check_encoding( $out, 'UTF-8' ) );
		}
	}

	public function test_script_tag_is_shown_as_text(): void {
		$this->assertSame( '&lt;script&gt;alert(1)&lt;/script&gt;', Escaper::html( '<script>alert(1)</script>' ) );
	}

	public function test_no_control_bytes_survive(): void {
		$out = Escaper::html( "a\x00b\x08c\x0bd\x1fe\x7ff" );
		$this->assertDoesNotMatchRegularExpression( '/[\x00-\x08\x0B-\x1F\x7F]/', $out );
	}

	public function test_ansi_escape_becomes_replacement_character(): void {
		$this->assertSame( "\u{FFFD}[31m", Escaper::clean( "\x1b[31m" ) );
	}

	public function test_invalid_utf8_becomes_replacement_character(): void {
		$this->assertSame( "\u{FFFD}(", Escaper::clean( "\xC3\x28" ) );
	}

	public function test_c1_control_characters_are_replaced(): void {
		$this->assertSame( "a\u{FFFD}b", Escaper::clean( "a\u{0085}b" ) );
	}

	public function test_tab_and_newline_are_kept(): void {
		$this->assertSame( "a\tb\nc", Escaper::clean( "a\tb\nc" ) );
	}

	public function test_carriage_return_is_replaced(): void {
		$this->assertSame( "a\u{FFFD}b", Escaper::clean( "a\rb" ) );
	}

	public function test_text_is_not_trimmed_and_empty_stays_empty(): void {
		$this->assertSame( ' x ', Escaper::clean( ' x ' ) );
		$this->assertSame( '', Escaper::clean( '' ) );
		$this->assertSame( '', Escaper::html( '' ) );
	}

	public function test_three_megabyte_line_is_cut_to_the_cap(): void {
		$path  = LogFixtures::hostile();
		$lines = array_filter( explode( "\n", (string) file_get_contents( $path ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$line  = (string) end( $lines );
		$this->assertGreaterThan( 3 * 1024 * 1024, strlen( $line ) );

		$out = Escaper::clean( $line );
		$this->assertLessThanOrEqual( Escaper::CAP + strlen( ' (cut)' ), strlen( $out ) );
		$this->assertStringEndsWith( ' (cut)', $out );
		$this->assertTrue( Escaper::was_cut( $line ) );
	}

	public function test_cut_does_not_split_a_multibyte_character(): void {
		// Each euro sign is 3 bytes; 8,192 is not a multiple of 3.
		$out = Escaper::clean( str_repeat( "\u{20AC}", 3000 ) );
		$this->assertSame( str_repeat( "\u{20AC}", 2730 ) . ' (cut)', $out );
		$this->assertTrue( mb_check_encoding( $out, 'UTF-8' ) );
	}

	public function test_line_of_exactly_the_cap_is_not_cut(): void {
		$line = str_repeat( 'a', Escaper::CAP );
		$this->assertSame( $line, Escaper::clean( $line ) );
		$this->assertFalse( Escaper::was_cut( $line ) );
	}

	public function test_textarea_escapes_closing_tag(): void {
		$out = Escaper::textarea( '</textarea>' );
		$this->assertStringNotContainsString( '</textarea>', $out );
		$this->assertStringContainsString( '&lt;/textarea&gt;', $out );
	}

	public function test_caller_label_in_the_support_block_has_no_raw_markup_or_control_bytes(): void {
		$redactor = new Redactor( '/var/www/html/', array() );
		$groups   = array(
			array(
				'severity'      => 'error',
				'source'        => array(
					'type' => 'core',
					'slug' => 'wordpress',
					'key'  => 'core',
				),
				'count'         => 1,
				'last_seen'     => '2026-01-01 10:00:00',
				'message'       => 'Uncaught TypeError',
				'caller'        => array(
					'state'  => 'found',
					'source' => array(
						'type' => 'plugin',
						'slug' => "<script>alert(1)</script>\x07\x1b",
						'key'  => 'plugin:x',
					),
				),
				'other_callers' => 0,
			),
		);
		$out      = Escaper::textarea( $redactor->groups_block( $groups ) );
		$this->assertStringNotContainsString( '<', $out );
		$this->assertDoesNotMatchRegularExpression( '/[\x00-\x08\x0B-\x1F\x7F]/', $out );
	}
}
