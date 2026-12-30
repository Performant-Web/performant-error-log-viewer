# SPEC: Performant Error Log Viewer

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-error-log-viewer` (free on WordPress.org: not confirmed, the plugin URL redirected to search when checked 2026-12-25; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | site-health-performance |
| Last updated | 2026-12-28 (F11, who called core, is in v0.1.0) |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-error-log-viewer.md` (figures of 2026-12-25) |
| Prefix | `perferrlog_` (options, hooks); namespace `Performant\ErrorLogViewer`; admin-post actions `perferrlog_*`; no REST route in v0.1 |

## 1. One-liner

Read your site's PHP error log in wp-admin: errors grouped by message and by plugin, newest first. Reads only the end of the file, so it never adds to a failing site.

(150 characters or fewer; the developer counts and trims at readme time.)

## 2. The problem and who has it

A page shows a white screen or "critical error", or a feature quietly fails. WordPress hides PHP errors by default, and the log, if one exists, is a text file on the server that can be gigabytes long. Owners and agencies lose time finding the file, opening it, and working out which plugin wrote each line.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or admin | See what is going wrong and which plugin or theme is behind it, without FTP | Opens fast even on a huge log; the cause is named; the site is never made worse |
| Developer or agency | Triage a client site: group repeats, filter by plugin, copy a safe report for support | Group counts are right; stack traces stay with their error; nothing sensitive leaks |

## 3. Evidence: the pains we fix

Read 2026-12-25. The 1 and 2 star counts come from each plugin's wordpress.org page; review text is quoted without names.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "I had to disable this plugin manually to get my site back online" | [Error Log Monitor reviews](https://wordpress.org/support/plugin/error-log-monitor/reviews/) | Hooks only in wp-admin (§9, §10); writes nothing up to v0.2; from v0.3 the only code outside wp-admin is the own-log must-use file (§6.8), present only while the owner has started it; any failure while reading shows a message on our screen and stops (F8) |
| P2 | "crashed my server" | same | Reads only the end of the file with a fixed read size; never loads the whole file (F2, §6.1) |
| P3 | "Gatekeeps disabling their plugin"; "Requires opt-in for permissions" | same | Ordinary deactivate and delete; no account, no opt-in, no permission prompt; up to v0.2 nothing is left behind to clean up; from v0.3 deactivate removes our must-use file and delete removes our log folder too (§14) |
| P4 | The handbook route to a log is editing `wp-config.php`, which non-developers avoid | [Debugging in WordPress](https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/) | Shows the exact lines to paste and checks that they are active (F3); never edits the file (§6.3) |
| P5 | One long file with the same error repeated thousands of times, plugin unknown | Our reading of the log format; no review found asking for it. Not shown demand | Group by message and by plugin or theme from the path (F4) |
| P6 | The default `debug.log` is a public URL on many sites | [Debugging in WordPress](https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/) (the file sits in `wp-content`); how many sites are exposed is not measured | Check on request whether the log is downloadable and warn (F6) |
| P7 | Logging left on, the file grows without end | Follows from how logging works; no review found | Warn when the file is large and offer Clear (F7); we never create a log in v0.1 (§6.5) |

## 4. Competitors and our angle

