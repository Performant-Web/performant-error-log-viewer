<?php
/**
 * Uninstall removes our option and user meta, and nothing else (SPEC §14).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Setup\OwnLog;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers uninstall.php. Each run goes in a separate process: uninstall.php is loaded as WordPress loads it.
 */
class UninstallTest extends WP_UnitTestCase {

	const OPTION = 'perferrlog_public_check';
	const META   = 'perferrlog_window';

	/**
	 * Whether this test made the mu-plugins folder.
	 *
	 * @var bool
	 */
	private $made_mu_dir = false;

	/**
	 * A sibling of our log folder, and a must-use file that is not ours; removed after each test.
	 *
	 * @var string
	 */
	private $sibling = '';

	/**
	 * The must-use file that is not ours, removed after each test.
	 *
	 * @var string
	 */
	private $foreign = '';

	public function tear_down(): void {
		OwnLog::remove_all();
		$ours = WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;
		if ( is_file( $ours ) ) {
			unlink( $ours ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( '' !== $this->foreign && is_file( $this->foreign ) ) {
			unlink( $this->foreign ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( '' !== $this->sibling && is_dir( $this->sibling ) ) {
			foreach ( (array) glob( $this->sibling . '/*' ) as $kept ) {
				unlink( $kept ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			rmdir( $this->sibling ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		if ( $this->made_mu_dir ) {
			rmdir( WPMU_PLUGIN_DIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		parent::tear_down();
	}

	/**
	 * Create the mu-plugins folder if the test environment has none.
	 */
	private function ensure_mu_dir(): void {
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) {
			mkdir( WPMU_PLUGIN_DIR, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			$this->made_mu_dir = true;
		}
	}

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
	 * Seed our option on the current site, and the window meta on two new users.
	 *
	 * @return int[] The ids of the users given the meta.
	 */
	private function seed_current_site(): array {
		update_option( self::OPTION, array( 'checked' => true ), false );
		$user_ids = self::factory()->user->create_many( 2 );
		foreach ( $user_ids as $user_id ) {
			update_user_meta( $user_id, self::META, 4194304 );
		}
		return $user_ids;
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
		$user_ids = $this->seed_current_site();
		$this->assertNotFalse( get_option( self::OPTION ) );
		foreach ( $user_ids as $user_id ) {
			$this->assertTrue( metadata_exists( 'user', $user_id, self::META ) );
		}

		$this->run_uninstall();

		$this->assertFalse( get_option( self::OPTION ) );
		foreach ( $user_ids as $user_id ) {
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
	 * Removes our own log: the must-use file, its folder with the files in it, and the option. A sibling folder
	 * and a must-use file that is not ours stay (SPEC §14).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_removes_our_own_log_and_keeps_its_neighbours() {
		$this->ensure_mu_dir();
		$this->assertTrue( OwnLog::start()['ok'] );
		$folder = dirname( OwnLog::log_path( OwnLog::get() ) );
		$ours   = WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;

		$this->sibling = dirname( $folder ) . '/perferrlog-other';
		if ( ! is_dir( $this->sibling ) ) {
			mkdir( $this->sibling, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		file_put_contents( $this->sibling . '/kept.log', 'kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->foreign = WPMU_PLUGIN_DIR . '/perferrlog-foreign.php';
		file_put_contents( $this->foreign, "<?php // not ours\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$this->run_uninstall();

		$this->assertFalse( get_option( OwnLog::OPTION ) );
		$this->assertFalse( is_file( $ours ) );
		$this->assertFalse( is_dir( $folder ) );
		$this->assertTrue( is_file( $this->sibling . '/kept.log' ) );
		$this->assertTrue( is_file( $this->foreign ) );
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
