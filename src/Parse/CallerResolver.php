<?php
/**
 * Names the plugin, theme or must-use plugin that called into core on a fatal (SPEC §8 F11, §9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Parse;

/**
 * Walks the stored trace (at most 200 lines) only: no query, no file read, no name lookup.
 */
final class CallerResolver {

	/**
	 * Source resolver, shared with the grouper so the matching rules live in one place.
	 *
	 * @var SourceResolver
	 */
	private SourceResolver $sources;

	/**
	 * Constructor.
	 *
	 * @param SourceResolver $sources Resolver for paths.
	 */
	public function __construct( SourceResolver $sources ) {
		$this->sources = $sources;
	}

	/**
	 * The caller of an entry whose source is core.
	 *
	 * @param array{trace?: list<string>, trace_cut?: int} $entry  An EntryParser entry.
	 * @param array{type: string}                          $source Its SourceResolver::resolve() result.
	 * @return array{state: string, source: ?array{type: string, slug: string, key: string}} State is not-core, found, cut or none.
	 */
	public function caller( array $entry, array $source ): array {
		if ( 'core' !== $source['type'] ) {
			return array(
				'state'  => 'not-core',
				'source' => null,
			);
		}
		foreach ( $entry['trace'] ?? array() as $line ) {
			$path = self::frame_path( $line );
			if ( null === $path ) {
				continue;
			}
			$found = $this->sources->resolve_path( $path );
			if ( in_array( $found['type'], array( 'plugin', 'theme', 'mu-plugin' ), true ) ) {
				return array(
					'state'  => 'found',
					'source' => $found,
				);
			}
		}
		return array(
			'state'  => ( $entry['trace_cut'] ?? 0 ) > 0 ? 'cut' : 'none',
			'source' => null,
		);
	}

	/**
	 * The file path of one trace line, or null when it has none.
	 *
	 * @param string $line A stored trace line.
	 */
	private static function frame_path( string $line ): ?string {
		$line = preg_replace( '~^\[[^\]]*\]\s+~', '', trim( $line ) );
		$line = str_replace( '\\', '/', (string) $line );
		if ( preg_match( '~^#\d+\s+((?:[A-Za-z]:/|/).*?)\(\d+\):~', $line, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~^PHP\s+\d+\.\s.*?\s((?:[A-Za-z]:/|/).*):\d+$~', $line, $m ) ) {
			return $m[1];
		}
		return null;
	}
}
