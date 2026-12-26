<?php
/**
 * A stream wrapper that records read lengths.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests\Support;

// phpcs:disable WordPress.WP.AlternativeFunctions
/**
 * Wraps the plain file stream and records the length of each read.
 */
final class RecordingStream {
	/**
	 * Requested read lengths.
	 *
	 * @var int[]
	 */
	public static array $reads = array();
	/**
	 * Bytes handed back to the reader. PHP caps a user stream's read at 8 KB, so this total, not the
	 * requested lengths, is what shows how much of the file was read.
	 *
	 * @var int
	 */
	public static int $returned = 0;
	/**
	 * Times the file was opened. A view that is refused must not open the log at all.
	 *
	 * @var int
	 */
	public static int $opens = 0;
	/**
	 * Underlying handle.
	 *
	 * @var resource
	 */
	private $inner;
	/**
	 * Stream context.
	 *
	 * @var resource|null
	 */
	public $context;

	public function stream_open( $path ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		++self::$opens;
		$this->inner = fopen( substr( $path, strlen( 'perferrlogtest://' ) ), 'rb' );
		return false !== $this->inner;
	}
	public function url_stat( $path, $flags ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing, Generic.CodeAnalysis.UnusedFunctionParameter
		return @stat( substr( $path, strlen( 'perferrlogtest://' ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	public function stream_read( $count ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		self::$reads[] = $count;

		$data = (string) fread( $this->inner, $count );

		self::$returned += strlen( $data );

		return $data;
	}
	public function stream_eof() { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return feof( $this->inner );
	}
	public function stream_seek( $offset, $whence ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return 0 === fseek( $this->inner, $offset, $whence );
	}
	public function stream_tell() { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return ftell( $this->inner );
	}
	public function stream_stat() { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return fstat( $this->inner );
	}
}
