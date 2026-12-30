<?php
/**
 * Uninstall. Removes the public-check option (on every site of a network), the window choice user meta, and our
 * own log's must-use file, folder and option. Never the host's log file or wp-config.php (SPEC §14).
 *
 * @package Performant\ErrorLogViewer
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the plugin's option on one site.
 */
function perferrlog_uninstall_site_option(): void {
	delete_option( 'perferrlog_public_check' );
}

if ( is_multisite() ) {
	// Every site, not just the current one: the option lives in each site's own table.
	$perferrlog_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $perferrlog_site_ids as $perferrlog_site_id ) {
		switch_to_blog( $perferrlog_site_id );
		perferrlog_uninstall_site_option();
		restore_current_blog();
	}
} else {
	perferrlog_uninstall_site_option();
}

// The usermeta table is shared across a network, so one call covers every user.
delete_metadata( 'user', 0, 'perferrlog_window', '', true );

// Our own log (F12, SPEC §14): its must-use file, its folder and its option. Only on PHP 8.0+, the floor the
// plugin starts on; below it the own log could never have been started, so there is nothing to remove.
if ( version_compare( PHP_VERSION, '8.0', '>=' ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
	Performant\ErrorLogViewer\Autoloader::register( __DIR__ . '/src' );
	Performant\ErrorLogViewer\Setup\OwnLog::remove_all();
}
