<?php
/**
 * Admin\FilterBar caller line and "(via core)" rows (SPEC §8 F11).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\FilterBar;
use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Output\Escaper;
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
	 * Build the groups for a fixture, the same way the screen does.
	 *
	 * @param string $fixture Fixture file.
	 * @return list<array<string,mixed>>
	 */
	private function groups( string $fixture ): array {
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
		return $grouper->group( $parsed['entries'] );
	}

	/**
	 * Render the results part for a fixture.
	 *
	 * @param string $fixture Fixture file.
	 * @param string $view    groups or sources.
	 * @return string
	 */
	private function render( string $fixture, string $view = 'groups' ): string {
		$groups = $this->groups( $fixture );
		$rows   = $groups;
		if ( 'sources' === $view ) {
			$resolver = new SourceResolver(
				array(
					'plugin'    => '/var/www/html/wp-content/plugins',
					'mu-plugin' => '/var/www/html/wp-content/mu-plugins',
					'theme'     => '/var/www/html/wp-content/themes',
					'core'      => '/var/www/html/',
				)
			);
			$rows     = ( new Grouper( new Normaliser( '/var/www/html/' ), $resolver ) )->by_source( $groups );
		}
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

	/**
	 * The HTML of the one table row that shows a group's message.
	 *
	 * @param string $html    The rendered results.
	 * @param string $message The group's raw message.
	 * @return string
	 */
	private function row_for( string $html, string $message ): string {
		$needle = Escaper::html( $message );
		foreach ( explode( '</tr>', $html ) as $row ) {
			if ( str_contains( $row, $needle ) ) {
				return $row;
			}
		}
		$this->fail( 'No row shows the group: ' . $message );
	}

	public function test_caller_lines() {
		$html = $this->render( 'trace-core-fatal.log' );
		$this->assertStringContainsString( 'WordPress core', $html );
		$this->assertStringContainsString( 'Called from: Theme: twentyx, and 1 other caller', $html );
		$this->assertStringContainsString( 'Caller not found in the first 200 trace lines', $html );
		// The wp_unslash group: newest caller is the theme, the plugin is the other one.
		$this->assertSame( 1, substr_count( $html, 'Caller not found' ) );
		$this->assertStringContainsString( 'Called from: Must-use: site-tweaks.php', $html );
		$this->assertSame( 0, preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $html ) );
	}

	/**
	 * Each group's row says "Called from" exactly when its caller is found, and
	 * "Caller not found" exactly when it is cut; none and not-core rows say neither.
	 */
	public function test_each_group_row_matches_its_caller_state() {
		$groups = $this->groups( 'trace-core-fatal.log' );
		$html   = $this->render( 'trace-core-fatal.log' );
		$found  = 0;
		foreach ( $groups as $group ) {
			$row   = $this->row_for( $html, $group['message'] );
			$state = $group['caller']['state'];
			if ( 'found' === $state ) {
				++$found;
				$this->assertStringContainsString( 'Called from: ', $row, $group['message'] );
				$this->assertStringNotContainsString( 'Caller not found', $row, $group['message'] );
				continue;
			}
			$this->assertStringNotContainsString( 'Called from', $row, $state . ': ' . $group['message'] );
			if ( 'cut' === $state ) {
				$this->assertStringContainsString( 'Caller not found in the first 200 trace lines', $row, $group['message'] );
			} else {
				$this->assertStringNotContainsString( 'Caller not found', $row, $state . ': ' . $group['message'] );
			}
		}
		$this->assertGreaterThan( 0, $found );
		$this->assertSame( $found, substr_count( $html, 'Called from:' ) );
	}

	/**
	 * The plugin-first group (a `run failed` exception from acme-seo) gets no caller line.
	 */
	public function test_plugin_first_group_has_no_called_from() {
		$html    = $this->render( 'trace-core-fatal.log' );
		$message = '';
		foreach ( $this->groups( 'trace-core-fatal.log' ) as $group ) {
			if ( str_contains( $group['message'], 'run failed' ) ) {
				$message = $group['message'];
			}
		}
		$this->assertNotSame( '', $message, 'The fixture has the run failed group.' );
		$row = $this->row_for( $html, $message );
		$this->assertStringContainsString( 'acme-seo', $row );
		$this->assertStringNotContainsString( 'Called from', $row );
		$this->assertStringNotContainsString( 'Caller not found', $row );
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
