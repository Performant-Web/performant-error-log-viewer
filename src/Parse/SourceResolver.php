<?php
/**
 * Names the plugin, theme or core behind an entry, from its path (SPEC §8 F4, §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Parse;

/**
 * No name lookup, no query, no file read: the path and the running folders are enough.
 */
final class SourceResolver {

	/**
	 * Folder => type, with "/" separators and a trailing slash.
	 *
	 * @var array<string, string>
	 */
	private array $roots = array();

	/**
	 * Builds the roots of this site, or the ones a test passes.
	 *
	 * @param array<string, string>|null $roots Keys plugin, mu-plugin, theme and core; defaults to the running site.
	 */
	public function __construct( ?array $roots = null ) {
		if ( null === $roots ) {
			$roots = array(
				'plugin'    => WP_PLUGIN_DIR,
				'mu-plugin' => WPMU_PLUGIN_DIR,
				'theme'     => get_theme_root(),
				'core'      => ABSPATH,
			);
		}
		foreach ( $roots as $type => $folder ) {
			if ( '' === $folder ) {
				continue;
			}
			$folder = self::slashes( $folder );
			if ( 'core' === $type ) {
				$this->roots[ $folder . 'wp-includes/' ] = 'core';
				$this->roots[ $folder . 'wp-admin/' ]    = 'core';
				$this->roots[ $folder ]                  = 'unknown';
			} else {
				$this->roots[ $folder ] = $type;
			}
		}
		// The most specific (longest) root wins.
		uksort( $this->roots, fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
	}

	/**
	 * The source of one entry.
	 *
	 * @param string $message The entry's message.
	 * @return array{type: string, slug: string, key: string}
	 */
	public function resolve( string $message ): array {
		$path = self::path( $message );
		return null === $path ? self::source( 'unknown', '' ) : $this->resolve_path( $path );
	}

	/**
	 * The source of one bare file path (either slash style).
	 *
	 * @param string $path An absolute path.
	 * @return array{type: string, slug: string, key: string}
	 */
	public function resolve_path( string $path ): array {
		$path    = str_replace( '\\', '/', $path );
		$windows = (bool) preg_match( '~^[A-Za-z]:/~', $path );
		$subject = $windows ? strtolower( $path ) : $path;
		foreach ( $this->roots as $root => $type ) {
			$prefix = $windows ? strtolower( $root ) : $root;
			if ( 0 !== strpos( $subject, $prefix ) ) {
				continue;
			}
			if ( 'unknown' === $type || 'core' === $type ) {
				return self::source( $type, '' );
			}
			$rest = substr( $path, strlen( $root ) );
			$slug = (string) strtok( $rest, '/' );
			return '' === $slug ? self::source( 'unknown', '' ) : self::source( $type, $slug );
		}
		return self::source( 'unknown', '' );
	}

	/**
	 * The label of a source, translated.
	 *
	 * @param array{type: string, slug: string, key?: string} $source From resolve().
	 */
	public static function label( array $source ): string {
		switch ( $source['type'] ) {
			case 'plugin':
				/* translators: %s: plugin folder or file name. */
				return sprintf( __( 'Plugin: %s', 'performant-error-log-viewer' ), $source['slug'] );
			case 'theme':
				/* translators: %s: theme folder name. */
				return sprintf( __( 'Theme: %s', 'performant-error-log-viewer' ), $source['slug'] );
			case 'mu-plugin':
				/* translators: %s: must-use plugin file name. */
				return sprintf( __( 'Must-use: %s', 'performant-error-log-viewer' ), $source['slug'] );
			case 'core':
				return __( 'WordPress core', 'performant-error-log-viewer' );
			default:
				return __( 'Unknown', 'performant-error-log-viewer' );
		}
	}

	/**
	 * The first absolute path after " in " on the first line, with "/" separators.
	 *
	 * @param string $message The entry's message.
	 */
	private static function path( string $message ): ?string {
		$line = (string) strtok( $message, "\r\n" );
		if ( ! preg_match( '~ in ((?:[A-Za-z]:[\\\\/]|/).*?)(?::\d+| on line |$)~', $line, $m ) ) {
			return null;
		}
		return str_replace( '\\', '/', $m[1] );
	}

	/**
	 * A folder with "/" separators and a trailing slash.
	 *
	 * @param string $path A path.
	 */
	private static function slashes( string $path ): string {
		$path = str_replace( '\\', '/', $path );
		return preg_match( '~/$~', $path ) ? $path : $path . '/';
	}

	/**
	 * Builds the result array.
	 *
	 * @param string $type Source type.
	 * @param string $slug Folder or file name, or empty.
	 * @return array{type: string, slug: string, key: string}
	 */
	private static function source( string $type, string $slug ): array {
		return array(
			'type' => $type,
			'slug' => $slug,
			'key'  => '' === $slug ? $type : $type . ':' . $slug,
		);
	}
}
