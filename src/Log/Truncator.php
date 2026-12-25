<?php
/**
 * Clears the one log file to 0 bytes.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Log;

/**
 * Truncates the located log under a lock; never deletes it, never takes a path from a request (SPEC §6.6, §6.9).
 */
final class Truncator {

	const DEFAULT_LARGE_BYTES = 52428800;

	/**
	 * Truncate the located log.
	 *
	 * @param array<string,mixed> $location Result of Locator::locate().
	 * @return array{state:string,bytes_removed:int,path:string}
	 */
	public static function truncate( array $location ): array {
		$path = isset( $location['path'] ) && is_string( $location['path'] ) ? $location['path'] : '';
		if ( '' === $path ) {
			return self::result( 'missing', 0, $path );
		}
		if ( ! is_file( $path ) ) {
			return self::result( file_exists( $path ) ? 'not_a_file' : 'missing', 0, $path );
		}
		if ( ! is_writable( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Checking the one file we read.
			return self::result( 'not_writable', 0, $path );
		}

		// 'r+b', never 'w': 'w' would truncate before we hold the lock.
		$handle = @fopen( $path, 'r+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Failure is reported as a state.
		if ( false === $handle ) {
			return self::result( 'failed', 0, $path );
		}
		return self::clear( $handle, $path );
	}

	/**
	 * Lock, measure and truncate an open handle, then close it.
	 *
	 * @param resource $handle Open handle.
	 * @param string   $path   Path, for the result.
	 * @return array{state:string,bytes_removed:int,path:string}
	 */
	private static function clear( $handle, string $path ): array {
		// Never wait on a lock inside a page request.
		if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return self::result( 'busy', 0, $path );
		}
		$stat  = fstat( $handle );
		$ok    = false !== $stat && ftruncate( $handle, 0 ) && fflush( $handle );
		$bytes = $ok ? (int) $stat['size'] : 0;
		flock( $handle, LOCK_UN );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return self::result( $ok ? 'cleared' : 'failed', $bytes, $path );
	}

	/**
	 * Size above which the screen offers Clear (SPEC F7).
	 */
	public static function large_file_bytes(): int {
		/** @var mixed $bytes */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Type hint for PHPStan; a filter can return anything.
		$bytes = apply_filters( 'perferrlog_large_file_bytes', self::DEFAULT_LARGE_BYTES );
		if ( ! is_int( $bytes ) || $bytes < 1 ) {
			return self::DEFAULT_LARGE_BYTES;
		}
		return $bytes;
	}

	/**
	 * Whether a size counts as a large file.
	 *
	 * @param int $size Size in bytes.
	 */
	public static function is_large( int $size ): bool {
		return $size > self::large_file_bytes();
	}

	/**
	 * Build the result array.
	 *
	 * @param string $state Outcome.
	 * @param int    $bytes Bytes removed.
	 * @param string $path  Path.
	 * @return array{state:string,bytes_removed:int,path:string}
	 */
	private static function result( string $state, int $bytes, string $path ): array {
		return array(
			'state'         => $state,
			'bytes_removed' => $bytes,
			'path'          => $path,
		);
	}
}
