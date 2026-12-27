<?php
/**
 * Filter, search and page the groups (SPEC §8 F5).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Group;

use Performant\ErrorLogViewer\Parse\Severity;

/**
 * Sanitises the filter values from the URL and applies them to the groups.
 */
final class Filter {

	public const PER_PAGE = 50;

	private const SEVERITIES = array( 'fatal', 'warning', 'notice', 'deprecated', 'database', 'other' );

	private const MAX_SEARCH = 200;

	/**
	 * Grouper, for the per-source view.
	 *
	 * @var Grouper
	 */
	private Grouper $grouper;

	/**
	 * Constructor.
	 *
	 * @param Grouper $grouper Totals the filtered groups per source.
	 */
	public function __construct( Grouper $grouper ) {
		$this->grouper = $grouper;
	}

	/**
	 * Clean the raw request values; anything unknown becomes empty.
	 *
	 * @param array<string,mixed>       $raw    Request values (slashed, as $_GET is).
	 * @param list<array<string,mixed>> $groups Groups read, the allow-list for source.
	 * @return array{severity:string,source:string,s:string,view:string,paged:int}
	 */
	public function sanitize( array $raw, array $groups ): array {
		$value = static fn( string $name ): string => isset( $raw[ $name ] ) && is_scalar( $raw[ $name ] )
			? (string) wp_unslash( $raw[ $name ] )
			: '';

		$severity = $value( 'severity' );
		if ( ! in_array( $severity, self::SEVERITIES, true ) ) {
			$severity = '';
		}

		$source = $value( 'source' );
		$keys   = array();
		foreach ( $groups as $group ) {
			$keys[ self::source_key( $group ) ] = true;
		}
		if ( '' === $source || ! isset( $keys[ $source ] ) ) {
			$source = '';
		}

		return array(
			'severity' => $severity,
			'source'   => $source,
			's'        => mb_substr( sanitize_text_field( $value( 's' ) ), 0, self::MAX_SEARCH, 'UTF-8' ),
			'view'     => 'sources' === $value( 'view' ) ? 'sources' : 'groups',
			'paged'    => max( 1, (int) $value( 'paged' ) ),
		);
	}

	/**
	 * Filter, then page, the groups (or the per-source rows).
	 *
	 * @param list<array<string,mixed>> $groups Output of Grouper::group().
	 * @param array<string,mixed>       $args   Output of sanitize().
	 * @return array{rows:list<array<string,mixed>>,total:int,paged:int,pages:int,filtered:bool}
	 */
	public function apply( array $groups, array $args ): array {
		$severity = (string) ( $args['severity'] ?? '' );
		$source   = (string) ( $args['source'] ?? '' );
		$search   = (string) ( $args['s'] ?? '' );

		$kept = array_values(
			array_filter(
				$groups,
				fn( $g ) => $this->matches( $g, $severity, $source, $search )
			)
		);
		if ( 'sources' === ( $args['view'] ?? '' ) ) {
			$kept = $this->grouper->by_source( $kept );
		}

		$total = count( $kept );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( max( 1, (int) ( $args['paged'] ?? 1 ) ), $pages );

		return array(
			'rows'     => array_slice( $kept, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE ),
			'total'    => $total,
			'paged'    => $paged,
			'pages'    => $pages,
			'filtered' => '' !== $severity || '' !== $source || '' !== $search,
		);
	}

	/**
	 * The source filter key of a group (SPEC §8 F11): a core fatal with a found caller is under that caller.
	 *
	 * @param array<string,mixed> $group One group.
	 */
	public static function source_key( array $group ): string {
		$caller = $group['caller']['source']['key'] ?? '';
		if ( 'found' === ( $group['caller']['state'] ?? '' ) && '' !== $caller ) {
			return 'via-core:' . (string) $caller;
		}
		return (string) $group['source']['key'];
	}

	/**
	 * Whether a group passes severity, source and search.
	 *
	 * @param array<string,mixed> $group    One group.
	 * @param string              $severity Severity choice or ''.
	 * @param string              $source   Source key or ''.
	 * @param string              $search   Plain text or ''.
	 */
	private function matches( array $group, string $severity, string $source, string $search ): bool {
		if ( '' !== $severity ) {
			$own = $group['severity'];
			$ok  = 'fatal' === $severity ? ( Severity::FATAL === $own || Severity::PARSE === $own ) : $own === $severity;
			if ( ! $ok ) {
				return false;
			}
		}
		if ( '' !== $source && self::source_key( $group ) !== $source ) {
			return false;
		}
		if ( '' === $search ) {
			return true;
		}
		foreach ( array_merge( array( $group['message'] ), $group['trace'] ) as $text ) {
			if ( false !== mb_stripos( (string) $text, $search, 0, 'UTF-8' ) ) {
				return true;
			}
		}
		return false;
	}
}
