<?php
/**
 * A stream wrapper for a file no user can read, whoever runs the tests.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests\Support;

// phpcs:disable WordPress.WP.AlternativeFunctions, Generic.CodeAnalysis.UnusedFunctionParameter -- Stream wrapper methods take PHP's fixed signatures.
/**
 * PHP lets root read any plain file, so chmod 0 cannot make a file unreadable in the dev image.
 * This wrapper reports a regular file with no permission bits, which is_readable() refuses for everyone.
 */
final class UnreadableStream {

	/**
	 * Regular file, mode 0000.
	 */
	private const MODE_REGULAR_NO_ACCESS = 0100000;

	/**
	 * Stream context, declared so PHP 8.2+ does not warn about a dynamic property.
	 *
	 * @var resource|null
	 */
	public $context;

	public function url_stat( $path, $flags ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return array(
			'mode' => self::MODE_REGULAR_NO_ACCESS,
			'size' => 0,
			'uid'  => 0,
			'gid'  => 0,
		);
	}
	public function stream_open( $path, $mode, $options, &$opened ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return false;
	}
}
