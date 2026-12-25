<?php
/**
 * Asks the site's own URL whether the log can be downloaded.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Setup;

use Performant\ErrorLogViewer\Parse\EntryParser;

/**
 * One GET to the owner's own site, only when run() is called (SPEC §8 F6, §13).
 * Nothing from the log is sent: no body, no query string (SPEC §6.4).
 */
final class PublicCheck {

	public const OPTION = 'perferrlog_public_check';

	/**
	 * Public URL of the log, or '' when it is outside the web root.
	 *
	 * @param string $log_path Log path.
	 * @param string $abspath  Web root (ABSPATH).
	 * @param string $site_url Site URL.
	 */
	public static function url_for( string $log_path, string $abspath, string $site_url ): string {
		$root = rtrim( str_replace( '\\', '/', $abspath ), '/' ) . '/';
		$path = str_replace( '\\', '/', $log_path );
		if ( '/' === $root || 0 !== strpos( $path, $root ) || strlen( $path ) === strlen( $root ) ) {
			return '';
		}
		$segments = array_map( 'rawurlencode', explode( '/', substr( $path, strlen( $root ) ) ) );
		return trailingslashit( $site_url ) . implode( '/', $segments );
	}

	/**
	 * Make the request and classify the answer.
	 *
	 * @param array<string,mixed> $location Result of Log\Locator::locate().
	 * @return array{state:string,code:int,time:int,message:string}
	 */
	public static function run( array $location ): array {
		$path = isset( $location['path'] ) && is_string( $location['path'] ) ? $location['path'] : '';
		$url  = '' === $path ? '' : self::url_for( $path, ABSPATH, site_url() );
		if ( '' === $url ) {
			return self::result( 'outside', 0, '' );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = self::result( 'error', 0, $response->get_error_message() );
		} else {
			$result = self::classify( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ), (string) ( (array) wp_remote_retrieve_header( $response, 'content-length' ) )[0] );
		}
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Classify an HTTP answer.
	 *
	 * @param int    $code           Status code.
	 * @param string $body           Up to 4 KB of body.
	 * @param string $content_length Content-Length header.
	 * @return array{state:string,code:int,time:int,message:string}
	 */
	private static function classify( int $code, string $body, string $content_length ): array {
		if ( 200 === $code ) {
			if ( '' === $body ) {
				return self::result( '0' === trim( $content_length ) ? 'public' : 'not_public', $code, '' );
			}
			$parsed = EntryParser::parse( $body );
			return self::result( $parsed['format_recognised'] && $parsed['entries'] ? 'public' : 'not_public', $code, '' );
		}
		if ( in_array( $code, array( 403, 404, 410 ), true ) || ( $code >= 300 && $code < 400 ) ) {
			return self::result( 'not_public', $code, '' );
		}
		return self::result( 'error', $code, 'HTTP ' . $code );
	}

	/**
	 * Build a result.
	 *
	 * @param string $state   State.
	 * @param int    $code    Status code.
	 * @param string $message Message.
	 * @return array{state:string,code:int,time:int,message:string}
	 */
	private static function result( string $state, int $code, string $message ): array {
		return array(
			'state'   => $state,
			'code'    => $code,
			'time'    => time(),
			'message' => $message,
		);
	}

	/**
	 * The stored result, if it is less than a day old.
	 *
	 * @param int $now Current time.
	 * @return array{state:string,code:int,time:int,message:string}|null
	 */
	public static function last( int $now ): ?array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || ! isset( $stored['time'], $stored['state'] ) || $now - (int) $stored['time'] > DAY_IN_SECONDS ) {
			return null;
		}
		return array(
			'state'   => (string) $stored['state'],
			'code'    => (int) ( $stored['code'] ?? 0 ),
			'time'    => (int) $stored['time'],
			'message' => (string) ( $stored['message'] ?? '' ),
		);
	}

	/**
	 * The three fixes (SPEC §8 F6).
	 *
	 * @param string $log_path Log path.
	 * @return array{move:string,apache:string,nginx:string}
	 */
	public static function fix_lines( string $log_path ): array {
		$name = basename( str_replace( '\\', '/', $log_path ) );
		return array(
			'move'   => "define( 'WP_DEBUG_LOG', '/path/above/the/web/root/debug.log' );",
			'apache' => "<Files \"{$name}\">\n\tRequire all denied\n</Files>",
			'nginx'  => 'location ~* /' . preg_quote( $name, '/' ) . "$ {\n\tdeny all;\n}",
		);
	}
}
