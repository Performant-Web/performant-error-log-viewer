<?php
/**
 * Redact personal data from log text for the support block (SPEC §8 F9, §6.10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Support;

use Performant\ErrorLogViewer\Parse\Severity;
use Performant\ErrorLogViewer\Parse\SourceResolver;

/**
 * Replaces URLs, emails, IPs, paths and the site's logins; builds the groups part of the block.
 */
final class Redactor {

	private const MARKERS = '\[(?:url|email|ip|path|user)\]';

	/**
	 * WordPress folder, forward slashes, trailing slash.
	 *
	 * @var string
	 */
	private string $abspath;

	/**
	 * Login regex, or empty when no login is long enough.
	 *
	 * @var string
	 */
	private string $login_pattern = '';

	/**
	 * Constructor.
	 *
	 * @param string            $abspath WordPress folder.
	 * @param array<int,string> $logins  The site's user logins.
	 */
	public function __construct( string $abspath, array $logins ) {
		$this->abspath = rtrim( str_replace( '\\', '/', $abspath ), '/' ) . '/';

		$logins = array_filter( $logins, fn( $login ) => mb_strlen( (string) $login ) >= 3 );
		usort( $logins, fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		if ( $logins ) {
			$names               = implode( '|', array_map( fn( $l ) => preg_quote( (string) $l, '~' ), $logins ) );
			$edge                = '[\p{L}\p{N}_\-./]';
			$this->login_pattern = '~' . self::MARKERS . '|(?<!' . $edge . ')(?:' . $names . ')(?!' . $edge . ')~iu';
		}
	}

	/**
	 * Build from this site: one bounded users query.
	 */
	public static function for_site(): self {
		$args = array(
			'fields'  => 'user_login',
			'number'  => 1000,
			'orderby' => 'ID',
			'order'   => 'ASC',
		);
		if ( is_multisite() ) {
			$args['blog_id'] = 0;
		}
		return new self( ABSPATH, array_values( array_map( 'strval', get_users( $args ) ) ) );
	}

	/**
	 * Redact one piece of text.
	 *
	 * @param string $text Log text.
	 */
	public function redact( string $text ): string {
		$text = (string) preg_replace( '~[A-Za-z][A-Za-z0-9+.\-]*://[^\s\'"<>]+~', '[url]', $text );
		$text = (string) preg_replace( '~[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+~', '[email]', $text );
		$text = $this->ips( $text );
		$text = $this->paths( $text );
		if ( '' !== $this->login_pattern ) {
			$text = (string) preg_replace_callback(
				$this->login_pattern,
				fn( $m ) => '[' === $m[0][0] ? $m[0] : '[user]',
				$text
			);
		}
		return $text;
	}

	/**
	 * Lines for the top groups, newest first, no trace lines.
	 *
	 * @param list<array<string,mixed>> $groups Grouper groups.
	 * @param int                       $limit  Most groups to list.
	 */
	public function groups_block( array $groups, int $limit = 20 ): string {
		if ( ! $groups ) {
			return 'No errors in the part of the log read.';
		}
		$lines = array();
		foreach ( array_slice( $groups, 0, max( 0, $limit ) ) as $group ) {
			$first   = preg_split( '/\R/', (string) $group['message'], 2 );
			$first   = $first ? $first[0] : '';
			$message = mb_substr( $this->redact( $first ), 0, 1000 );
			$lines[] = sprintf(
				'%s | %s | %dx | last seen %s | %s',
				Severity::label( (string) $group['severity'] ),
				$this->source_column( $group ),
				(int) $group['count'],
				$group['last_seen'],
				$message
			);
		}
		return implode( "\n", $lines );
	}

	/**
	 * The source column of a group line; a core fatal with a found caller names the caller (SPEC §8 F11).
	 *
	 * The caller label is redacted like the message: a folder name can hold an email-like or IP-like text.
	 *
	 * @param array<string,mixed> $group Grouper group.
	 */
	private function source_column( array $group ): string {
		$label  = SourceResolver::label( $group['source'] );
		$caller = $group['caller'] ?? array();
		if ( 'found' !== ( $caller['state'] ?? '' ) || empty( $caller['source'] ) ) {
			return $label;
		}
		$text  = $this->redact( SourceResolver::label( $caller['source'] ) );
		$other = (int) ( $group['other_callers'] ?? 0 );
		if ( $other > 0 ) {
			$text .= 1 === $other ? ' and 1 other' : ' and ' . $other . ' others';
		}
		return $label . ', called from ' . $text;
	}

	/**
	 * The plain-text support block: site facts, the log summary, the newest groups (SPEC §8 F9, CORE C8).
	 *
	 * Every line is redacted, so no email, IP, URL, login or outside path is left.
	 *
	 * @param array<string,mixed>       $site   wp, php, db, server, multisite, plugin_version, window, theme, plugins.
	 * @param array<string,mixed>       $read   source, path, size, bytes_read, entries, problems.
	 * @param list<array<string,mixed>> $groups Grouper groups, newest first.
	 */
	public function support_block( array $site, array $read, array $groups ): string {
		$yes_no = static fn( $flag ) => $flag ? 'yes' : 'no';
		$lines  = array(
			'### Site',
			'WordPress: ' . $site['wp'],
			'PHP: ' . $site['php'],
			'Database: ' . $site['db'],
			'Web server: ' . $site['server'],
			'Multisite: ' . $yes_no( $site['multisite'] ),
			'Performant Error Log Viewer ' . $site['plugin_version'],
			'Read size setting: ' . size_format( (int) $site['window'], 1 ),
			'Theme: ' . $site['theme'],
			'Active plugins:',
		);
		foreach ( (array) $site['plugins'] as $plugin ) {
			$lines[] = (string) $plugin;
		}
		$lines[] = '';
		$lines[] = '### Log';
		$lines[] = 'Source: ' . $read['source'];
		$lines[] = 'Path: ' . $read['path'];
		$lines[] = 'File size: ' . size_format( (int) $read['size'], 1 );
		$lines[] = 'Bytes read: ' . (int) $read['bytes_read'];
		$lines[] = 'Entries parsed: ' . (int) $read['entries'];
		$lines[] = 'Problems: ' . ( $read['problems'] ? '' : 'none detected' );
		foreach ( (array) $read['problems'] as $problem ) {
			$lines[] = '- ' . $problem;
		}
		$lines = array_map(
			fn( $line ) => $this->redact( (string) preg_replace( '/\R/', ' ', (string) $line ) ),
			$lines
		);

		$lines[] = '';
		$lines[] = '### Errors (newest 20 groups)';
		$lines[] = $this->groups_block( $groups, 20 );
		return implode( "\n", $lines );
	}

	/**
	 * Replace IPv4 and IPv6 addresses.
	 *
	 * @param string $text Text.
	 */
	private function ips( string $text ): string {
		$octet = '(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)';
		$text  = (string) preg_replace( '~(?<![\d.])' . $octet . '(?:\.' . $octet . '){3}(?!\d|\.\d)~', '[ip]', $text );

		return (string) preg_replace_callback(
			'~(?<![0-9A-Za-z:])[0-9A-Fa-f:]{3,}(?![0-9A-Za-z])~',
			function ( $m ) {
				$candidate = rtrim( $m[0], ':' );
				$trailing  = substr( $m[0], strlen( $candidate ) );
				if ( ( str_contains( $candidate, '::' ) || substr_count( $candidate, ':' ) >= 3 )
					&& false !== filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
					return '[ip]' . $trailing;
				}
				// A trailing "::" is part of an address such as "fe80::".
				if ( str_ends_with( $m[0], '::' ) && false !== filter_var( $m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
					return '[ip]';
				}
				return $m[0];
			},
			$text
		);
	}

	/**
	 * Make absolute paths relative to WordPress, or [path] when outside it.
	 *
	 * @param string $text Text.
	 */
	private function paths( string $text ): string {
		return (string) preg_replace_callback(
			'~(?<![\w.\-/\\\\:])(?:/(?=[\w.\-])|[A-Za-z]:[\\\\/])[^\s\'"<>,;()]*~',
			function ( $m ) {
				$path  = str_replace( '\\', '/', $m[0] );
				$drive = (bool) preg_match( '~^[A-Za-z]:~', $path );
				$len   = strlen( $this->abspath );
				$same  = $drive || preg_match( '~^[A-Za-z]:~', $this->abspath )
					? 0 === strncasecmp( $path, $this->abspath, $len )
					: 0 === strncmp( $path, $this->abspath, $len );
				return $same ? substr( $path, $len ) : '[path]';
			},
			$text
		);
	}
}
