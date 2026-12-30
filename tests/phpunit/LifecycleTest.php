<?php
/**
 * Activating and deactivating writes nothing (SPEC §14).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Setup\OwnLog;
use WP_UnitTestCase;

/**
 * Covers the lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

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
		parent::tear_down();
	}

	/**
	 * Deactivating removes our must-use file; the log and its folder stay (SPEC §14).
	 */
	public function test_deactivation_removes_our_must_use_file_and_keeps_the_log() {
		$this->assertTrue( OwnLog::start()['ok'] );
		$log = OwnLog::log_path( OwnLog::get() );
		file_put_contents( $log, "kept\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$mu = WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;
		$this->assertTrue( is_file( $mu ) );

		OwnLog::on_deactivate();

		$this->assertFalse( is_file( $mu ) );
		$this->assertSame( "kept\n", file_get_contents( $log ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertTrue( is_dir( dirname( $log ) ) );
		$this->assertSame( 'off', OwnLog::get()['state'] );
	}

	/**
	 * A must-use file that is not ours is left byte-identical.
	 */
	public function test_deactivation_leaves_a_foreign_must_use_file_alone() {
		$this->assertTrue( OwnLog::start()['ok'] );
		$mu      = WPMU_PLUGIN_DIR . '/' . OwnLog::MU_FILE;
		$foreign = "<?php // someone else's file\n";
		file_put_contents( $mu, $foreign ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		OwnLog::on_deactivate();

		$this->assertSame( $foreign, file_get_contents( $mu ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Names of our options, user meta and transients, and the files in the uploads folder.
	 *
	 * @return array<string,string[]>
	 */
	private function snapshot(): array {
		global $wpdb;
		$like    = $wpdb->esc_like( 'perferrlog_' ) . '%';
		$tlike   = $wpdb->esc_like( '_transient_perferrlog_' ) . '%';
		$uploads = wp_upload_dir();
		return array(
			'options'   => $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s ORDER BY option_name", $like, $tlike ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_meta' => $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'files'     => array_merge( (array) glob( WP_CONTENT_DIR . '/*perferrlog*' ), (array) glob( $uploads['basedir'] . '/*perferrlog*' ) ),
		);
	}

	public function test_activate_and_deactivate_write_nothing() {
		$plugin = plugin_basename( PERFERRLOG_FILE );
		$before = $this->snapshot();

		$result = activate_plugin( $plugin );
		$this->assertNotWPError( $result );
		$this->assertTrue( is_plugin_active( $plugin ) );
		$this->assertSame( $before, $this->snapshot() );

		deactivate_plugins( $plugin );
		$this->assertFalse( is_plugin_active( $plugin ) );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertFalse( has_action( 'activate_' . $plugin ) );
		$this->assertFalse( has_action( 'deactivate_' . $plugin ) );
	}
}
