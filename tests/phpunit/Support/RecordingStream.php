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
		$this->inner = fopen( substr( $path, strlen( 'perferrlogtest://' ) ), 'rb' );
		return false !== $this->inner;
	}
	public function stream_read( $count ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		self::$reads[] = $count;
		return fread( $this->inner, $count );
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
