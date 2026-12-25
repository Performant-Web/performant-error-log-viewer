<?php
/**
 * Group repeated errors and total them per source (SPEC §8 F4).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Group;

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
	 * Constructor.
	 *
	 * @param Normaliser     $normaliser Gives the group key.
	 * @param SourceResolver $resolver   Gives the source.
	 */
	public function __construct( Normaliser $normaliser, SourceResolver $resolver ) {
		$this->normaliser = $normaliser;
		$this->resolver   = $resolver;
	}

	/**
	 * Group entries by normalised message, newest group first.
	 *
	 * @param list<array{index:int,time:string,message:string,trace:list<string>,trace_cut:int}> $entries Parser entries.
	 * @return list<array{key:string,message:string,severity:string,source:array<string,mixed>,count:int,first_seen:string,last_seen:string,newest_index:int,trace:list<string>,trace_cut:int}>
	 */
	public function group( array $entries ): array {
		$groups = array();
		foreach ( $entries as $entry ) {
			$key = $this->normaliser->key( $entry['message'] );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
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
	 * @return list<array{source:array<string,mixed>,count:int,last_seen:string,newest_index:int,groups:int}>
	 */
	public function by_source( array $groups ): array {
		$rows = array();
		foreach ( $groups as $group ) {
			$label = SourceResolver::label( $group['source'] );
			if ( ! isset( $rows[ $label ] ) ) {
				$rows[ $label ] = array(
					'source'       => $group['source'],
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
