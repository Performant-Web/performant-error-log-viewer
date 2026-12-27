<?php
/**
 * The Error Log screen's results: filter bar, table, no-match sentence and page links (SPEC §8 F4, F5, F10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Log\TailReader;
use Performant\ErrorLogViewer\Output\Escaper;
use Performant\ErrorLogViewer\Parse\Severity;
use Performant\ErrorLogViewer\Parse\SourceResolver;

/**
 * Prints only values that Group\Filter has sanitised; log text goes through Escaper (SPEC §6.2, §13).
 */
final class FilterBar {

	/** Pages linked on each side of the current one. */
	private const AROUND = 2;

	/**
	 * Print the form, then the table or the empty sentence, then the page links.
	 *
	 * @param array<string,mixed> $m View model from LogScreen::build(), state ok.
	 */
	public static function print_results( array $m ): void {
		$args = $m['args'];
		$page = $m['page'];
		self::print_form( $args, $m['shown'], (int) $m['window'] );
		if ( 0 === $page['total'] ) {
			$text = $page['filtered']
				/* translators: %s: size of the part of the log read. */
				? sprintf( esc_html__( 'No match in the part of the log read (%s).', 'performant-error-log-viewer' ), esc_html( (string) size_format( (int) $m['bytes'] ) ) )
				: esc_html__( 'No errors logged yet', 'performant-error-log-viewer' );
			echo '<div class="notice notice-info inline"><p>' . $text . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			return;
		}
		if ( 'sources' === $args['view'] ) {
			self::print_sources( $page['rows'] );
		} else {
			self::print_groups( $page['rows'] );
		}
		self::print_pages( $args, (int) $page['paged'], (int) $page['pages'], (int) $m['window'] );
	}

	/**
	 * The GET form, each field with a visible label. Works without JavaScript.
	 *
	 * @param array<string,mixed>  $args    Sanitised filter values.
	 * @param array<string,string> $sources Source key => label.
	 * @param int                  $window  Bytes read at most.
	 */
	private static function print_form( array $args, array $sources, int $window ): void {
		$severities = array(
			''           => __( 'All', 'performant-error-log-viewer' ),
			'fatal'      => __( 'Fatal', 'performant-error-log-viewer' ),
			'warning'    => __( 'Warning', 'performant-error-log-viewer' ),
			'notice'     => __( 'Notice', 'performant-error-log-viewer' ),
			'deprecated' => __( 'Deprecated', 'performant-error-log-viewer' ),
			'database'   => __( 'Database', 'performant-error-log-viewer' ),
			'other'      => __( 'Other', 'performant-error-log-viewer' ),
		);
		$views      = array(
			'groups'  => __( 'Errors', 'performant-error-log-viewer' ),
			'sources' => __( 'By plugin', 'performant-error-log-viewer' ),
		);
		$windows    = array(
			'1' => __( 'Last 1 MB', 'performant-error-log-viewer' ),
			'4' => __( 'Last 4 MB', 'performant-error-log-viewer' ),
		);
		echo '<form method="get" action="' . esc_url( (string) strtok( LogScreen::screen_url(), '?' ) ) . '" class="perferrlog-filter"><input type="hidden" name="page" value="' . esc_attr( LogScreen::SLUG ) . '" />';
		wp_nonce_field( 'perferrlog_window', '_wpnonce', false );
		self::select( 'severity', __( 'Severity', 'performant-error-log-viewer' ), $severities, (string) $args['severity'] );
		self::select( 'source', __( 'Source', 'performant-error-log-viewer' ), array( '' => __( 'All', 'performant-error-log-viewer' ) ) + $sources, (string) $args['source'] );
		echo ' <label for="perferrlog-s">' . esc_html__( 'Search', 'performant-error-log-viewer' ) . '</label> <input type="search" id="perferrlog-s" name="s" value="' . esc_attr( (string) $args['s'] ) . '" />';
		self::select( 'view', __( 'View', 'performant-error-log-viewer' ), $views, (string) $args['view'] );
		self::select( 'window', __( 'Read size', 'performant-error-log-viewer' ), $windows, self::window_key( $window ) );
		echo ' <button type="submit" class="button">' . esc_html__( 'Filter', 'performant-error-log-viewer' ) . '</button></form>';
	}

