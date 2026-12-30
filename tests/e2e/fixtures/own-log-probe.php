<?php
/**
 * Test-only probe (#129, SPEC §15.2): does ini_set( 'error_log' ) from a must-use file take effect on a
 * fresh front-end request? F12's must-use file does the same per request, so this is the same question.
 *
 * tests/e2e/own-log-host.spec.ts copies it into the tests site's mu-plugins and removes it after.
 * It only acts on requests carrying ?perferrlog_probe=warn, so WP-CLI calls in between stay quiet.
 *
 * @package Performant\ErrorLogViewer
 */

// phpcs:ignore WordPress.PHP.IniSet.Risky -- Test fixture: the setting under test.
ini_set( 'log_errors', '1' );
// phpcs:ignore WordPress.PHP.IniSet.Risky -- Test fixture: the setting under test.
ini_set( 'error_log', WP_CONTENT_DIR . '/uploads/perferrlog-own-probe.log' );

if ( isset( $_GET['perferrlog_probe'] ) && 'warn' === $_GET['perferrlog_probe'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$perferrlog_probe_n = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $_GET['n'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	trigger_error( 'perferrlog own-log probe ' . $perferrlog_probe_n, E_USER_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error
}
