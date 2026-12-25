<?php
/**
 * Turns an entry's first line into the key that groups repeats (SPEC §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Parse;

/**
 * The rules are one ordered list here, so each can be read with its fixture in the tests.
 * Keys are never shown: the rules only have to make repeats equal, not pretty.
 * Line numbers are kept on purpose: a different line is a different error.
 */
final class Normaliser {

	private const MEMORY_PATTERN = '/Allowed memory size of \d+ bytes exhausted \(tried to allocate \d+ bytes\)/';

	/**
	 * Rules that apply to every key, in order: pattern => replacement.
	 *
	 * @var array<string, string>
	 */
	private array $rules;

	/**
	 * Builds the rules for one request, after the filter has had its say.
	 *
	 * @param string $wordpress_folder The WordPress folder; paths under it lose the prefix.
	 */
	public function __construct( string $wordpress_folder = ABSPATH ) {
		$rules = apply_filters( 'perferrlog_normaliser_rules', self::built_in( $wordpress_folder ) );
		if ( ! is_array( $rules ) ) {
			$rules = self::built_in( $wordpress_folder );
		}
		$this->rules = self::usable( $rules );
	}

	/**
	 * The group key of one entry's message (time already removed).
	 *
	 * @param string $message First line of the entry.
	 * @return string
	 */
	public function key( string $message ): string {
		$key = $message;
		foreach ( $this->rules as $pattern => $replacement ) {
			$result = preg_replace( $pattern, $replacement, $key );
			if ( null !== $result ) {
				$key = $result;
			}
		}
		return trim( $key );
	}

	/**
	 * The built-in rules of SPEC §9, in the order they apply.
	 *
	 * @param string $wordpress_folder The WordPress folder.
	 * @return array<string, string>
	 */
	private static function built_in( string $wordpress_folder ): array {
		// Backslashes first, so a Windows folder prefix matches the same way as a Unix one.
		$rules = array( '/\\\\/' => '/' );

		$folder = str_replace( '\\', '/', $wordpress_folder );
		if ( '' !== trim( $folder, '/' ) ) {
			$folder = rtrim( $folder, '/' ) . '/';
			$rules  = $rules + array( '/' . preg_quote( $folder, '/' ) . '/' => '' );
		}

		return $rules + array(
			self::MEMORY_PATTERN => 'Allowed memory size of N bytes exhausted (tried to allocate N bytes)',
			'/0x[0-9a-fA-F]+/'   => '#',
			'/#\d+/'             => '#',
			'/\s+/'              => ' ',
		);
	}

	/**
	 * Keeps the rules whose pattern is a valid regex. A bad one from a filter is skipped quietly.
	 *
	 * @param array<mixed, mixed> $rules Rules from the filter or the built-in list.
	 * @return array<string, string>
	 */
	private static function usable( array $rules ): array {
		$usable = array();
		foreach ( $rules as $pattern => $replacement ) {
			if ( is_string( $pattern ) && is_string( $replacement ) && self::valid_pattern( $pattern ) ) {
				$usable[ $pattern ] = $replacement;
			}
		}
		return $usable;
	}

	/**
	 * Whether PCRE compiles the pattern. The handler swallows the compile warning instead of @.
	 *
	 * @param string $pattern A regex with delimiters.
	 * @return bool
	 */
	private static function valid_pattern( string $pattern ): bool {
		// Not debug code: a bad pattern from a filter must not print a warning (the issue forbids @).
		set_error_handler( static fn(): bool => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Silences the compile warning only.
		try {
			$result = preg_match( $pattern, '' );
		} finally {
			restore_error_handler();
		}
		return false !== $result;
	}
}
