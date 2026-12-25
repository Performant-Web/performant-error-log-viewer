<?php
/**
 * Activating and deactivating writes nothing (SPEC §14).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use WP_UnitTestCase;

/**
 * Covers the lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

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
