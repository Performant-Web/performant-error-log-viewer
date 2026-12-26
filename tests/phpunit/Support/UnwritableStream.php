<?php
/**
 * A stream wrapper for a file no user can write, root included.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests\Support;

// phpcs:disable WordPress.WP.AlternativeFunctions, Generic.CodeAnalysis.UnusedFunctionParameter -- Stream wrapper methods take PHP's fixed signatures.
/**
 * PHP's root shortcut in is_writable() applies only to plain files, so a wrapper file with mode 0444 is
 * not writable even when the tests run as root (the dev image). This is the twin of UnreadableStream.
 */
final class UnwritableStream {

	/**
	 * Regular file, mode 0444 (read for all, write for no one).
	 */
	private const MODE_REGULAR_READ_ONLY = 0100444;

	/**
	 * Stream context, declared so PHP 8.2+ does not warn about a dynamic property.
	 *
	 * @var resource|null
	 */
	public $context;

	public function url_stat( $path, $flags ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return array(
			'mode' => self::MODE_REGULAR_READ_ONLY,
			'size' => 0,
			'uid'  => 0,
			'gid'  => 0,
		);
	}

	public function stream_open( $path, $mode, $options, &$opened ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return false;
	}
}
