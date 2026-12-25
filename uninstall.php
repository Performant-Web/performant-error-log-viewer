<?php
/**
 * Uninstall. Removes the public-check option (on every site of a network) and the window choice user meta,
 * and nothing else: never the log file or wp-config.php (SPEC §14).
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
