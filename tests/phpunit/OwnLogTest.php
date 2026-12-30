<?php
/**
 * Setup\OwnLog tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Setup\OwnLog;
use WP_UnitTestCase;

/**
 * Covers writing and removing the must-use file and the log folder.
 */
class OwnLogTest extends WP_UnitTestCase {

	/**
	 * Whether this test made the mu-plugins folder.
	 *
	 * @var bool
	 */
	private $made_mu_dir = false;

	public function set_up(): void {
		parent::set_up();
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) {
			mkdir( WPMU_PLUGIN_DIR, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			$this->made_mu_dir = true;
		}
	}

	public function tear_down(): void {
		OwnLog::remove_all();
		$mu = WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;
		if ( is_file( $mu ) ) {
			unlink( $mu ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( $this->made_mu_dir ) {
			rmdir( WPMU_PLUGIN_DIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		remove_all_filters( 'upload_dir' );
		parent::tear_down();
	}

	/**
	 * Every file and folder under WP_CONTENT_DIR, relative.
	 *
	 * @return string[]
	 */
	private function snapshot(): array {
		$out = array();
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( WP_CONTENT_DIR, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $item ) {
			$out[] = substr( $item->getPathname(), strlen( WP_CONTENT_DIR ) );
		}
		// Folders with no file in them are invisible to the file iterator; list those too.
		$dirs = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( WP_CONTENT_DIR, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $dirs as $item ) {
			if ( $item->isDir() ) {
				$out[] = substr( $item->getPathname(), strlen( WP_CONTENT_DIR ) ) . '/';
			}
		}
		sort( $out );
		return $out;
	}

	private function mu_contents(): string {
		return (string) file_get_contents( $this->mu_path() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Save the option the way OwnLog reads it.
	 *
	 * @param array<string,string> $value The option.
	 */
	private function set_option( array $value ): void {
		if ( is_multisite() ) {
			update_site_option( OwnLog::OPTION, $value );
		} else {
			update_option( OwnLog::OPTION, $value );
		}
	}

	private function mu_path(): string {
		return WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;
	}

	public function test_start_writes_only_our_file_and_folder() {
		$before = $this->snapshot();
		$r      = OwnLog::start();
		$this->assertTrue( $r['ok'], $r['message'] );
		$state = OwnLog::get();
		$this->assertSame( 'pending', $state['state'] );
		$this->assertMatchesRegularExpression( '/^perferrlog-[a-z0-9]{12}$/', $state['folder'] );
		$this->assertMatchesRegularExpression( '/^perferrlog-[a-z0-9]{12}\.log$/', $state['file'] );
		$this->assertSame( 32, strlen( $state['token'] ) );

		$new = array_values( array_diff( $this->snapshot(), $before ) );
		$rel = substr( OwnLog::log_path( $state ), strlen( WP_CONTENT_DIR ) );
		$dir = dirname( $rel );
		$this->assertEqualsCanonicalizing(
			array(
				substr( $this->mu_path(), strlen( WP_CONTENT_DIR ) ),
				$dir . '/',
				$dir . '/index.php',
				$dir . '/.htaccess',
				$rel,
			),
			$new
		);
		$this->assertSame( 0, filesize( OwnLog::log_path( $state ) ) );
		$this->assertTrue( OwnLog::is_ours() );
	}

	public function test_file_contents_are_minimal_and_parse() {
		OwnLog::start();
		$state = OwnLog::get();
		$text  = $this->mu_contents();
		$this->assertStringContainsString( '// perferrlog-own-log token: ' . $state['token'], $text );
		$this->assertStringContainsString( "ini_set( 'log_errors', '1' );", $text );
		$this->assertStringContainsString( "ini_set( 'error_log', '" . OwnLog::log_path( $state ) . "' );", $text );
		foreach ( array( 'add_action', 'add_filter', 'require', 'include' ) as $word ) {
			$this->assertStringNotContainsString( $word, $text );
		}
		$out = array();
		$rc  = 0;
		exec( 'php -l ' . escapeshellarg( $this->mu_path() ) . ' 2>&1', $out, $rc ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		$this->assertSame( 0, $rc, implode( "\n", $out ) );
	}

	public function test_unwritable_uploads_fails_and_leaves_nothing() {
		add_filter(
			'upload_dir',
			static function ( $dirs ) {
				$dirs['basedir'] = WP_CONTENT_DIR . '/perferrlog-no-such-folder/uploads';
				return $dirs;
			}
		);
		$before = $this->snapshot();
		$r      = OwnLog::start();
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'Could not create the log folder.', $r['message'] );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertNull( OwnLog::get() );
	}

	public function test_can_start_refuses_when_logging_is_on_or_mu_dir_unusable() {
		$this->assertTrue( OwnLog::can_start( array( 'logging_on' => false ) )['ok'] );
		$on = OwnLog::can_start( array( 'logging_on' => true ) );
		$this->assertFalse( $on['ok'] );
		$this->assertNotSame( '', $on['reason'] );
		$bad = OwnLog::can_start( array(), WP_CONTENT_DIR . '/perferrlog-missing-mu' );
		$this->assertFalse( $bad['ok'] );
		$this->assertNotSame( '', $bad['reason'] );
	}

	/**
	 * Foreign files of our name: no marker, or a wrong token.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function foreign_files(): array {
		return array(
			'no marker'   => array( "<?php\n// somebody else's file\n" ),
			'wrong token' => array( "<?php\n// perferrlog-own-log token: wrongtoken123\n" ),
		);
	}

	/**
	 * A foreign file of our name is left byte-identical.
	 *
	 * @dataProvider foreign_files
	 * @param string $body File contents.
	 */
	public function test_a_foreign_file_is_never_touched( string $body ) {
		file_put_contents( $this->mu_path(), $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$r = OwnLog::start();
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'A file named perferrlog-own-log.php is already in the must-use plugins folder.', $r['message'] );
		$this->assertNull( OwnLog::get() );

		// With an option of our own, the token still does not match.
		$this->set_option(
			array(
				'folder' => 'perferrlog-abcdefghijkl',
				'file'   => 'perferrlog-abcdefghijkl.log',
				'token'  => 'othertoken',
				'state'  => 'on',
			)
		);
		$this->assertFalse( OwnLog::is_ours() );
		OwnLog::stop();
		OwnLog::verify( 'elsewhere' );
		OwnLog::remove_all();
		$this->assertSame( $body, $this->mu_contents() );
	}

	public function test_verify_with_matching_path_sets_on() {
		OwnLog::start();
		$this->assertSame( 'on', OwnLog::verify( OwnLog::log_path( OwnLog::get() ) ) );
		$this->assertSame( 'on', OwnLog::get()['state'] );
		$this->assertFileExists( $this->mu_path() );
	}

	public function test_verify_with_another_path_removes_our_file() {
		OwnLog::start();
		$this->assertSame( 'did_not_start', OwnLog::verify( '/somewhere/else.log' ) );
		$this->assertSame( 'off', OwnLog::get()['state'] );
		$this->assertFileDoesNotExist( $this->mu_path() );
	}

	public function test_stop_removes_only_the_must_use_file() {
		OwnLog::start();
		$path = OwnLog::log_path( OwnLog::get() );
		$r    = OwnLog::stop();
		$this->assertTrue( $r['ok'] );
		$this->assertFileDoesNotExist( $this->mu_path() );
		$this->assertFileExists( $path );
		$this->assertDirectoryExists( dirname( $path ) );
		$this->assertSame( 'off', OwnLog::get()['state'] );
	}

	public function test_remove_all_removes_folder_file_and_option() {
		OwnLog::start();
		$dir = dirname( OwnLog::log_path( OwnLog::get() ) );
		OwnLog::remove_all();
		$this->assertFileDoesNotExist( $this->mu_path() );
		$this->assertDirectoryDoesNotExist( $dir );
		$this->assertNull( OwnLog::get() );
	}

	public function test_remove_all_ignores_a_folder_name_that_is_not_ours() {
		$other = WP_CONTENT_DIR . '/perferrlog-keepme';
		mkdir( $other ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		$value = array(
			'folder' => '../../perferrlog-keepme',
			'file'   => 'x.log',
			'token'  => 't',
			'state'  => 'on',
		);
		$this->set_option( $value );
		OwnLog::remove_all();
		$this->assertDirectoryExists( $other );
		rmdir( $other ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
