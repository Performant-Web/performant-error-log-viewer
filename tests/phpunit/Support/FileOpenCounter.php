<?php
/**
 * Counts every open of a plain path or file:// URL while a test runs.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests\Support;

// phpcs:disable WordPress.WP.AlternativeFunctions
/**
 * Replaces the built-in `file` wrapper. Each open is counted and returns an empty stream, so nothing
 * is read and no warning is raised: a test can then assert on the count instead of on a PHP error.
 */
final class FileOpenCounter {
	/**
	 * Opens since swap().
	 *
	 * @var int
	 */
	public static int $opens = 0;

	/**
	 * Whether swap() has replaced the built-in wrapper and restore() has not yet put it back.
	 *
	 * @var bool
	 */
	private static bool $swapped = false;

	/**
	 * Stream context, as PHP expects of a user wrapper.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * Replaces the built-in `file` wrapper and resets the count. Call restore() in a finally block.
	 */
	public static function swap(): void {
		self::$opens = 0;
		stream_wrapper_unregister( 'file' );
		stream_wrapper_register( 'file', self::class );
		self::$swapped = true;
	}

	/**
	 * Puts the built-in `file` wrapper back. Safe to call when swap() has not run.
	 */
	public static function restore(): void {
		if ( ! self::$swapped ) {
			return;
		}
		stream_wrapper_restore( 'file' );
		self::$swapped = false;
	}

	public function stream_open( $path ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing, Generic.CodeAnalysis.UnusedFunctionParameter
		++self::$opens;
		return true;
	}
	public function stream_read( $count ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing, Generic.CodeAnalysis.UnusedFunctionParameter
		return '';
	}
	public function stream_eof() { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return true;
	}
	public function url_stat( $path, $flags ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing, Generic.CodeAnalysis.UnusedFunctionParameter
		return false;
	}
}
