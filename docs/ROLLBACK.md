# Rolling back Performant Error Log Viewer

Version 0.1.0 is the first release, so there is no earlier version to return to. To take the plugin off a site, deactivate it, then delete it. To go back to an earlier zip of this plugin (if you have one), upload it from Plugins → Add New → Upload Plugin and choose "Replace current with uploaded".

## What deactivating does

Deactivating stops the Error Log screen and its "Check if this log is public" button. It changes nothing else:

- no file is written or deleted, and the log file is not touched;
- no option, user setting, database table or scheduled event is added or removed.

The plugin registers no activation or deactivation hook, and it uses no scheduled event or transient. (Checked: `performant-error-log-viewer.php` and `src/`.)

## What deleting leaves behind, and what it removes

Deleting the plugin runs `uninstall.php`. It removes exactly two things:

- the option `perferrlog_public_check` (the result of the last public check), on every site of a network;
- the user setting `perferrlog_window` (each administrator's 1 MB or 4 MB read size), for every user.

The plugin creates no database table and no file of its own.

It never removes the log file (`wp-content/debug.log`, or the host's PHP error log) or `wp-config.php`. If you pressed "Clear log", the emptied contents cannot be recovered.

## Steps

1. Deactivate the plugin on the Plugins screen. (On multisite, use Network Admin → Plugins.)
2. Delete it. This removes the two items above.
3. To use an earlier zip instead, upload it as described above. Options are read with defaults, so an earlier version starts cleanly with nothing to migrate.

The plugin never edits `wp-config.php`. If you switched logging on with lines you pasted there, remove those lines yourself when you no longer need them.
