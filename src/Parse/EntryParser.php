<?php
/**
 * Splits the log window into entries.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Parse;

/**
 * Header line plus continuation lines (SPEC §9). Byte-safe: no /u regex on log text,
 * and every pattern is anchored to the start of a line so a very long line costs nothing.
 * No severity, grouping or escaping here.
 */
final class EntryParser {

	public const MAX_ENTRIES     = 2000;
	public const MAX_TRACE_LINES = 200;
	public const MAX_RAW_LINES   = 200;

	private const TIME_PATTERN = '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2} [A-Za-z0-9_\/+\-]+|\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)\] /';
	private const PHP_PATTERN  = '/^PHP (?:Fatal error|Parse error|Warning|Notice|Deprecated|Recoverable fatal error|Catchable fatal error|Strict Standards):/';
	// Xdebug and "PHP Stack trace:" lines carry a time but belong to the error above.
	private const TRACE_PATTERN = '/^PHP (?:Stack trace:|\s*\d+\.)/';

	/**
	 * Parse the window text.
	 *
	 * @param string $text Text from TailReader.
	 * @return array{format_recognised:bool,entries:list<array{index:int,time:string,message:string,trace:list<string>,trace_cut:int}>,raw:list<string>,leading_partial:bool,older_dropped:int}
	 */
	public static function parse( string $text ): array {
		$result = array(
			'format_recognised' => true,
			'entries'           => array(),
			'raw'               => array(),
			'leading_partial'   => false,
			'older_dropped'     => 0,
		);
		if ( '' === $text ) {
			return $result;
		}
		$lines = explode( "\n", $text );
		if ( '' === end( $lines ) ) {
			array_pop( $lines );
		}
		$entries = array();
		$current = null;
		foreach ( $lines as $line ) {
			if ( '' !== $line && "\r" === $line[ strlen( $line ) - 1 ] ) {
				$line = substr( $line, 0, -1 );
			}
			$header = self::header( $line );
			if ( null !== $header ) {
				if ( null !== $current ) {
					$entries[] = self::finish( $current );
				}
				$current = $header + array(
					'trace'     => array(),
					'trace_cut' => 0,
				);
			} elseif ( null === $current ) {
				if ( '' !== trim( $line ) ) {
					$result['leading_partial'] = true;
				}
			} elseif ( count( $current['trace'] ) < self::MAX_TRACE_LINES ) {
				$current['trace'][] = $line;
			} else {
				++$current['trace_cut'];
			}
		}
		if ( null !== $current ) {
			$entries[] = self::finish( $current );
		}
		if ( ! $entries ) {
			$result['format_recognised'] = false;
			$result['leading_partial']   = false;
			$result['raw']               = array_map(
				static fn( string $l ): string => '' !== $l && "\r" === $l[ strlen( $l ) - 1 ] ? substr( $l, 0, -1 ) : $l,
				array_slice( $lines, -self::MAX_RAW_LINES )
			);
			return $result;
		}
		$result['older_dropped'] = max( 0, count( $entries ) - self::MAX_ENTRIES );
		$entries                 = array_reverse( array_slice( $entries, -self::MAX_ENTRIES ) );
		foreach ( $entries as $i => &$entry ) {
			$entry = array( 'index' => $i ) + $entry;
		}
		unset( $entry );
		$result['entries'] = $entries;
		return $result;
	}

	/**
	 * The time and message when $line starts an entry, else null.
	 *
	 * @param string $line One line, no line end.
	 * @return array{time:string,message:string}|null
	 */
	private static function header( string $line ): ?array {
		if ( '[' === ( $line[0] ?? '' ) && 1 === preg_match( self::TIME_PATTERN, $line, $m ) ) {
			$message = substr( $line, strlen( $m[0] ) );
			if ( 1 === preg_match( self::TRACE_PATTERN, $message ) ) {
				return null;
			}
			return array(
				'time'    => $m[1],
				'message' => $message,
			);
		}
		if ( 'P' === ( $line[0] ?? '' ) && 1 === preg_match( self::PHP_PATTERN, $line ) ) {
			return array(
				'time'    => '',
				'message' => $line,
			);
		}
		return null;
	}

	/**
	 * Drop trailing blank trace lines.
	 *
	 * @param array{time:string,message:string,trace:list<string>,trace_cut:int} $entry Entry in progress.
	 * @return array{time:string,message:string,trace:list<string>,trace_cut:int}
	 */
	private static function finish( array $entry ): array {
		while ( $entry['trace'] && '' === trim( end( $entry['trace'] ) ) && 0 === $entry['trace_cut'] ) {
			array_pop( $entry['trace'] );
		}
		return $entry;
	}
}
