<?php
/**
 * Log\Locator tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Log\Locator;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the locator.
 */
class LocatorTest extends WP_UnitTestCase {

	/**
	 * The error_log value to restore.
	 *
	 * @var string
	 */
	private string $ini = '';

	public function set_up(): void {
		parent::set_up();
		$this->ini = (string) ini_get( 'error_log' );
	}

	public function tear_down(): void {
		if ( '' === (string) ini_get( 'open_basedir' ) ) { // A restricted process cannot restore it, and ends with the test.
			ini_set( 'error_log', $this->ini ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restoring the test value.
		}
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_constant_true_with_matching_ini() {
		$r = Locator::resolve( true, '/c/debug.log', '/c' );
		$this->assertSame( 'constant_true', $r['source'] );
	}

	public function test_constant_path() {
		$r = Locator::resolve( '/x/my.log', '/x/my.log', '/c' );
		$this->assertSame( 'constant_path', $r['source'] );
		$this->assertSame( '/x/my.log', $r['path'] );
	}

	public function test_host_when_constant_false() {
		$r = Locator::resolve( false, '/var/log/php.log', '/c' );
		$this->assertSame( 'host', $r['source'] );
		$this->assertSame( '/var/log/php.log', $r['path'] );
	}

	public function test_host_when_constant_true_but_ini_differs() {
		$r = Locator::resolve( true, '/var/log/php.log', '/c' );
		$this->assertSame( 'host', $r['source'] );
		$this->assertSame( '/var/log/php.log', $r['path'] );
	}

	public function test_syslog() {
		$r = Locator::resolve( null, 'syslog', '/c' );
		$this->assertSame( 'syslog', $r['source'] );
		$this->assertSame( 'syslog', $r['state'] );
	}

	public function test_empty_is_none() {
		$r = Locator::resolve( null, '', '/c' );
		$this->assertSame( 'none', $r['source'] );
		$this->assertSame( 'not_configured', $r['state'] );
		$this->assertSame( '', $r['path'] );
	}

	public function test_locate_reads_the_running_ini_value() {
		$path = LogFixtures::copy( 'small.log' );
		ini_set( 'error_log', $path ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test.
		$r = Locator::locate();
		$this->assertSame( $path, $r['path'] );
		$this->assertSame( 'ok', $r['state'] );
	}

	public function test_request_path_is_ignored() {
		$path  = LogFixtures::copy( 'small.log' );
		$other = LogFixtures::copy( 'crlf.log' );
		ini_set( 'error_log', $path ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test.
		foreach ( array( 'path', 'file', 'log' ) as $key ) {
			$_GET[ $key ]     = $other;
			$_POST[ $key ]    = $other;
			$_REQUEST[ $key ] = $other;
		}
		$r        = Locator::locate();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$this->assertSame( $path, $r['path'] );
	}

	public function test_missing_file() {
		$r = Locator::resolve( null, LogFixtures::copy( 'small.log' ) . '.nope', '/c' );
		$this->assertSame( 'missing', $r['state'] );
	}

	public function test_unreadable_file() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Running as root: chmod 000 does not block reading.' );
		}
		$path = LogFixtures::copy( 'small.log' );
		chmod( $path, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Test.
		$r = Locator::resolve( null, $path, '/c' );
		$this->assertSame( 'unreadable', $r['state'] );
		$this->assertSame( dirname( $path ), $r['folder'] );
	}

	public function test_directory_is_not_a_file() {
		$r = Locator::resolve( null, get_temp_dir(), '/c' );
		$this->assertSame( 'not_a_file', $r['state'] );
	}

	public function test_symlink_to_readable_file() {
		$path = LogFixtures::copy( 'small.log' );
		$link = $path . '.link';
		symlink( $path, $link );
		$r = Locator::resolve( null, $link, '/c' );
		unlink( $link ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test.
		$this->assertSame( 'ok', $r['state'] );
	}

	/**
	 * A log outside open_basedir is unreadable and raises no warning.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_open_basedir_blocked_path() {
		$path = '/perferrlog-outside/debug.log';
		ini_set( 'open_basedir', get_temp_dir() . PATH_SEPARATOR . ABSPATH . PATH_SEPARATOR . dirname( __DIR__, 2 ) ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test.
		$r = Locator::resolve( null, $path, '/c' );
		$this->assertSame( 'unreadable', $r['state'] );
	}
}
