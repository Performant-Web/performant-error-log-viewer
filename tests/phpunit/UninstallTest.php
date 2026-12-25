<?php
/**
 * Uninstall removes our option and user meta, and nothing else (SPEC §14).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers uninstall.php. Each run goes in a separate process: uninstall.php is loaded as WordPress loads it.
 */
class UninstallTest extends WP_UnitTestCase {

	const OPTION = 'perferrlog_public_check';
	const META   = 'perferrlog_window';

	/**
	 * Hash of a file, or null when it is absent.
	 *
	 * @param string $path File path.
	 * @return string|null
	 */
	private function hash_of( string $path ): ?string {
		return is_file( $path ) ? md5_file( $path ) : null;
	}

	/**
	 * Run uninstall.php as WordPress does.
	 */
	private function run_uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-error-log-viewer/performant-error-log-viewer.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant name.
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	/**
	 * Seed our option and user meta on the current site.
	 */
	private function seed_current_site(): void {
		update_option( self::OPTION, array( 'checked' => true ), false );
		foreach ( self::users() as $user_id ) {
			update_user_meta( $user_id, self::META, 4194304 );
		}
	}

	/**
	 * Two users who have chosen a window.
	 *
	 * @return int[]
	 */
	private static function users(): array {
		return array(
			wp_create_user( 'perferrlog_one', 'password-one-1', 'one@example.test' ),
			wp_create_user( 'perferrlog_two', 'password-two-2', 'two@example.test' ),
		);
	}

	/**
	 * Removes our option and the window meta on a single site.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_removes_option_and_user_meta_on_a_single_site() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site case; the multisite run covers the network.' );
		}
		$this->seed_current_site();
		$this->assertNotFalse( get_option( self::OPTION ) );

		$this->run_uninstall();

		$this->assertFalse( get_option( self::OPTION ) );
		foreach ( self::users() as $user_id ) {
			$this->assertFalse( metadata_exists( 'user', $user_id, self::META ) );
		}
	}

	/**
	 * Removes the option from every site of a network.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_removes_option_on_every_site_of_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs the multisite run.' );
		}
		$second = self::factory()->blog->create();
		$this->seed_current_site();
		switch_to_blog( $second );
		update_option( self::OPTION, array( 'checked' => true ), false );
		restore_current_blog();

		$this->run_uninstall();

		$this->assertFalse( get_option( self::OPTION ) );
		switch_to_blog( $second );
		$this->assertFalse( get_option( self::OPTION ) );
		restore_current_blog();
	}

	/**
	 * The log file and wp-config.php keep their size and hash.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_leaves_the_log_file_and_wp_config_untouched() {
		$log    = LogFixtures::copy( 'small.log' );
		$config = is_file( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		$before = array( filesize( $log ), md5_file( $log ), $this->hash_of( $config ) );
		$this->seed_current_site();

		$this->run_uninstall();

		$this->assertSame( $before, array( filesize( $log ), md5_file( $log ), $this->hash_of( $config ) ) );
		LogFixtures::cleanup();
	}
}
