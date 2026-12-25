<?php
/**
 * Setup\PublicCheck tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Setup\PublicCheck;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers the public-download check.
 */
class PublicCheckTest extends WP_UnitTestCase {

	/**
	 * Recorded requests.
	 *
	 * @var array<int,array{0:string,1:array<string,mixed>}>
	 */
	private array $requests = array();

	/**
	 * Stub the HTTP layer.
	 *
	 * @param mixed $answer Response array or WP_Error.
	 */
	private function stub( $answer ): void {
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				$this->requests[] = array( $url, $args );
				return $answer;
			},
			10,
			3
		);
	}

	/**
	 * Build a response.
	 *
	 * @param int    $code Code.
	 * @param string $body Body.
	 * @return array<string,mixed>
	 */
	private function response( int $code, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
		);
	}

	/**
	 * A location inside the web root.
	 *
	 * @return array<string,string>
	 */
	private function inside(): array {
		return array( 'path' => ABSPATH . 'wp-content/debug.log' );
	}

	public function test_log_like_200_is_public(): void {
		$log = (string) file_get_contents( LogFixtures::copy( 'small.log' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->stub( $this->response( 200, substr( $log, 0, 4096 ) ) );
		$this->assertSame( 'public', PublicCheck::run( $this->inside() )['state'] );
	}

	public function test_html_200_is_not_public(): void {
		$this->stub( $this->response( 200, '<html>Not found</html>' ) );
		$this->assertSame( 'not_public', PublicCheck::run( $this->inside() )['state'] );
	}

	public function test_refusals_are_not_public(): void {
		foreach ( array( 403, 404, 302 ) as $code ) {
			$this->stub( $this->response( $code, '' ) );
			$this->assertSame( 'not_public', PublicCheck::run( $this->inside() )['state'], (string) $code );
			remove_all_filters( 'pre_http_request' );
		}
	}

	public function test_wp_error_is_error(): void {
		$this->stub( new WP_Error( 'x', 'boom' ) );
		$r = PublicCheck::run( $this->inside() );
		$this->assertSame( 'error', $r['state'] );
		$this->assertSame( 'boom', $r['message'] );
	}

	public function test_outside_makes_no_request(): void {
		$this->stub( $this->response( 200, '' ) );
		$r = PublicCheck::run( array( 'path' => LogFixtures::copy( 'small.log' ) ) );
		$this->assertSame( 'outside', $r['state'] );
		$this->assertCount( 0, $this->requests );
		$this->assertFalse( get_option( PublicCheck::OPTION ) );
	}

	public function test_request_shape(): void {
		$this->stub( $this->response( 404, '' ) );
		PublicCheck::run( $this->inside() );
		$this->assertCount( 1, $this->requests );
		list( $url, $args ) = $this->requests[0];
		$this->assertSame( 'GET', $args['method'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 4096, $args['limit_response_size'] );
		$this->assertEmpty( $args['body'] );
		$this->assertStringNotContainsString( '?', $url );
	}

	public function test_url_for(): void {
		$this->assertSame( 'https://e.test/wp-content/my%20logs/debug.log', PublicCheck::url_for( 'C:\\www\\wp-content\\my logs\\debug.log', 'C:\\www\\', 'https://e.test' ) );
		$this->assertSame( '', PublicCheck::url_for( '/var/www/html-old/debug.log', '/var/www/html/', 'https://e.test' ) );
	}

	public function test_stored_for_a_day(): void {
		$this->stub( $this->response( 404, '' ) );
		$r = PublicCheck::run( $this->inside() );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", PublicCheck::OPTION ) );
		$this->assertContains( $autoload, array( 'no', 'off' ) );
		$this->assertNotNull( PublicCheck::last( $r['time'] + DAY_IN_SECONDS - 1 ) );
		$this->assertNull( PublicCheck::last( $r['time'] + DAY_IN_SECONDS + 1 ) );
	}

	public function test_fix_lines(): void {
		$f = PublicCheck::fix_lines( '/var/www/html/wp-content/debug.log' );
		$this->assertSame( "define( 'WP_DEBUG_LOG', '/path/above/the/web/root/debug.log' );", $f['move'] );
		$this->assertStringContainsString( '<Files "debug.log">', $f['apache'] );
		$this->assertStringContainsString( 'debug\.log$', $f['nginx'] );
	}
}
