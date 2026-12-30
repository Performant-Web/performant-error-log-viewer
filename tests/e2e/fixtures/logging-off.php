<?php
/**
 * Test-only must-use plugin: makes the site look like one with no error log (error_log empty), so the
 * own-log spec can start the own log on the dev stack, which turns WP_DEBUG_LOG on (compose.yaml).
 * Copied into the tests site's wp-content/mu-plugins by tests/e2e/own-log.spec.ts and removed after.
 * It empties only WordPress's own debug.log setting, so the own log's file, which sets another path, wins.
 * It never edits wp-config.php (SPEC §6.3).
 *
 * @package Performant\ErrorLogViewer
 */

// WP-CLI sets error_log after the must-use files load, so this runs again on plugins_loaded.
$perferrlog_off = static function () {
	if ( ini_get( 'error_log' ) === WP_CONTENT_DIR . '/debug.log' ) {
		// phpcs:ignore WordPress.PHP.IniSet.Risky -- Test fixture.
		ini_set( 'error_log', '' );
	}
};
$perferrlog_off();
add_action( 'plugins_loaded', $perferrlog_off, 1 );
