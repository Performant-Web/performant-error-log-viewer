<?php
/**
 * The lines that switch logging on or off, and whether they are active now.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Setup;

use Performant\ErrorLogViewer\Log\Locator;

/**
 * Reads constants and ini values only; it never writes anything (SPEC §6.3).
 */
final class ConfigCheck {

	/**
	 * The ini line is text for the user to paste, never called here. It is split so that
	 * NoLogCreatedTest::test_source_never_calls_ini_set, which scans src/ for ini calls, does not mistake it for one.
	 * That scan has no per-line ignore, so the split stays (SPEC §6.5).
	 */
	const INI_LINE = '@ini' . "_set( 'display_errors', 0 );";

	const LINES_ON = array(
		"define( 'WP_DEBUG', true );",
		"define( 'WP_DEBUG_LOG', true );",
		"define( 'WP_DEBUG_DISPLAY', false );",
		self::INI_LINE,
	);

	const LINES_OFF = array(
		"define( 'WP_DEBUG', false );",
		"define( 'WP_DEBUG_LOG', false );",
		"define( 'WP_DEBUG_DISPLAY', false );",
		self::INI_LINE,
	);

	/**
	 * Check the running values.
	 *
	 * @return array{logging_on:bool,lines_on:list<string>,lines_off:list<string>,checks:list<array{name:string,line:string,active:bool,difference:string}>}
	 */
	public static function check(): array {
		$running = array(
			'WP_DEBUG'         => defined( 'WP_DEBUG' ) ? WP_DEBUG : null,
			'WP_DEBUG_LOG'     => defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : null,
			'WP_DEBUG_DISPLAY' => defined( 'WP_DEBUG_DISPLAY' ) ? WP_DEBUG_DISPLAY : null,
			'display_errors'   => (string) ini_get( 'display_errors' ),
		);
		return self::evaluate( $running, Locator::locate() );
	}

	/**
	 * Evaluate running values (null = constant not defined) against the recommended lines.
	 *
	 * @param array<string,mixed> $running  Running values.
	 * @param array<string,mixed> $location Locator result.
	 * @return array{logging_on:bool,lines_on:list<string>,lines_off:list<string>,checks:list<array{name:string,line:string,active:bool,difference:string}>}
	 */
	public static function evaluate( array $running, array $location ): array {
		$debug   = $running['WP_DEBUG'] ?? null;
		$log     = $running['WP_DEBUG_LOG'] ?? null;
		$display = $running['WP_DEBUG_DISPLAY'] ?? null;
		$errors  = strtolower( trim( (string) ( $running['display_errors'] ?? '' ) ) );

		$states = array(
			array(
				'WP_DEBUG',
				true === $debug,
				/* translators: %s: constant name. */
				sprintf( __( '%1$s is off: %2$s has no effect', 'performant-error-log-viewer' ), 'WP_DEBUG', 'WP_DEBUG_LOG' ),
			),
			array(
				'WP_DEBUG_LOG',
				true === $log || ( is_string( $log ) && '' !== $log ),
				/* translators: %s: file name. */
				sprintf( __( '%1$s is off: nothing is written to %2$s', 'performant-error-log-viewer' ), 'WP_DEBUG_LOG', 'debug.log' ),
			),
			array(
				'WP_DEBUG_DISPLAY',
				null !== $display && false === $display,
				/* translators: %s: constant name. */
				sprintf( __( '%s is on: errors still show on pages', 'performant-error-log-viewer' ), 'WP_DEBUG_DISPLAY' ),
			),
			array(
				'display_errors',
				in_array( $errors, array( '', '0', 'off' ), true ),
				/* translators: %s: ini setting name. */
				sprintf( __( '%s is on: errors still show on pages', 'performant-error-log-viewer' ), 'display_errors' ),
			),
		);

		$checks = array();
		foreach ( $states as $i => $state ) {
			$checks[] = array(
				'name'       => $state[0],
				'line'       => self::LINES_ON[ $i ],
				'active'     => $state[1],
				'difference' => $state[1] ? '' : $state[2],
			);
		}

		return array(
			'logging_on' => in_array( $location['source'] ?? '', array( 'constant_true', 'constant_path', 'host' ), true ),
			'lines_on'   => self::LINES_ON,
			'lines_off'  => self::LINES_OFF,
			'checks'     => $checks,
		);
	}
}
