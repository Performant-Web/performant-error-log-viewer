=== Performant Error Log Viewer ===
Contributors: performantweb
Tags: error log, debug log, debug, php errors, troubleshooting
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Read your PHP error log in wp-admin, grouped by message and plugin, newest first. Reads only the end of the file, so it never slows a failing site.

== Description ==

A page shows a white screen or "critical error", or a feature quietly fails. WordPress hides PHP errors by default, and the log, if there is one, is a text file on the server that can be gigabytes long. This plugin helps you find which plugin is causing errors without FTP.

It finds the log PHP writes to (your debug.log, WP_DEBUG_LOG or the host's error_log) and shows the end of it, newest first.

No log yet? Press Start logging: the plugin writes one small must-use file that sends PHP errors to its own log in a private folder under uploads, capped at 10 MB with one older file kept. Stop logging removes the file. It never edits wp-config.php.

You can:

* See errors grouped by message, or by plugin, theme or core.
* For an error inside WordPress core, see which plugin, theme or must-use plugin called into core, read from the error's stack trace.
* Filter by severity and source, and search the text.
* See the lines that switch logging on or off, and whether each is active.
* Check, when you ask, whether the log is public.
* Clear the log after a confirmation.
* Copy a support block with no email address, IP address, URL or username.

Find it under Tools → Error Log. On multisite, super administrators find it under Network Admin → Settings → Error Log.

What it never does:

* It reads only the end of the file, never the whole log.
* It never edits wp-config.php.
* It sends no log text anywhere.
* It loads nothing on the front end of your site.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it.
3. Open Tools → Error Log (on multisite, Network Admin → Settings → Error Log).

== Frequently Asked Questions ==

= Where is my error log? =

The screen says which file it reads: the path in WP_DEBUG_LOG, or the host's PHP error log. Usually it is wp-content/debug.log.

= How do I switch logging on? =

Paste these four lines above the "stop editing" line of wp-config.php:

`define( 'WP_DEBUG', true );`
`define( 'WP_DEBUG_LOG', true );`
`define( 'WP_DEBUG_DISPLAY', false );`
`@ini_set( 'display_errors', 0 );`

This plugin never edits wp-config.php. After you reload, the screen shows whether each line is active. Switch logging off again when you finish troubleshooting.

= Why don't I see a Start logging button? =

Either another log is already active, or the must-use plugins folder is missing or not writable. The screen says which: "Another log is already active, so there is nothing to start." or "The must-use plugins folder (wp-content/mu-plugins) does not exist or is not writable, so use the lines above." In the second case, paste the four lines above into wp-config.php instead.

= What does "Logging did not start on this host" mean? =

Your host ignores the setting from a must-use file, so the screen shows "Logging did not start on this host." and "Your host ignores the setting from a must-use file. Use the lines above instead." Paste the four lines above into wp-config.php.

= Which errors are missing from the plugin's own log? =

"Errors that happen before must-use plugins load are not written to this log." Those errors still reach the host's own log, if it has one.

= Is my debug.log public? =

It can be. Press "Check if this log is public". If it is downloadable, the screen warns you and says how to fix it. When it is not, it says "Not downloadable from outside".

= What does "Showing the last 1 MB of …" mean? =

Large logs are never read whole. The screen reads the last 1 MB (you can choose 4 MB) and says how big the file is.

= What does "No errors logged yet" mean? =

The log is empty or has no errors in it.

= What does "Could not read the log" mean? =

The file exists but PHP cannot read it. The screen gives the reason and a fix.

= What does "Format not recognised, showing raw lines" mean? =

The lines are not in PHP's usual format, so they are shown as they are, without grouping.

= Why does it say WordPress core when a plugin caused it? =

The source stays "WordPress core", because that is where the error happened. When a plugin, theme or must-use plugin called into core, a "Called from: …" line under the source names the first one in the trace. If the trace is longer than the part the screen keeps, the line says "Caller not found in the first 200 trace lines" instead. The caller is who called into core, not proof that the caller is at fault.

= Does it work on multisite? =

Yes. Only super administrators can see the log, from Network Admin → Settings → Error Log.

= What happens when I delete the plugin? =

Deleting the plugin removes its own log folder and its must-use file. It never touches the host's log, such as debug.log or the host's error_log, and it never edits wp-config.php.

== Privacy ==

This plugin has no tracking and no telemetry. Log text is never stored, copied or sent anywhere. It stores only the result of the public check (an option) and each administrator's read-size choice (user meta). Both are removed when you uninstall the plugin.

== External services ==

When you press "Check if this log is public", the plugin requests the log's URL on your own site, to see whether it can be downloaded. This happens only when you press the button. The request carries no log text and no data. The plugin makes no other outside request.

== Changelog ==

= 0.3.0 =
* Added: Start logging and Stop logging through the plugin's own removable must-use file (no wp-config.php edit).

= 0.1.0 =
* First release.
* Read the end of your PHP error log in wp-admin, under Tools → Error Log (on multisite, Network Admin → Settings → Error Log). Only the last 1 MB is read, or 4 MB if you choose it.
* Errors are grouped by message, with a count and the first and last time each was seen, newest first.
* Each error shows its source: a plugin, a theme, a must-use plugin or WordPress core.
* For an error inside WordPress core, a "Called from" line names the plugin, theme or must-use plugin that called into core, read from the stack trace.
* Filter by severity and by source, search the text, and see the errors totalled by plugin.
* The setup panel shows which file is being read and the four lines that switch logging on or off, each marked active or not active. The plugin never edits wp-config.php.
* "Check if this log is public" tells you whether anyone can download the log, and shows how to stop them.
* "Clear log" empties the log file after you confirm. The file is emptied, not deleted.
* "Copy for support" makes a text block with no email address, IP address, URL or username.
* Uninstalling removes the plugin's option (on every site of a network) and its user settings. It never removes the log file or wp-config.php.
