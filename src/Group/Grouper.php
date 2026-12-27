<?php
/**
 * Group repeated errors and total them per source (SPEC §8 F4).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Group;

use Performant\ErrorLogViewer\Parse\CallerResolver;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\Severity;
use Performant\ErrorLogViewer\Parse\SourceResolver;

/**
 * Builds groups from parsed entries (newest first, as EntryParser lists them).
 */
final class Grouper {

	/**
	 * Message normaliser.
	 *
	 * @var Normaliser
	 */
	private Normaliser $normaliser;

	/**
	 * Source resolver.
	 *
	 * @var SourceResolver
	 */
	private SourceResolver $resolver;

	/**
	 * Caller resolver.
	 *
	 * @var CallerResolver
	 */
	private CallerResolver $callers;

	/**
	 * Constructor.
	 *
	 * @param Normaliser          $normaliser Gives the group key.
	 * @param SourceResolver      $resolver   Gives the source.
	 * @param CallerResolver|null $callers    Gives the caller; built from the resolver when null.
	 */
	public function __construct( Normaliser $normaliser, SourceResolver $resolver, ?CallerResolver $callers = null ) {
		$this->normaliser = $normaliser;
		$this->resolver   = $resolver;
		$this->callers    = $callers ?? new CallerResolver( $resolver );
	}

	/**
	 * The label of a by_source() row; a core fatal counted under its caller says so.
	 *
	 * @param array{source:array{type:string,slug:string,key?:string},via_core?:bool} $row A by_source() row.
	 */
	public static function row_label( array $row ): string {
		$label = SourceResolver::label( $row['source'] );
		if ( empty( $row['via_core'] ) ) {
			return $label;
		}
		/* translators: %s: plugin, theme or must-use label. */
		return sprintf( __( '%s (via core)', 'performant-error-log-viewer' ), $label );
	}

	/**
	 * Group entries by normalised message, newest group first.
	 *
	 * @param list<array{index:int,time:string,message:string,trace:list<string>,trace_cut:int}> $entries Parser entries.
	 * @return list<array{key:string,message:string,severity:string,source:array<string,mixed>,count:int,first_seen:string,last_seen:string,newest_index:int,trace:list<string>,trace_cut:int,caller:array{state:string,source:?array<string,mixed>},other_callers:int}>
	 */
	public function group( array $entries ): array {
		$groups  = array();
		$callers = array();
		foreach ( $entries as $entry ) {
			$key = $this->normaliser->key( $entry['message'] );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ]  = array(
					'key'          => $key,
					'message'      => $entry['message'],
					'severity'     => Severity::of( $entry['message'] ),
					'source'       => $this->resolver->resolve( $entry['message'] ),
					'count'        => 0,
					'first_seen'   => '',
					'last_seen'    => $entry['time'],
					'newest_index' => $entry['index'],
					'trace'        => $entry['trace'],
					'trace_cut'    => $entry['trace_cut'],
				);
				$callers[ $key ] = array();
			}
			$caller = $this->callers->caller( $entry, $groups[ $key ]['source'] );
			if ( 0 === $groups[ $key ]['count'] ) {
				$groups[ $key ]['caller']        = $caller;
				$groups[ $key ]['other_callers'] = 0;
			}
			if ( 'found' === $caller['state'] ) {
				// Newest first: the first caller found is the newest one's.
				if ( 'found' !== $groups[ $key ]['caller']['state'] ) {
					$groups[ $key ]['caller'] = $caller;
				}
				$callers[ $key ][ (string) ( $caller['source']['key'] ?? '' ) ] = true;

				$groups[ $key ]['other_callers'] = count( $callers[ $key ] ) - 1;
			}
			++$groups[ $key ]['count'];
			// Entries run newest first, so the last one seen is the oldest.
			$groups[ $key ]['first_seen'] = $entry['time'];
		}
		$groups = array_values( $groups );
		usort( $groups, fn( $a, $b ) => $a['newest_index'] <=> $b['newest_index'] );
		return $groups;
	}

	/**
	 * Total groups per source, newest first.
	 *
	 * @param list<array<string,mixed>> $groups Output of group().
	 * @return list<array{source:array<string,mixed>,count:int,last_seen:string,newest_index:int,groups:int,via_core:bool}>
	 */
	public function by_source( array $groups ): array {
		$rows = array();
		foreach ( $groups as $group ) {
			$via    = 'found' === ( $group['caller']['state'] ?? '' );
			$source = $via ? $group['caller']['source'] : $group['source'];
			$label  = $via ? 'via-core:' . ( $source['key'] ?? '' ) : SourceResolver::label( $source );
			if ( ! isset( $rows[ $label ] ) ) {
				$rows[ $label ] = array(
					'source'       => $source,
					'via_core'     => $via,
					'count'        => 0,
					'last_seen'    => '',
					'newest_index' => PHP_INT_MAX,
					'groups'       => 0,
				);
			}
			$rows[ $label ]['count'] += $group['count'];
			++$rows[ $label ]['groups'];
			if ( $group['newest_index'] < $rows[ $label ]['newest_index'] ) {
				$rows[ $label ]['newest_index'] = $group['newest_index'];
				$rows[ $label ]['last_seen']    = $group['last_seen'];
			}
		}
		$rows = array_values( $rows );
		usort( $rows, fn( $a, $b ) => $a['newest_index'] <=> $b['newest_index'] );
		return $rows;
	}
}