Public facts from the WordPress.org plugin API, fetched 2026-12-25. The plugin pages were not each read in full (§15.1).

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Error Log Monitor](https://wordpress.org/plugins/error-log-monitor/) | 20,000+ | 2026-10-12 | 4.3 (48) | Dashboard widget with the latest log lines; can email errors | 6 of 48 reviews are 1 or 2 stars; some describe a site that could not be recovered |
| [Debug Log Manager](https://wordpress.org/plugins/debug-log-manager/) | 10,000+ | 2026-12-15 | 5.0 (25) | One-click WP_DEBUG; view, filter, clear; PHP, database and JavaScript errors | Not read for grouping by plugin |
| [Error Log Viewer](https://wordpress.org/plugins/error-log-viewer/) | 5,000+ | 2026-12-10 | 4.8 (9) | Latest messages | Described as a list of latest messages |
| [Debug Log Config & Reader](https://wordpress.org/plugins/debug-log-config-tool/) | 3,000+ | 2026-06-23 | 5.0 (22) | Read, search, clear; toggle WP_DEBUG without FTP | Not read for grouping by plugin |
| [Debug](https://wordpress.org/plugins/debug/) | 2,000+ | 2026-09-09 | 4.6 (11) | Toggles debug flags; emails errors | Not a reader |
| [Debug Log Viewer](https://wordpress.org/plugins/debug-log-viewer/) | 1,000+ | 2026-12-21 | 4.0 (3) | View, search, filter, manage; real-time | Not read for grouping by plugin |

Query Monitor (200,000+) shows errors for the current request only, not a history.

**Our angle in one sentence:** a reader that groups errors by message and by plugin, reads only the end of a huge file, and never edits `wp-config.php` or stands in the way of a failing site.

**Parity with the closest competitor's free version** (Debug Log Manager, from its description in the API, 2026-12-25; the developer re-reads its page, §15.1):

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| View the debug log | v0.1 | F1, F2 |
| Filter and search | v0.1 | F5 |
| Clear the log | v0.1, after a confirm, only the file we read | F7 |
| One-click switch of WP_DEBUG | v0.1 shows the lines to paste and checks them (F3). **v0.3:** a "Start logging" button through our own removable must-use file (F12) | F3, F12 |
| PHP errors | v0.1 | F1 |
| Database errors | v0.1 where WordPress writes them into the PHP log (lines starting `WordPress database error`); no separate database log | F1 |
| JavaScript errors | Not doing: needs a script on the front end, against §10 | none |
| Group by message and by plugin (not in their description) | v0.1 | F4 |
| Name the plugin or theme that called into core on a fatal (not in their description) | **yes**: reads the trace of the entry; the plugin is shown beside "WordPress core", not instead of it | F11 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | error log viewer |
| Tags (up to 5) | error log, debug log, debug, php errors, troubleshooting |
| Other phrases for the readme | debug.log, WP_DEBUG_LOG, white screen, critical error, find which plugin is causing errors |

How these were chosen: the six plugins in §4 and the searches run 2026-12-25 (debug log viewer, error log viewer, php error log, culprit). Search volumes were not measured.

## 6. Must never

Each has a test in §12.

1. Never read the whole log into memory. Read at most the fixed window from the end (§9).
2. Never print a log line unescaped. Every byte of log text is escaped for HTML on output, and control characters and invalid UTF-8 are replaced.
3. Never write `wp-config.php`, silently or on a button. v0.1 writes no file outside its own options. From v0.3 the only other file we write is our own must-use file `perferrlog-own-log.php` and the log folder (F12), only on the owner's press of "Start logging"; nothing else is ever written or deleted outside our own files.
4. Never send log text anywhere: no outside request carries any part of the log (§13).
5. Never create a log that grows without a cap. v0.1 creates no log; the own log (F12, v0.3) rotates at 10 MB and keeps one older file.
6. Never read a path that came from a request. The only file read is the one PHP reports as its `error_log`.
7. Never show the log to anyone but an administrator; on multisite, only to a super administrator (the file is shared by all sites).
8. Never load code or hook anything on the front end, login or REST requests. The one exception, from v0.3 and only while the owner has pressed "Start logging" (F12), is our must-use file `perferrlog-own-log.php`: on each request it runs `ini_set( 'log_errors', '1' )`, `ini_set( 'error_log', <path> )` and one `filesize()` check with a rename past 10 MB, and nothing else: no hook, no query, no output, no other file loaded, no plugin code included.
9. "Clear log" never deletes or truncates any file but the one we read, never runs without a confirm, and never runs from a GET request.
10. "Copy for support" never includes an email address, IP address, URL or username (§8 F9).

## 7. Scope

Everything below is free and complete: the free tier does the basic job (view, group, filter, clear, set up).

| Capability | In v0.1 |
| --- | --- |
| Find which log PHP writes to and say how (constant, custom path, host) | yes |
| Show the last part of the log, newest first, with a size note | yes |
| Parse multi-line entries; keep stack traces with their error | yes |
| Group by normalised message, with count, first and last seen | yes |
| Name the plugin, theme, must-use plugin or core from the path | yes |
| Filter by severity and by source; search text | yes |
| Show the lines to switch logging on or off and check they are active | yes |
| Warn on request if the log is publicly downloadable, with the fix | yes |
| Warn when the file is large | yes |
| Clear log (truncate) after a confirm | yes |
| Copy for support (redacted) | yes |
| One own log through a removable must-use file, started and stopped by a button | v0.3 (F12) |
| Email or chat alerts, multisite roll-up | no |
| Name the plugin, theme or must-use plugin that called into core on a fatal, from the trace | yes (F11) |

**Not doing (v1), and why:** no JavaScript error capture (needs front-end code); no real-time tail (a screen that polls adds requests to a failing site); no editing of `wp-config.php` (a bad write takes the site down; many hosts forbid it); no dashboard widget (it would load on every dashboard visit); no export of raw log lines (privacy).

## 8. User flows and acceptance criteria

1. **F1. See the log.** Administrator opens Tools → Error Log → the newest entries appear in groups.
   - [ ] Given a log with 5 entries, when the screen opens, then 5 entries are listed newest first with severity, time as written in the log, message and source.
   - [ ] Given no log file yet, when the screen opens, then it says "No errors logged yet" and shows the path being watched, not an error.
   - [ ] Given PHP has no `error_log` set and no constant, then it says no log is configured, and shows the lines to set one (F3).
   - [ ] Given the path is set but unreadable, then it says so with the path's folder and the one-line fix, and the page still loads.
   - [ ] Given a user who is not an administrator (or, on multisite, not a super administrator), when they open the screen or post any action, then they get a capability error and nothing is read.
   - [ ] Given a log line containing `<script>alert(1)</script>`, `"><img src=x onerror=...>`, an ANSI escape or invalid UTF-8, when shown, then the page source holds only escaped text.
2. **F2. Large files.** Administrator opens the screen with a very large log → it opens fast, and says what part it read.
   - [ ] Given a 2 GB log (a sparse file built in the test), when the screen opens, then peak memory added by our request is at most the budget in §10, and the screen says "Showing the last 1 MB of 2.0 GB".
   - [ ] Given the window starts in the middle of an entry, then that partial first entry is dropped and the screen says one older partial entry was skipped.
   - [ ] Given a single line of 3 MB, then it is shown cut to 8 KB with "(cut)" and the rest of the screen is unaffected.
   - [ ] Given the owner picks a larger window (1 MB, 4 MB; 4 MB is the cap), then the screen reads that many bytes and no more.
   - [ ] Given a PHP build that cannot seek past 2 GB, then the screen says so and shows no fatal.
3. **F3. Where the log is, and switching logging on or off.**
   - [ ] Given `WP_DEBUG_LOG` is `true`, then the screen says "WP_DEBUG_LOG is on; reading wp-content/debug.log".
   - [ ] Given `WP_DEBUG_LOG` is a string path, then it says "custom path set by WP_DEBUG_LOG" and reads that path.
   - [ ] Given `WP_DEBUG_LOG` is off and PHP's `error_log` is set by the host, then it says "the host's PHP error log" and reads that path.
   - [ ] Given logging is off, then the screen shows these lines to paste above the "stop editing" line of `wp-config.php`: `define( 'WP_DEBUG', true );`, `define( 'WP_DEBUG_LOG', true );`, `define( 'WP_DEBUG_DISPLAY', false );`, `@ini_set( 'display_errors', 0 );`, and says it never edits the file.
   - [ ] Given the owner pasted them, when the screen reloads, then each of the four shows "active" or "not active" from the running values, and a mismatch says what differs (for example "WP_DEBUG_DISPLAY is on: errors still show on pages").
   - [ ] Given logging is on, then the screen also shows the lines to switch it off, and says production sites should keep it off when not troubleshooting.
4. **F4. Group.** Administrator views groups → repeated errors count once.
   - [ ] Given the same warning 300 times with different timestamps, line numbers in the trace only, and different request ids, then one group shows count 300, first seen and last seen.
   - [ ] Given two messages that differ only in the allocated byte count of a memory error, then they form one group (normalisation rules, §9).
   - [ ] Given an entry whose first path is under `wp-content/plugins/acme-seo/`, then its source is "Plugin: acme-seo"; under `themes/x/`, "Theme: x"; under `mu-plugins/`, "Must-use: file"; under `wp-includes/` or `wp-admin/`, "WordPress core"; otherwise "Unknown".
   - [ ] Given a custom content folder (`WP_CONTENT_DIR`, `WP_PLUGIN_DIR` set elsewhere) or Windows backslash paths, then attribution still works.
   - [ ] Given a fatal inside core called from a plugin, then the source is "WordPress core" and the trace is shown with it (the caller is named by F11).
   - [ ] Given the owner picks "by plugin", then groups are summed per source with a count and the newest time.
5. **F5. Filter and search.**
   - [ ] Given a mixed log, when the owner picks Fatal, then only fatal and parse errors show; Warning, Notice, Deprecated and Other work the same way.
   - [ ] Given a source is picked, then only groups from that source show.
   - [ ] Given a search term, then only groups whose message or trace contain it (case-insensitive, plain text, not a pattern) show; an empty result says "No match in the part of the log read" with the read size.
   - [ ] Given 120 groups, then 50 show per page with page links, and the filter survives paging.
   - [ ] Given a filter in the URL, then it is sanitised; an unknown severity is ignored.
6. **F6. Public log warning.** Owner presses "Check if this log is public".
   - [ ] Given the log is inside the web root and the site's own request for its URL returns 200 with log-like text, then a red notice says so with the fix: move it (`define( 'WP_DEBUG_LOG', '/path/above/the/web/root/debug.log' );`) or block it with the matching server rule (Apache and nginx snippets shown).
   - [ ] Given the request returns 403, 404 or a redirect to the home page, then it says "Not downloadable from outside".
   - [ ] Given the log is outside the web root, then no request is made and it says so.
   - [ ] Given the check is not pressed, then no request is ever made. The result is kept for a day with its time.
7. **F7. Clear log and large-file note.**
   - [ ] Given the file is over 50 MB, then a notice says its size and offers Clear.
   - [ ] Given the owner presses "Clear log", then a confirm page names the file and its size, and nothing changes until they confirm.
   - [ ] Given they confirm, then that one file is truncated to 0 bytes (not deleted), a notice says how many bytes were removed, and the screen shows the empty state.
   - [ ] Given the file is not writable, then it says so and shows the folder's owner-fix hint; nothing is changed.
   - [ ] Given a request without a valid nonce, or by GET, then nothing is truncated.
8. **F8. Failure while reading.**
   - [ ] Given the parser throws (a fixture that forces it), then the screen shows "Could not read the log" with the reason, the setup lines from F3 and no fatal.
   - [ ] Given the log is rotated while read, then the screen shows what was read, without an error.
9. **F9. Copy for support.**
   - [ ] Given the owner opens "Copy for support", then a read-only textarea holds: the CORE C8 diagnostics block, the log source and read size, and the top 20 groups (severity, source, count, last seen, redacted message). It works with JavaScript off.
   - [ ] Given messages containing `user@example.com`, `203.0.113.7`, `2001:db8::1`, `https://example.com/?key=abc` or an absolute path, then the block holds `[email]`, `[ip]`, `[ip]`, `[url]`, and the path relative to the WordPress folder.
   - [ ] Given a trace, then no trace lines are included.
10. **F10. Empty, loading and error states.**
    - [ ] Given any state in F1 to F9, then the screen shows text a screen reader can follow, with no colour-only meaning (severity has a word).
11. **F11. Who called core.** Administrator sees a core fatal → the screen also names the plugin, theme or must-use plugin whose code called into core. It is in v0.1.0 and is the caller that the F4 line used to leave unnamed.
    - [ ] Given a fatal whose first path is under `wp-includes/` or `wp-admin/` and whose trace has frames (`#0 path(line): call` or `PHP   N. call() path:line`), then the source stays "WordPress core" and a second line reads "Called from: Plugin: acme-seo", taken from the first frame, counting from the top of the trace, whose path is under a plugin, theme or must-use folder.
    - [ ] Given frames inside core first and then a plugin frame, then core frames and `[internal function]` frames are skipped, and the first non-core frame names the caller.
    - [ ] Given a trace with only core frames, or no trace, then no "Called from" line is shown and nothing is guessed (empty state; the source is "WordPress core" as in F4).
    - [ ] Given a trace cut at 200 lines (§9) before any non-core frame, then the screen says "Caller not found in the first 200 trace lines" for that group.
    - [ ] Given Windows backslash paths or a custom content folder (`WP_PLUGIN_DIR` set elsewhere), then the caller is still found, with the same matching as F4.
    - [ ] Given two entries with the same message but different callers, then they stay one group (the group key does not change), the group shows the caller of its newest entry, and says "and N other callers" when the callers differ.
    - [ ] Given the owner filters by source or picks "by plugin", then a core fatal with a caller counts under the caller, marked "(via core)"; groups without a caller count as before.
    - [ ] Given a fatal that is not in core (the first path is already a plugin), then F4 is unchanged and no "Called from" line appears.
    - [ ] Given "Copy for support" (F9), then the block adds the caller's label (the folder name) to the group line, and still holds no trace lines, URL, IP, email or username.
    - [ ] Given a trace line holding `<script>alert(1)</script>` or a path with control characters, then only escaped text reaches the page; the label shown is the folder name run through `Escaper`.
    - [ ] Given a user who is not an administrator (super administrator on multisite), then there is no new action and no new data to reach: F1's capability error applies.

12. **F12. Own log through a must-use file (v0.3).** Owner presses "Start logging" → the plugin writes a must-use file that turns PHP's error log on into a capped file; "Stop logging" removes it. It never touches `wp-config.php`.
    - [ ] Given logging is off (F3) and `WPMU_PLUGIN_DIR` is writable, then the setup panel shows "Start logging" next to the lines to paste. Given another log is active, or the folder is not writable, then no button shows and the paste lines stay the only route, with the reason.
    - [ ] Given the owner presses it (administrator, super administrator on multisite; nonce; POST only), then `WPMU_PLUGIN_DIR/perferrlog-own-log.php` is written. It sets `log_errors` on and `error_log` to `perferrlog-<random>.log` in a folder under uploads with a random name, holding `index.php` and a deny rule for Apache. The path is read from our option, never from a request (§6.6). Then F6's public check runs on the new log and the nginx snippet is shown.
    - [ ] Given the log folder or file cannot be created, then nothing is left behind (the must-use file is not written) and the screen says what failed.
    - [ ] Given the file is written but PHP's `error_log` is not the new path on this site (the host ignores `ini_set` from a must-use file), then the screen says "Logging did not start on this host" and removes the file; it never claims logging is on (F3 still reads the running value).
    - [ ] Given the own log passes 10 MB, then it is renamed to `.1` (replacing any older one) and a new file starts, so at most two files exist. Rotation runs inside the must-use file, so nothing is hooked on the front end beyond that file.
    - [ ] Given the owner presses "Stop logging" (confirm, POST, nonce), then only the must-use file we wrote is deleted; the log stays so it can be read, and F7 can clear it.
    - [ ] Given a must-use file at that name that we did not write, then we never overwrite or delete it. We treat the file as ours only if its marker line is present **and** the token matches our option; otherwise we never overwrite or delete it.
    - [ ] Given errors that happen before must-use plugins load, then they are not in this log; the screen says so next to the button.
    - [ ] Given a user who is not an administrator, then the capability error of F1 applies and nothing is written.

## 9. Design

**Components** (one job each; CORE components excluded):

| Component | Responsibility | Depends on |
| --- | --- | --- |
| `Log\Locator` | Works out which file PHP writes to and why (constant true, constant path, host `error_log`, none) | none |
| `Log\TailReader` | Opens the file, seeks to `size − window`, reads that window, reports sizes and skipped partial entry | Locator |
| `Parse\EntryParser` | Splits the window into entries: header line starts one; every other line belongs to the previous entry; falls back to raw lines when no header is found | TailReader |
| `Parse\Normaliser` | Turns a message into a group key (rules below) | EntryParser |
| `Parse\SourceResolver` | Plugin, theme, must-use, core or unknown from the first path in the message | EntryParser |
| `Parse\Severity` | Maps a line prefix to Fatal, Warning, Notice, Deprecated, Parse, Database, Other | EntryParser |
| `Group\Grouper` | Builds groups and per-source totals, counts, first and last seen, newest first | Normaliser, SourceResolver |
| `Group\Filter` | Applies severity, source and search, and pages the result | Grouper |
| `Setup\ConfigCheck` | Compares the running constants and ini values with the recommended lines | Locator |
| `Setup\PublicCheck` | On request, asks the site's own server for the log URL and classifies the answer | Locator |
| `Log\Truncator` | Truncates the one file, with a lock, after the confirm | Locator |
| `Support\Redactor` | Redacts text for the support block (CORE C8) | Grouper |
| `Output\Escaper` | One place that cleans text: invalid UTF-8, control characters, 8 KB cap, then HTML escape | none |
| `Admin\LogScreen` | The one screen, notices, forms, admin-post handlers, capability checks (parts: `SetupPanel`, `ClearView`, `PublicCheckView`, `SupportView`) | all above |
| `Admin\FilterBar` | Prints the screen's results: the filter bar (GET form), the groups or by-plugin table, the no-match sentence and page links | Filter, Escaper |
| `Plugin\Bootstrap` | Loads only in wp-admin; registers the menu and handlers | none |

**F11 and F12 add one component each:**

| Component | Responsibility | Depends on |
| --- | --- | --- |
| `Parse\CallerResolver` (F11) | For an entry whose source is core, walks its trace frames from the top, skips core and internal frames, and returns the first plugin, theme or must-use source (using `SourceResolver`'s rules); reports "none" or "cut" | EntryParser, SourceResolver |
| `Setup\OwnLog` (F12, v0.3) | Writes and removes the must-use file and log folder, checks the running `error_log` after the write, rotates at 10 MB inside the file; the only code that writes a file | Locator, ConfigCheck |

`Group\Grouper` and `Group\Filter` read the caller when present; `Admin\FilterBar` prints it. No other component changes its job.

**Read size and parser (fixed values; defaults a nightly test may change).**
- Window: default 1 MB, owner choices 1 MB and 4 MB, hard cap 4 MB (`perferrlog_max_window` cannot raise it above 4 MB). The reader never reads in one call more than 64 KB; it joins chunks into the window string.
- Entry header: a line that starts with `[`, a time in either `d-Mon-Y H:i:s` (PHP's own format, with a zone name after a space) or ISO 8601, then `]` and a space. Examples: `[25-Dec-2026 12:00:00 UTC] PHP Fatal error:  Uncaught Error: ...`. A line with no timestamp that starts `PHP ` followed by a severity word also starts an entry (hosts that log without time).
- Everything else, including `PHP Stack trace:`, `#0 ...` lines, `thrown in ... on line N` and blank lines, continues the previous entry.
- Limits: 2,000 entries parsed (the newest); 8 KB shown per entry; 200 trace lines per entry.
- No header found in the window: show the last 200 raw lines, escaped, with "Format not recognised, showing raw lines".
- CRLF and LF both split lines.

**Group key (Normaliser).** The first line of the entry, without timestamp, then: the WordPress folder prefix removed from paths; backslashes turned to slashes; the numbers in `Allowed memory size of N bytes exhausted (tried to allocate N bytes)` replaced by `N`; hexadecimal addresses `0x...` and object ids `#N` replaced by `#`; runs of spaces collapsed. Line numbers in `on line N` are kept: a different line is a different error. Rules are a list in one file, each with a fixture.

**Caller (CallerResolver, F11).** Frames are read from the entry's own stored trace lines (at most 200), top first. A frame path is the text before `(line)` in `#N path(line): call`, or the path before `:line` in an xdebug line. A frame counts as core when its path is under `wp-includes/` or `wp-admin/` (matched on `ABSPATH`); `[internal function]` has no path and is skipped. The first remaining frame is matched with the SourceResolver rules; if it matches none (for example `ABSPATH` files outside core), keep looking. No query, no file read, no plugin name lookup. The group key does not change.

**Source (SourceResolver).** The first absolute path in the first line (after `in `), matched against `WP_PLUGIN_DIR`, `WPMU_PLUGIN_DIR`, the theme root and `ABSPATH` (never a hard-coded `wp-content`). Folder name is the label; no plugin name lookup, so no extra queries.

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Public-check result (state, time) | option `perferrlog_public_check`, autoload off | none | yes |
| Last window choice | user meta `perferrlog_window` | 1 MB | yes |
| Log text | never stored | none | n/a |
| Own-log state (F12, v0.3: folder name, on or off) | option `perferrlog_own_log`, autoload off | none | yes |

No custom table, no transient, no cron. Up to v0.2 no file is written; from v0.3 only F12 writes files (the must-use file, the log folder and the log).

- **Hooks and REST:** `admin_menu` (wp-admin only); `admin_post_perferrlog_clear`, `admin_post_perferrlog_check_public`; v0.3 adds `admin_post_perferrlog_start_logging` and `admin_post_perferrlog_stop_logging`; filters `perferrlog_window_bytes` (clamped to 4 MB), `perferrlog_large_file_bytes`, `perferrlog_normaliser_rules`. No REST route. Every action checks `manage_options` (super administrator on multisite) and a nonce.
- **Admin UI:** one submenu, Tools → Error Log (network admin on a multisite network-activated install). A native table of groups; a summary line (which log, size read of total); filter bar; setup panel (collapsed once logging is active); notices. Empty, error and unreadable states per F1, F8.
- **Component → flows map** (exploratory QA, factory#51):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Log/Locator` | F1, F3, F6, F7 | administrator |
| `src/Log/TailReader` | F1, F2, F8 | administrator |
| `src/Log/Truncator` | F7 | administrator |
| `src/Parse/*` | F1, F2, F4, F8 | administrator |
| `src/Group/*` | F4, F5 | administrator |
| `src/Setup/ConfigCheck` | F3 | administrator |
| `src/Setup/PublicCheck` | F6 | administrator |
| `src/Setup/OwnLog` (v0.3) | F12 | administrator, editor (denied), super administrator (multisite) |
| `src/Support/Redactor` | F9 | administrator |
| `src/Output/Escaper` | F1, F2, F9 | administrator |
| `src/Parse/CallerResolver`; `src/Group/*`, `src/Support/Redactor`, `src/Output/Escaper` and `src/Admin/*` also serve F11 | F11 | administrator, editor (denied), super administrator (multisite) |
| `src/Admin/LogScreen`, `src/Admin/SetupPanel`, `src/Admin/ClearView`, `src/Admin/PublicCheckView`, `src/Admin/SupportView`, `src/Plugin/Bootstrap` | F1 to F10 | administrator, editor (denied), super administrator (multisite) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, login, REST, cron (active vs inactive) | +0 queries, 0 bytes of our code output, no our file loaded beyond the main plugin file's guard (PR gate); with the own log on (F12): +0 queries and 0 bytes of output still hold; the must-use file is the one extra file loaded, and its time (two `ini_set` calls and one `filesize`) is recorded nightly, not gated | QUALITY.md §5 |
| wp-admin pages other than ours | +0 queries beyond the menu registration, no log read | a test counting queries and file opens |
| Our screen, 1 MB window | ≤ 5 queries (WordPress's own plus our option and user meta), ≤ 12 MB peak memory added | a test with `memory_get_peak_usage` on the 2 GB sparse fixture; query count test |
| Our screen, 4 MB window | ≤ 40 MB peak memory added | same test |
| Our screen time, 2 GB file | ≤ 500 ms for a 1 MB window; recorded nightly, not a PR gate | nightly run on the large fixture |
| Background work | none | no cron event registered; a test |
| caller lookup (F11), 1 MB window | no new query, no new file read; ≤ +1 MB peak memory and ≤ +20 ms over the same screen without it, for 2,000 entries | same memory test and the nightly large fixture; recorded, then judged |

Memory and time numbers are starting values, not measured; the first measured run may change them, with the reason in the PR.

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: any plugin that sets `error_log` (the screen reports the running value); Query Monitor, Debug Bar and Debug Log Manager (they may also set constants; we only read them).
- Hosts that disable `fopen` on files or restrict `open_basedir`: the screen reports "unreadable" (F1).
- Multisite: supported on a network-activated install, super administrators only, in network admin. Not shown on single sites of a network.
- Block editor, classic editor, shortcodes, widgets: not used.
- WooCommerce: not used; HPOS and block checkout unaffected.

## 12. Tests that prove it

Fixtures in `tests/fixtures/logs/`: `small.log` (5 entries); `trace-xdebug.log` (`PHP Stack trace:` blocks); `trace-throwable.log` (`Stack trace:` with `#0`); `no-timestamp.log`; `iso-time.log`; `crlf.log`; `hostile.log` (script tags, ANSI escapes, invalid UTF-8, a 3 MB line); `paths.log` (plugin, theme, mu-plugin, core, custom content folder, Windows paths); `memory.log` (memory errors differing in bytes); `repeat.log` (300 repeats); `unknown-format.log`; F11 adds `trace-core-fatal.log` (a core fatal called from a plugin, a theme and a must-use plugin; core-only frames; no trace; a 200-line trace with no plugin frame; Windows paths). The 2 GB file is built in the test by `ftruncate` (sparse), then a known tail is written.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| §6.1, P2, F2 | PHPUnit `TailReaderTest`, memory test on the sparse file | peak memory within §10; bytes read ≤ window |
| §6.2, F1 | PHPUnit `EscaperTest` + Playwright `hostile-log.spec` | no raw `<`, no control bytes in the page source; no script runs |
| §6.3, P4, F3 | PHPUnit `NoWriteTest` | no call to a write function on `wp-config.php`; file hash unchanged after every action |
| §6.4 | PHPUnit `NoOutboundTest` with a request logger | zero HTTP requests except F6 to the site's own URL, which carries no log text |
| §6.5, P7 | PHPUnit `NoLogCreatedTest` | no file is created in any folder during any flow except F12's start; after it, rotation keeps at most two files |
| §6.6 | PHPUnit `LocatorTest` | a path in the request is ignored; only the ini value is read |
| §6.7, F1 | PHPUnit `CapabilityTest` (editor, administrator, super admin on multisite) | editor and site admin denied on every action |
| §6.8, P1 | PHPUnit `FrontEndZeroTest` | no hook registered outside wp-admin; with the own log on, the must-use file adds no hook (the hook count before and after including it is equal) |
| §6.9, F7 | PHPUnit `TruncatorTest` | only the one file changes; GET and missing nonce do nothing; file kept at 0 bytes |
| §6.10, F9 | PHPUnit `RedactorTest` | every sample from F9 is replaced |
| P5, F4 | PHPUnit `GrouperTest`, `NormaliserTest`, `SourceResolverTest` | counts and sources as in F4 on `repeat.log`, `memory.log`, `paths.log` |
| F3 | PHPUnit `LocatorTest`, `ConfigCheckTest` (constants set in separate processes) | each of the four sources reported; each line "active" or the difference |
| F5 | PHPUnit `FilterTest` | severity, source, search, paging as listed |
| P6, F6 | PHPUnit `PublicCheckTest` with a stubbed response | 200 text → warn; 403, 404, redirect → ok; outside web root → no request |
| P3, §14 | Playwright `lifecycle.spec` | deactivate and delete leave no option, meta or file; with the own log on, deactivate removes the must-use file and keeps the log, and delete leaves no option, meta, must-use file or log folder |
| F12, §6.3 | PHPUnit `OwnLogTest` (single and multisite) | start writes only our must-use file and log folder; stop deletes only that file; a foreign file of the same name is never touched; `wp-config.php` hash unchanged; failed write leaves nothing; capability, nonce and POST checks |
| F12 | PHPUnit `OwnLogRotationTest` | past 10 MB the file is renamed to `.1`; never more than two files |
| F12, §15.2 | CI-matrix check (every PHP and WordPress stack in the dev matrix): start, then a request that raises a warning | `error_log` is the own path and the warning lands in it; on a stack where it does not, the screen says "Logging did not start on this host" and the file is removed |
| F12 | Playwright `own-log.spec` | start, see the log, stop; axe has no serious issue |
| F8 | PHPUnit `FailureTest` | forced throw shows the message, not a fatal |
| F11 | PHPUnit `CallerResolverTest` on `trace-core-fatal.log` | each F11 line: caller found, core and internal frames skipped, none, cut at 200, Windows and custom folders |
| F11, F4 | PHPUnit `GrouperTest` and `FilterTest` extended | one group for two callers; "N other callers"; by-plugin "(via core)"; v0.1 results unchanged on every v0.1 fixture |
| F11, §6.2, §6.10 | PHPUnit `EscaperTest` and `RedactorTest` extended; Playwright `hostile-log.spec` extended | hostile trace text reaches the page only escaped; support block has the caller's folder name and no trace line |
| F11 | Playwright `screen.spec` extended | a core fatal with a plugin caller shows "Called from"; axe has no serious issue |
| F1, F7, F10 | Playwright `screen.spec` as administrator | main flow, empty and unreadable states, clear with confirm; axe has no serious issue |

Edge cases to test: empty file; file of one byte; no trailing newline; window cut inside a multi-byte character; entry with 5,000 trace lines; 2,000-entry cap; duplicate timestamps; log rotated while read; file replaced by a directory; symlink; `error_log` set to `syslog` (not a file: say so); `open_basedir` blocking the path; multisite.

## 13. Privacy, security and outside connections

- **External requests:** none, except one: "Check if this log is public" asks the site's own URL for the log file, once per press, never automatically. It sends no log text and no data. It is stated in the readme under "External services" as a request to the owner's own site.
- **Personal data:** the log can hold emails, IP addresses and URLs. We never copy, store or send it. The only stored data is the check result and a window choice per user. No exporter or eraser is needed; the log is the server's file, not ours. Our option and meta hold no personal data beyond the user id the meta belongs to, which the user meta eraser covers.
- **Security:** administrators only; nonce on every action; all text escaped by `Escaper` before output; filter values sanitised with an allow-list; the only file path ever opened is the one from PHP's own `error_log` setting.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** writes nothing; registers a menu.
- **Upgrade:** v0.1 has no earlier release. Options are read with defaults, so a later version adds without migrating.
- **Deactivate:** v0.1 and v0.2: nothing to undo. From v0.3, if the own log is on, deactivating removes the must-use file (so logging stops with the plugin); the log is kept.
- **Uninstall:** removes `perferrlog_public_check` and user meta `perferrlog_window`. It never touches the host's log file or `wp-config.php`. From v0.3 it also removes `perferrlog_own_log`, our must-use file, and our own log folder with the log files in it (only the folder we created, found from our option).

## 15. Open questions

1. **Competitor pages.** §4's "does well" column comes from API descriptions, not each page and free plugin. The developer reads Debug Log Manager's page and free code before the readme claims anything; parity table rows change if it groups errors. *The developer, in the first issue.*
2. **Own log through a must-use file.** Decided yes for v0.3 (Mike, 2026-12-30; the lead confirmed the shape in issue #124). Still unverified: whether `ini_set( 'error_log' )` from a must-use file takes effect on each stack, and it misses errors before mu-plugins load. F12 covers a failure by saying so on the site; the developer runs the CI-matrix check (§12) first. *The developer.*
3. **Format of host logs.** Only the PHP default and ISO 8601 header formats are supported. The share of sites with other formats is unknown; the raw-lines fallback covers them. *The developer, after the first fixtures from real logs.*
4. **Attribution of a core fatal caused by a plugin.** v0.1 says "WordPress core". Whether reading the first plugin frame of the trace is reliable is untested. *The developer, as a later issue.*
5. **Memory and time budgets** in §10 are starting values. *The developer, after the first measured run.*
6. **Caller of a core fatal (F11).** Whether the first non-core frame is the plugin at fault (and not a plugin that only passes a hook through) is untested. F11 words it as "Called from", never "caused by". The developer checks it on the first real traces and, if it is misleading, changes the wording before release. *The developer.*

## 16. Sources

- F11 rests on §15.4 and on this file only; no new outside source was read.
- Research: factory `research/performant-error-log-viewer.md`, 2026-12-25 (WordPress.org plugin API, searches listed there).
- [Debugging in WordPress](https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/) for `WP_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY` and the default `debug.log` location. Not re-fetched for this draft; the developer rechecks the constants and the default path before the readme.
- Plugin pages in §4, read through the WordPress.org API on 2026-12-25.
