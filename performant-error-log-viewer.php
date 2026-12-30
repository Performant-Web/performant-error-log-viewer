<?php
/**
 * Plugin Name:       Performant Error Log Viewer
 * Description:       Read your site's PHP error log in wp-admin: errors grouped by message and by plugin, newest first. Reads only the end of the file, so it never adds to a failing site.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-error-log-viewer
 *
 * @package Performant\ErrorLogViewer
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFERRLOG_VERSION', '0.1.0' );
define( 'PERFERRLOG_FILE', __FILE__ );
define( 'PERFERRLOG_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ErrorLogViewer\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ErrorLogViewer\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ErrorLogViewer\Autoloader::register( __DIR__ . '/src' );

// Deactivating stops our own log (SPEC §14). Registered only where a deactivation can happen: the admin
// screen or WP-CLI, never a front-end, login or REST request (SPEC §6.8).
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	register_deactivation_hook( PERFERRLOG_FILE, array( Performant\ErrorLogViewer\Setup\OwnLog::class, 'on_deactivate' ) );
}

// Nothing of ours runs on the front end, login or REST requests (SPEC §6.8, §10).
if ( is_admin() ) {
	add_action( 'plugins_loaded', array( Performant\ErrorLogViewer\Plugin::class, 'boot' ) );
}
