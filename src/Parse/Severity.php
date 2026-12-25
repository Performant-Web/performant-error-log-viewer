<?php
/**
 * The severity of an entry, from the prefix of its message (SPEC §8 F1, F5, F10, §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Parse;

/**
 * Matching is case-sensitive: PHP and WordPress write these prefixes exactly, and a
 * line that merely mentions "warning" in its text should not be filed as one.
 */
final class Severity {

	public const FATAL      = 'fatal';
	public const PARSE      = 'parse';
	public const WARNING    = 'warning';
	public const NOTICE     = 'notice';
	public const DEPRECATED = 'deprecated';
	public const DATABASE   = 'database';
	public const OTHER      = 'other';

	/**
	 * Prefix => severity. Checked in this order.
	 *
	 * @var array<string, string>
	 */
	private const PREFIXES = array(
		'PHP Fatal error'             => self::FATAL,
		'PHP Recoverable fatal error' => self::FATAL,
		'PHP Catchable fatal error'   => self::FATAL,
		'PHP Parse error'             => self::PARSE,
		'PHP Warning'                 => self::WARNING,
		'PHP Notice'                  => self::NOTICE,
		'PHP Deprecated'              => self::DEPRECATED,
		'WordPress database error'    => self::DATABASE,
	);

	/**
	 * The severity of a message. Anything not listed is Other, including PHP Strict Standards,
	 * which PHP 8.0 (the plugin's minimum) no longer raises.
	 *
	 * @param string $message The entry's message.
	 */
	public static function of( string $message ): string {
		$text = ltrim( $message, ' ' );
		foreach ( self::PREFIXES as $prefix => $severity ) {
			if ( ! str_starts_with( $text, $prefix ) ) {
				continue;
			}
			// The prefix must end where PHP's own punctuation or a space does, so "PHP Warnings" is not a warning.
			$next = (string) substr( $text, strlen( $prefix ), 1 );
			if ( '' === $next || ':' === $next || ' ' === $next ) {
				return $severity;
			}
		}
		return self::OTHER;
	}

	/**
	 * The word the screen shows for a severity, translated. Unknown values read as Other.
	 *
	 * @param string $severity One of the constants above.
	 */
	public static function label( string $severity ): string {
		switch ( $severity ) {
			case self::FATAL:
				return __( 'Fatal', 'performant-error-log-viewer' );
			case self::PARSE:
				return __( 'Parse error', 'performant-error-log-viewer' );
			case self::WARNING:
				return __( 'Warning', 'performant-error-log-viewer' );
			case self::NOTICE:
				return __( 'Notice', 'performant-error-log-viewer' );
			case self::DEPRECATED:
				return __( 'Deprecated', 'performant-error-log-viewer' );
			case self::DATABASE:
				return __( 'Database', 'performant-error-log-viewer' );
			default:
				return __( 'Other', 'performant-error-log-viewer' );
		}
	}
}
