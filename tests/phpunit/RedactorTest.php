<?php
/**
 * Support\Redactor tests (SPEC §8 F9, §6.10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Support\Redactor;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers redaction and the groups block.
 */
class RedactorTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function groups( array $fixtures ): array {
		$grouper = new Grouper(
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
		$entries = array();
		foreach ( $fixtures as $fixture ) {
			$r       = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( $fixture ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
			$entries = array_merge( $entries, $r['entries'] );
		}
		return $grouper->group( $entries );
	}

	public function test_f9_samples() {
		$r = new Redactor( '/var/www/html/', array() );
		$this->assertSame( '[email]', $r->redact( 'user@example.com' ) );
		$this->assertSame( '[ip]', $r->redact( '203.0.113.7' ) );
		$this->assertSame( '[ip]', $r->redact( '2001:db8::1' ) );
		$this->assertSame( '[url]', $r->redact( 'https://example.com/?key=abc' ) );
		$this->assertSame( 'wp-content/plugins/acme-seo/a.php', $r->redact( '/var/www/html/wp-content/plugins/acme-seo/a.php' ) );
		$this->assertSame( '[path]', $r->redact( '/home/alice/x.php' ) );
		$win = new Redactor( 'C:\\inetpub\\wwwroot\\', array() );
		$this->assertSame( 'wp-includes/x.php', $win->redact( 'C:\\inetpub\\wwwroot\\wp-includes\\x.php' ) );
	}

	public function test_in_a_sentence() {
		$r = new Redactor( '/var/www/html/', array() );
		$this->assertSame(
			'PHP Warning: Undefined array key 1 in wp-includes/x.php on line 3 from [ip] at 10:00:00 mail [email] see [url]',
			$r->redact( 'PHP Warning: Undefined array key 1 in /var/www/html/wp-includes/x.php on line 3 from 203.0.113.7 at 10:00:00 mail a@b.co see http://x.test/a?b=1' )
		);
		$this->assertSame( 'PHP 8.3.1 and 1/2', $r->redact( 'PHP 8.3.1 and 1/2' ) );
	}

	public function test_logins() {
		$r = new Redactor( '/var/www/html/', array( 'jane', 'admin', 'ab' ) );
		$this->assertSame( 'Login failed for [user]', $r->redact( 'Login failed for Jane' ) );
		$this->assertSame( 'wp-admin/includes/file.php', $r->redact( 'wp-admin/includes/file.php' ) );
		$this->assertSame( 'ab [email]', $r->redact( 'ab admin@example.com' ) );
	}

	public function test_groups_block() {
		$r      = new Redactor( '/var/www/html/', array() );
		$groups = $this->groups( array( 'repeat.log', 'paths.log' ) );
		$lines  = explode( "\n", $r->groups_block( $groups ) );
		$this->assertLessThanOrEqual( 20, count( $lines ) );
		$this->assertCount( min( 20, count( $groups ) ), $lines );
		foreach ( $lines as $line ) {
			$this->assertCount( 5, explode( ' | ', $line, 5 ) );
			$this->assertMatchesRegularExpression( '/ \| \d+x \| last seen /', $line );
		}
		$this->assertCount( 1, explode( "\n", $r->groups_block( $groups, 1 ) ) );
	}

	public function test_no_trace_lines() {
		$r    = new Redactor( '/var/www/html/', array() );
		$text = $r->groups_block( $this->groups( array( 'trace-throwable.log' ) ) );
		$this->assertStringNotContainsString( '#0', $text );
		$this->assertStringNotContainsString( 'Stack trace:', $text );
	}

	public function test_empty() {
		$r = new Redactor( '/var/www/html/', array() );
		$this->assertSame( 'No errors in the part of the log read.', $r->groups_block( array() ) );
	}

	public function test_for_site_one_users_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		Redactor::for_site();
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}
}
