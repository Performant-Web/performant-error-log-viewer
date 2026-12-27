<?php
/**
 * Log fixtures for tests (SPEC §12).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests\Support;

/**
 * Copies the fixtures in tests/fixtures/logs/ to temporary files and builds the large ones.
 * A log has no comment syntax, so what each fixture holds is listed here:
 *
 * - small.log: 5 entries; Fatal, Warning, Notice, Deprecated; d-M-Y H:i:s UTC headers.
 * - trace-xdebug.log: "PHP Stack trace:" blocks.
 * - trace-throwable.log: "Stack trace:" with #0 lines and "thrown in ... on line N".
 * - no-timestamp.log: "PHP Warning:" etc. lines with no time.
 * - iso-time.log: ISO 8601 headers.
 * - crlf.log: CRLF line ends.
 * - hostile.log: script tags, an attribute breakout, an ANSI escape, invalid UTF-8 (\xC3\x28).
 * - paths.log: plugin, theme, mu-plugin, wp-includes, wp-admin, custom content folder, Windows path, and a database error with no file.
 * - memory.log: memory exhaustion errors with different byte numbers.
 * - repeat.log: one warning 300 times, different timestamps; request id and trace line differ on continuation lines only.
 * - unknown-format.log: no recognisable header.
 * - trace-core-fatal.log: 10 core fatals (F11): callers in a plugin, a theme, a must-use plugin; no caller; no trace; a 230-frame trace; Windows paths; a custom plugin folder.
 *
 * Every file goes under get_temp_dir(); nothing under wp-content.
 */
final class LogFixtures {

	/**
	 * Temporary files made so far.
	 *
	 * @var string[]
	 */
	private static array $files = array();

	/**
	 * A temporary copy of a fixture.
	 *
	 * @param string $name File name, e.g. small.log.
	 */
	public static function copy( string $name ): string {
		$source = dirname( __DIR__, 2 ) . '/fixtures/logs/' . basename( $name );
		$path   = self::temp_path();
		copy( $source, $path );
		return $path;
	}

	/**
	 * A copy of hostile.log with one 3 MB line appended (generated, not committed).
	 */
	public static function hostile(): string {
		$path = self::copy( 'hostile.log' );
		$line = '[01-Jan-2026 10:04:00 UTC] PHP Warning:  ' . str_repeat( 'A', 3 * 1024 * 1024 ) . "\n";
		file_put_contents( $path, $line, FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		return $path;
	}

	/**
	 * A sparse file of the given size with $tail at its end.
	 *
	 * @param int    $bytes Total size.
	 * @param string $tail  Bytes written at the end.
	 */
	public static function sparse( int $bytes, string $tail ): string {
		$path   = self::temp_path();
		$handle = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A temporary test file.
		ftruncate( $handle, $bytes );
		fseek( $handle, $bytes - strlen( $tail ) );
		fwrite( $handle, $tail ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A temporary test file.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A temporary test file.
		return $path;
	}

	/**
	 * Remove every temporary file. Call from tearDown.
	 */
	public static function cleanup(): void {
		foreach ( self::$files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A temporary test file.
			}
		}
		self::$files = array();
	}

	/**
	 * A new, empty temporary path.
	 */
	private static function temp_path(): string {
		$path          = tempnam( get_temp_dir(), 'perferrlog-' );
		self::$files[] = $path;
		return $path;
	}
}
