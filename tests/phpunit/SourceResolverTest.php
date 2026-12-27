<?php
/**
 * Parse\SourceResolver tests (SPEC §8 F4).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the source of an entry.
 */
class SourceResolverTest extends WP_UnitTestCase {

	public function tear_down(): void {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	private function unix(): SourceResolver {
		return new SourceResolver(
			array(
				'plugin'    => '/var/www/html/wp-content/plugins',
				'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
				'theme'     => '/var/www/html/wp-content/themes',
				'core'      => '/var/www/html/',
			)
		);
	}

	/**
	 * Labels of paths.log entries.
	 *
	 * @param SourceResolver $resolver Resolver under test.
	 * @return list<string>
	 */
	private function labels( SourceResolver $resolver ): array {
		$r = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( 'paths.log' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		return array_map(
			fn( $m ) => SourceResolver::label( $resolver->resolve( $m ) ),
			array_reverse( array_column( $r['entries'], 'message' ) ) // The parser lists newest first; back to file order.
		);
	}

	public function test_paths_fixture() {
		$this->assertSame(
			array( 'Plugin: acme', 'Theme: twentytwentyfive', 'Must-use: loader.php', 'WordPress core', 'WordPress core', 'Unknown', 'Unknown', 'Unknown' ),
			$this->labels( $this->unix() )
		);
	}

	public function test_custom_content_folder() {
		$resolver = new SourceResolver(
			array(
				'plugin'    => '/var/www/assets/plugins',
				'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
				'theme'     => '/var/www/html/wp-content/themes',
				'core'      => '/var/www/html/',
			)
		);
		$labels   = $this->labels( $resolver );
		$this->assertSame( 'Plugin: widget', $labels[5] );
		$this->assertSame( 'WordPress core', $labels[3] );
	}

	public function test_windows_roots() {
		$resolver = new SourceResolver(
			array(
				'plugin'    => 'C:\inetpub\wwwroot\wp-content\plugins',
				'mu-plugin' => 'C:\inetpub\wwwroot\wp-content\mu-plugins',
				'theme'     => 'C:\inetpub\wwwroot\wp-content\themes',
				'core'      => 'c:\inetpub\wwwroot\\',
			)
		);
		$this->assertSame( 'Plugin: acme', $this->labels( $resolver )[6] );
		$this->assertSame(
			'WordPress core',
			SourceResolver::label( $resolver->resolve( 'PHP Warning:  x in C:\inetpub\wwwroot\wp-includes\a.php on line 1' ) )
		);
	}

	public function test_both_message_forms() {
		$resolver = new SourceResolver( array( 'plugin' => '/x/plugins' ) );
		$this->assertSame( 'plugin:acme', $resolver->resolve( 'PHP Warning:  y in /x/plugins/acme/a.php on line 3' )['key'] );
		$this->assertSame( 'plugin:acme', $resolver->resolve( 'PHP Fatal error:  Uncaught Error: y in /x/plugins/acme/a.php:12' )['key'] );
	}

	public function test_core_fatal_with_plugin_in_trace_is_core() {
		$message = "PHP Fatal error:  Uncaught Error: x in /var/www/html/wp-includes/a.php:5\nStack trace:\n#0 /var/www/html/wp-content/plugins/acme/a.php(3): f()";
		$this->assertSame( 'core', $this->unix()->resolve( $message )['key'] );
	}

	public function test_no_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->unix()->resolve( 'PHP Warning:  y in /var/www/html/wp-content/plugins/acme/a.php on line 3' );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_resolve_path() {
		$this->assertSame( 'plugin:acme', $this->unix()->resolve_path( '/var/www/html/wp-content/plugins/acme/a.php' )['key'] );
		$this->assertSame( 'core', $this->unix()->resolve_path( '/var/www/html/wp-includes/a.php' )['key'] );
	}
}
