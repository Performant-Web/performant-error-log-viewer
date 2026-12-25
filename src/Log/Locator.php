<?php
/**
 * Finds the file PHP writes errors to, and why.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Log;

/**
 * The path is always PHP's own `error_log` setting, never anything from a request (SPEC §6.6).
 */
final class Locator {

	/**
	 * Locate the log from the running values.
	 *
	 * @return array{source:string,path:string,folder:string,state:string}
	 */
	public static function locate(): array {
		$constant = defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : null;
		return self::resolve( $constant, (string) ini_get( 'error_log' ), defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '' );
	}

	/**
	 * Work out source and state from the three values.
	 *
	 * @param mixed  $wp_debug_log WP_DEBUG_LOG, or null when not defined.
	 * @param string $ini_error_log The error_log ini value.
	 * @param string $content_dir  WP_CONTENT_DIR.
	 * @return array{source:string,path:string,folder:string,state:string}
	 */
	public static function resolve( $wp_debug_log, string $ini_error_log, string $content_dir ): array {
		if ( '' === $ini_error_log ) {
			return self::result( 'none', '', 'not_configured' );
		}
		if ( 'syslog' === $ini_error_log ) {
			return self::result( 'syslog', '', 'syslog' );
		}

		$source = 'host';
		if ( true === $wp_debug_log && self::same( $ini_error_log, $content_dir . '/debug.log' ) ) {
			$source = 'constant_true';
		} elseif ( is_string( $wp_debug_log ) && '' !== $wp_debug_log && self::same( $ini_error_log, $wp_debug_log ) ) {
			$source = 'constant_path';
		}

		return self::result( $source, $ini_error_log, self::state( $ini_error_log ) );
	}

	/**
	 * Build the result array.
	 *
	 * @param string $source Source.
	 * @param string $path   Path.
	 * @param string $state  State.
	 * @return array{source:string,path:string,folder:string,state:string}
	 */
	private static function result( string $source, string $path, string $state ): array {
		return array(
			'source' => $source,
			'path'   => $path,
			'folder' => '' === $path ? '' : dirname( $path ),
			'state'  => $state,
		);
	}

	/**
	 * Compare two paths with forward slashes.
	 *
	 * @param string $a Path.
	 * @param string $b Path.
	 */
	private static function same( string $a, string $b ): bool {
		return str_replace( '\\', '/', $a ) === str_replace( '\\', '/', $b );
	}

	/**
	 * State of a file path, without raising warnings.
	 *
	 * @param string $path Path.
	 */
	private static function state( string $path ): string {
		if ( ! self::allowed_by_open_basedir( $path ) ) {
			return 'unreadable';
		}
		clearstatcache( true, $path );
		if ( ! file_exists( $path ) ) {
			return 'missing';
		}
		if ( ! is_file( $path ) ) {
			return 'not_a_file';
		}
		return is_readable( $path ) ? 'ok' : 'unreadable';
	}

	/**
	 * Whether open_basedir (if set) allows the path.
	 *
	 * @param string $path Path.
	 */
	private static function allowed_by_open_basedir( string $path ): bool {
		$basedir = (string) ini_get( 'open_basedir' );
		if ( '' === $basedir ) {
			return true;
		}
		$path = str_replace( '\\', '/', $path );
		foreach ( explode( PATH_SEPARATOR, $basedir ) as $allowed ) {
			$allowed = rtrim( str_replace( '\\', '/', $allowed ), '/' );
			if ( '' !== $allowed && ( $path === $allowed || str_starts_with( $path, $allowed . '/' ) ) ) {
				return true;
			}
		}
		return false;
	}
}
