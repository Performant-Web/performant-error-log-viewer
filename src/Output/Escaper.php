<?php
/**
 * Cleans and escapes log text before it is printed (SPEC §6.2, §8 F1, F2, §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Output;

/**
 * The one place that turns log text into safe output. Every byte of log text goes through here.
 */
final class Escaper {

	/** Bytes of one entry shown on screen (SPEC §9). */
	public const CAP = 8192;

	private const MARKER = ' (cut)';

	private const CONTROL = '/[\x{00}-\x{08}\x{0B}-\x{1F}\x{7F}\x{80}-\x{9F}]/u';

	/**
	 * Replace invalid UTF-8, control characters, then cut to the cap.
	 *
	 * @param string $text Raw log text.
	 * @param int    $cap  Maximum bytes before the cut marker.
	 */
	public static function clean( string $text, int $cap = self::CAP ): string {
		$text = self::scrubbed( $text );
		if ( strlen( $text ) <= $cap ) {
			return $text;
		}
		return mb_strcut( $text, 0, $cap, 'UTF-8' ) . self::MARKER;
	}

	/**
	 * Whether clean() would cut the text.
	 *
	 * @param string $text Raw log text.
	 * @param int    $cap  Maximum bytes before the cut marker.
	 */
	public static function was_cut( string $text, int $cap = self::CAP ): bool {
		return strlen( self::scrubbed( $text ) ) > $cap;
	}

	/**
	 * Cleaned text, escaped for an HTML text node.
	 *
	 * @param string $text Raw log text.
	 */
	public static function html( string $text ): string {
		return esc_html( self::clean( $text ) );
	}

	/**
	 * Cleaned text, escaped for the body of a textarea.
	 *
	 * @param string $text Raw log text.
	 */
	public static function textarea( string $text ): string {
		return esc_textarea( self::clean( $text ) );
	}

	/**
	 * Invalid UTF-8 and control characters replaced by U+FFFD, so the reader sees a byte was there.
	 *
	 * @param string $text Raw log text.
	 */
	private static function scrubbed( string $text ): string {
		$previous = mb_substitute_character();
		mb_substitute_character( 0xFFFD );
		try {
			$valid = mb_scrub( $text, 'UTF-8' );
		} finally {
			mb_substitute_character( $previous );
		}
		return (string) preg_replace( self::CONTROL, "\u{FFFD}", $valid );
	}
}
