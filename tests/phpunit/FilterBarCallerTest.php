<?php
/**
 * Admin\FilterBar caller line and "(via core)" rows (SPEC §8 F11).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\FilterBar;
use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Renders FilterBar::print_results() on groups built from fixtures.
 */
class FilterBarCallerTest extends WP_UnitTestCase {

	public function tear_down() {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	/**
	 * Render the results part for a fixture.
	 *
	 * @param string $fixture Fixture file.
	 * @param string $view    groups or sources.
	 * @return string
	 */
	private function render( string $fixture, string $view = 'groups' ): string {
		$resolver = new SourceResolver(
			array(
				'plugin'    => '/var/www/html/wp-content/plugins',
				'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
				'theme'     => '/var/www/html/wp-content/themes',
				'core'      => '/var/www/html/',
			)
		);
		$grouper  = new Grouper( new Normaliser( '/var/www/html/' ), $resolver );
		$parsed   = EntryParser::parse( (string) file_get_contents( LogFixtures::copy( $fixture ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temporary test file.
		$groups   = $grouper->group( $parsed['entries'] );
		$rows     = 'sources' === $view ? $grouper->by_source( $groups ) : $groups;
		ob_start();
		FilterBar::print_results(
			array(
				'args'   => array(
					'severity' => '',
					'source'   => '',
					's'        => '',
					'view'     => $view,
				),
				'page'   => array(
					'rows'     => $rows,
					'total'    => count( $rows ),
					'paged'    => 1,
					'pages'    => 1,
					'filtered' => false,
				),
				'shown'  => array(),
				'window' => 1048576,
				'bytes'  => 1000,
			)
		);
		return (string) ob_get_clean();
	}

	public function test_caller_lines() {
		$html = $this->render( 'trace-core-fatal.log' );
		$this->assertStringContainsString( 'WordPress core', $html );
		$this->assertStringContainsString( 'Called from: Theme: twentyx, and 1 other caller', $html );
		$this->assertStringContainsString( 'Caller not found in the first 200 trace lines', $html );
		// The wp_unslash group: newest caller is the theme, the plugin is the other one.
		$this->assertSame( 1, substr_count( $html, 'Caller not found' ) );
		$this->assertStringContainsString( 'Called from: Must-use: site-tweaks.php', $html );
		$this->assertStringNotContainsString( 'Called from: WordPress', $html );
		$this->assertSame( 0, preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $html ) );
	}

	public function test_hostile_output_is_safe() {
		$html = $this->render( 'hostile.log' );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertSame( 0, preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $html ) );
	}

	public function test_sources_view_says_via_core() {
		$html = $this->render( 'trace-core-fatal.log', 'sources' );
		$this->assertStringContainsString( 'Theme: twentyx (via core)', $html );
	}
}