	/**
	 * One labelled select.
	 *
	 * @param string                   $name     Field name.
	 * @param string                   $label    Visible label.
	 * @param array<int|string,string> $options  Value => label.
	 * @param string                   $selected Current value.
	 */
	private static function select( string $name, string $label, array $options, string $selected ): void {
		echo ' <label for="perferrlog-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label> <select id="perferrlog-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $selected, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Print the groups table.
	 *
	 * @param list<array<string,mixed>> $rows Groups, newest first.
	 */
	private static function print_groups( array $rows ): void {
		self::open_table(
			__( 'Logged errors, newest first', 'performant-error-log-viewer' ),
			array(
				__( 'Severity', 'performant-error-log-viewer' ),
				__( 'Message', 'performant-error-log-viewer' ),
				__( 'Source', 'performant-error-log-viewer' ),
				__( 'Count', 'performant-error-log-viewer' ),
				__( 'First seen', 'performant-error-log-viewer' ),
				__( 'Last seen', 'performant-error-log-viewer' ),
			)
		);
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( Severity::label( $row['severity'] ) ) . '</td><td>' . Escaper::html( $row['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::html.
			if ( $row['trace'] ) {
				echo '<details><summary>' . esc_html__( 'Stack trace', 'performant-error-log-viewer' ) . '</summary><pre>' . Escaper::html( implode( "\n", $row['trace'] ) ) . '</pre></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::html.
			}
			echo '</td><td>' . esc_html( SourceResolver::label( $row['source'] ) ) . self::caller_line( $row ) . '</td><td>' . (int) $row['count'] . '</td><td>' . Escaper::html( $row['first_seen'] ) . '</td><td>' . Escaper::html( $row['last_seen'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::html.
		}
		echo '</tbody></table>';
	}

	/**
	 * The "Called from" block under the source of a core fatal (F11); empty when there is nothing to say.
	 *
	 * @param array<string,mixed> $row A group.
	 */
	private static function caller_line( array $row ): string {
		$state = $row['caller']['state'] ?? 'none';
		if ( 'cut' === $state ) {
			return '<br><span class="perferrlog-caller">' . esc_html__( 'Caller not found in the first 200 trace lines', 'performant-error-log-viewer' ) . '</span>';
		}
		if ( 'found' !== $state ) {
			return '';
		}
		$label = Escaper::html( SourceResolver::label( $row['caller']['source'] ) );
		$other = (int) ( $row['other_callers'] ?? 0 );
		if ( $other > 0 ) {
			/* translators: 1: caller label, already escaped, 2: number of other callers. */
			$text = sprintf( esc_html( _n( 'Called from: %1$s, and %2$d other caller', 'Called from: %1$s, and %2$d other callers', $other, 'performant-error-log-viewer' ) ), $label, $other );
		} else {
			/* translators: %s: caller label, already escaped. */
			$text = sprintf( esc_html__( 'Called from: %s', 'performant-error-log-viewer' ), $label );
		}
		return '<br><span class="perferrlog-caller">' . $text . '</span>';
	}

	/**
	 * Print the by-plugin table: one row per source, newest first (F4).
	 *
	 * @param list<array{source:array{type:string,slug:string,key?:string},via_core?:bool,count:int,groups:int,last_seen:string}> $rows Output of Grouper::by_source().
	 */
	private static function print_sources( array $rows ): void {
		self::open_table(
			__( 'Errors by plugin, newest first', 'performant-error-log-viewer' ),
			array(
				__( 'Source', 'performant-error-log-viewer' ),
				__( 'Errors', 'performant-error-log-viewer' ),
				__( 'Error groups', 'performant-error-log-viewer' ),
				__( 'Last seen', 'performant-error-log-viewer' ),
			)
		);
		foreach ( $rows as $row ) {
			echo '<tr><td>' . Escaper::html( Grouper::row_label( $row ) ) . '</td><td>' . (int) $row['count'] . '</td><td>' . (int) $row['groups'] . '</td><td>' . Escaper::html( $row['last_seen'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::html.
		}
		echo '</tbody></table>';
	}

	/**
	 * Open a table with a caption and column heads.
	 *
	 * @param string   $caption Screen-reader caption.
	 * @param string[] $heads   Column heads.
	 */
	private static function open_table( string $caption, array $heads ): void {
		echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html( $caption ) . '</caption><thead><tr>';
		foreach ( $heads as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * Page links carrying the sanitised filter, so it survives paging (F5).
	 * Built here rather than with paginate_links(), which copies the raw request (and its nonce) into every link.
	 *
	 * @param array<string,mixed> $args   Sanitised filter values.
	 * @param int                 $paged  Current page.
	 * @param int                 $pages  Page count.
	 * @param int                 $window Bytes read at most.
	 */
	private static function print_pages( array $args, int $paged, int $pages, int $window ): void {
		if ( $pages < 2 ) {
			return;
		}
		$query = array(
			'severity' => $args['severity'],
			'source'   => $args['source'],
			's'        => $args['s'],
			'view'     => $args['view'],
			'window'   => self::window_key( $window ),
		);
		/* translators: 1: current page, 2: page count. */
		echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'performant-error-log-viewer' ), $paged, $pages ) ) . '</span> <span class="pagination-links">';
		$gap = false;
		for ( $n = 1; $n <= $pages; $n++ ) {
			if ( 1 !== $n && $pages !== $n && abs( $n - $paged ) > self::AROUND ) {
				echo $gap ? '' : '<span class="page-numbers dots">&hellip;</span> ';
				$gap = true;
				continue;
			}
			$gap = false;
			if ( $n === $paged ) {
				echo '<span aria-current="page" class="page-numbers current">' . (int) $n . '</span> ';
				continue;
			}
			$url = LogScreen::screen_url( $query + array( 'paged' => $n ) );
			echo '<a class="page-numbers" href="' . esc_url( $url ) . '">' . (int) $n . '</a> ';
		}
		echo '</span></div></div>';
	}

	/**
	 * The form value for a window: "4" for 4 MB, else "1".
	 *
	 * @param int $window Bytes.
	 */
	private static function window_key( int $window ): string {
		return TailReader::MAX_WINDOW === $window ? '4' : '1';
	}
}
