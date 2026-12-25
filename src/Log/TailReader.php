<?php
/**
 * Reads only the end of the log, in fixed-size chunks.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Log;

/**
 * Never reads the whole file (SPEC §6.1): at most the window from the end, 64 KB at a time.
 * No parsing here; the parser reads only what this returns.
 */
final class TailReader {

	public const DEFAULT_WINDOW = 1048576;
	public const MAX_WINDOW     = 4194304;
	public const CHUNK          = 65536;
	private const TWO_GB        = 2147483648;

	/**
	 * The window to read, from the owner's choice, through the filter, clamped.
	 *
	 * @param int $choice 1 MB or 4 MB in bytes.
	 */
	public static function window_bytes( int $choice ): int {
		/** @var mixed $window */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Type hint for PHPStan; a filter can return anything.
		$window = apply_filters( 'perferrlog_window_bytes', $choice );
		if ( is_string( $window ) && ctype_digit( $window ) ) {
			$window = (int) $window;
		}
		if ( ! is_int( $window ) || $window < 1 ) {
			return self::DEFAULT_WINDOW;
		}
		return min( $window, self::MAX_WINDOW );
	}

	/**
	 * Whether this PHP cannot seek to the end of a file of this size.
	 *
	 * @param int       $php_int_size PHP_INT_SIZE.
	 * @param int|float $size         File size; negative when it overflowed.
	 */
	public static function is_beyond_seek_limit( int $php_int_size, $size ): bool {
		if ( $size < 0 ) {
			return true;
		}
		return $php_int_size < 8 && $size >= self::TWO_GB;
	}

	/**
	 * Read the end of the file at $path.
	 *
	 * @param string $path   The log path, from Locator.
	 * @param int    $window Bytes to read at most.
	 * @return array{state:string,text:string,file_size:int,bytes_read:int,start:int,skipped_partial:bool}
	 */
	public static function read( string $path, int $window ): array {
		if ( '' === $path || ! file_exists( $path ) ) {
			return self::result( 'missing' );
		}
		if ( ! is_file( $path ) ) {
			return self::result( 'not_a_file' );
		}
		if ( ! is_readable( $path ) ) {
			return self::result( 'unreadable' );
		}
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged -- Streaming the tail; the failure is reported as a state.
		if ( false === $handle ) {
			return self::result( 'unreadable' );
		}
		$stat = fstat( $handle );
		$size = is_array( $stat ) ? $stat['size'] : -1;
		if ( self::is_beyond_seek_limit( PHP_INT_SIZE, $size ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Our own handle.
			return self::result( is_array( $stat ) ? 'too_large' : 'unreadable', max( 0, $size ) );
		}
		$result = self::read_handle( $handle, (int) $size, $window );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Our own handle.
		return $result;
	}

	/**
	 * Seek and read on an open handle whose size is already known.
	 *
	 * @param resource $handle Open for reading.
	 * @param int      $size   Size from fstat.
	 * @param int      $window Bytes to read at most.
	 * @return array{state:string,text:string,file_size:int,bytes_read:int,start:int,skipped_partial:bool}
	 */
	public static function read_handle( $handle, int $size, int $window ): array {
		if ( $size <= 0 ) {
			return self::result( 'empty' );
		}
		$window = max( 1, $window );
		$start  = max( 0, $size - $window );
		$from   = max( 0, $start - 1 ); // One byte earlier, to know whether the window starts on a line.
		if ( 0 !== fseek( $handle, $from ) ) {
			return self::result( 'unreadable', $size );
		}
		$want  = $window + ( $start - $from );
		$parts = array();
		$total = 0;
		while ( $total < $want && ! feof( $handle ) ) {
			$chunk = fread( $handle, max( 1, min( self::CHUNK, $want - $total ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded chunks.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$parts[] = $chunk;
			$total  += strlen( $chunk );
		}
		$text    = implode( '', $parts );
		$skipped = false;
		if ( $start > 0 && '' !== $text ) {
			$before = $text[0];
			$text   = substr( $text, 1 );
			if ( "\n" !== $before ) {
				$skipped = true;
				$eol     = strpos( $text, "\n" );
				$text    = false === $eol ? '' : substr( $text, $eol + 1 );
			}
		}
		return array(
			'state'           => 'ok',
			'text'            => $text,
			'file_size'       => $size,
			'bytes_read'      => $total,
			'start'           => $start,
			'skipped_partial' => $skipped,
		);
	}

	/**
	 * A result with no text.
	 *
	 * @param string $state     State name.
	 * @param int    $file_size Size when known.
	 * @return array{state:string,text:string,file_size:int,bytes_read:int,start:int,skipped_partial:bool}
	 */
	private static function result( string $state, int $file_size = 0 ): array {
		return array(
			'state'           => $state,
			'text'            => '',
			'file_size'       => $file_size,
			'bytes_read'      => 0,
			'start'           => 0,
			'skipped_partial' => false,
		);
	}
}
