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

	/**
	 * One group of the given caller state, built from a core fatal with no trace text in its line.
	 *
	 * @param array<string,mixed> $caller Caller result: state and source.
	 * @param int                 $other  Other callers of the group.
	 */
	private function core_group( array $caller, int $other = 0 ): array {
		$groups = $this->groups( array( 'repeat.log' ) );

		$groups[0]['source']        = array(
			'type' => 'core',
			'slug' => 'wordpress',
			'key'  => 'core',
		);
		$groups[0]['message']       = 'Uncaught TypeError: wp_unslash(): Argument #1 must be of type array';
		$groups[0]['caller']        = $caller;
		$groups[0]['other_callers'] = $other;
		return $groups;
	}

	public function test_group_line_names_the_caller_of_a_core_fatal() {
		$r      = new Redactor( '/var/www/html/', array() );
		$groups = $this->core_group(
			array(
				'state'  => 'found',
				'source' => array(
					'type' => 'plugin',
					'slug' => 'acme-seo',
					'key'  => 'plugin:acme-seo',
				),
			)
		);

		$line = explode( "\n", $r->groups_block( $groups, 1 ) )[0];
		$this->assertStringContainsString( ' | WordPress core, called from Plugin: acme-seo | ', $line );
		$this->assertCount( 5, explode( ' | ', $line, 5 ) );
	}

	public function test_group_line_counts_other_callers() {
		$r      = new Redactor( '/var/www/html/', array() );
		$caller = array(
			'state'  => 'found',
			'source' => array(
				'type' => 'plugin',
				'slug' => 'acme-seo',
				'key'  => 'plugin:acme-seo',
			),
		);

		$one = explode( "\n", $r->groups_block( $this->core_group( $caller, 1 ), 1 ) )[0];
		$two = explode( "\n", $r->groups_block( $this->core_group( $caller, 2 ), 1 ) )[0];
		$this->assertStringContainsString( 'called from Plugin: acme-seo and 1 other | ', $one );
		$this->assertStringContainsString( 'called from Plugin: acme-seo and 2 others | ', $two );
	}

	public function test_caller_label_is_redacted() {
		$r      = new Redactor( '/var/www/html/', array() );
		$groups = $this->core_group(
			array(
				'state'  => 'found',
				'source' => array(
					'type' => 'plugin',
					'slug' => 'user@example.com',
					'key'  => 'plugin:user@example.com',
				),
			)
		);

		$line = explode( "\n", $r->groups_block( $groups, 1 ) )[0];
		$this->assertStringContainsString( 'called from Plugin: [email] | ', $line );
		$this->assertStringNotContainsString( 'example.com', $line );
	}

	public function test_groups_without_a_found_caller_keep_the_v01_line() {
		$r = new Redactor( '/var/www/html/', array() );
		foreach ( array( 'none', 'cut', 'not-core' ) as $state ) {
			$caller = array(
				'state'  => $state,
				'source' => null,
			);
			$line   = explode( "\n", $r->groups_block( $this->core_group( $caller, 1 ), 1 ) )[0];
			$this->assertMatchesRegularExpression( '/ \| WordPress core \| \d+x \| last seen /', $line, $state );
			$this->assertStringNotContainsString( 'called from', $line, $state );
		}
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

	public function test_support_block() {
		$r      = new Redactor( '/var/www/html/', array() );
		$groups = $this->groups( array( 'repeat.log' ) );

		$groups[0]['message'] = 'Mail to user@example.com from 203.0.113.7 and 2001:db8::1 via https://example.com/?key=abc in /var/www/html/wp-content/a.php';

		$site = array(
			'wp'             => '6.8',
			'php'            => '8.2.1',
			'db'             => '8.0.30',
			'server'         => 'nginx/1.25',
			'multisite'      => false,
			'plugin_version' => '0.1.0',
			'window'         => 1048576,
			'theme'          => 'Twenty 1.0',
			'plugins'        => array( 'Foo 1.2' ),
		);

		$read = array(
			'source'     => 'the host',
			'path'       => '/var/www/html/wp-content/debug.log',
			'size'       => 2048,
			'bytes_read' => 2048,
			'entries'    => 5,
			'problems'   => array(),
		);

		$block = $r->support_block( $site, $read, $groups );

		$a = strpos( $block, '### Site' );
		$b = strpos( $block, '### Log' );
		$c = strpos( $block, '### Errors (newest 20 groups)' );
		$this->assertTrue( false !== $a && $a < $b && $b < $c );
		$this->assertStringContainsString( '[email]', $block );
		$this->assertSame( 2, substr_count( $block, '[ip]' ) );
		$this->assertStringContainsString( '[url]', $block );
		$this->assertStringContainsString( 'Path: wp-content/debug.log', $block );
		$this->assertStringContainsString( 'wp-content/a.php', $block );
		$this->assertStringNotContainsString( 'http', $block );
		$this->assertStringNotContainsString( '#0', $block );
		$this->assertLessThanOrEqual( 20, count( explode( "\n", substr( $block, $c ) ) ) - 1 );
	}
}
