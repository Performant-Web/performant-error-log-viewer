=== Performant Error Log Viewer ===
Tags: error log, debug log, debug, php errors, troubleshooting
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Read your site's PHP error log in wp-admin: errors grouped by message and by plugin, newest first. Reads only the end of the file, so it never adds to a failing site.

== Description ==

Performant Error Log Viewer is in development and not yet released.

== Changelog ==

= 0.1.0 =
* In development.
* Uninstall removes the plugin's option (on every site of a network) and its user settings. It never removes the log file or wp-config.php.
* Filter bar on the Error Log screen: severity, source, search, a "By plugin" view and a 1 MB or 4 MB read size, with page links that keep the filter.
