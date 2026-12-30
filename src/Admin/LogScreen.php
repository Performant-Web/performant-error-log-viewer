<?php
/**
 * Tools → Error Log: the groups table, the summary line, the filter bar and every read state (SPEC §8 F1, F2, F4, F5, F8, F10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

use Performant\ErrorLogViewer\Group\Filter;
use Performant\ErrorLogViewer\Group\Grouper;
use Performant\ErrorLogViewer\Log\Locator;
use Performant\ErrorLogViewer\Log\TailReader;
use Performant\ErrorLogViewer\Output\Escaper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Setup\ConfigCheck;

/**
 * Reads nothing until the capability check has passed. Every byte of log text goes through Escaper (SPEC §6.2).
 */
final class LogScreen {

	public const SLUG = 'perferrlog';

	public const GUIDE_URL = 'https://performantweb.com/guides';

	/**
	 * Whether the current user may see the log: super administrators on a network, else administrators (SPEC §6.7).
	 */
	public static function can_view(): bool {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * The screen's URL: Network Admin → Settings on a network, Tools otherwise (SPEC §9, §11).
	 *
	 * @param array<string,scalar> $args Query args to add.
	 */
	public static function screen_url( array $args = array() ): string {
		$base = is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'tools.php' );
		return add_query_arg( rawurlencode_deep( array( 'page' => self::SLUG ) + $args ), $base );
	}

	/**
	 * Add Network Admin → Settings → Error Log. Super administrators only (SPEC §11).
	 */
	public static function register_network_menu(): void {
		add_submenu_page(
			'settings.php',
			__( 'Error Log', 'performant-error-log-viewer' ),
			__( 'Error Log', 'performant-error-log-viewer' ),
			'manage_network_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Add Tools → Error Log. Not on a network: there it lives in the network admin.
	 */
	public static function register_menu(): void {
		if ( is_multisite() ) {
			return;
		}
		add_management_page(
			__( 'Error Log', 'performant-error-log-viewer' ),
			__( 'Error Log', 'performant-error-log-viewer' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! self::can_view() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-error-log-viewer' ), '', array( 'response' => 403 ) );
		}
		$settled  = OwnLogView::settle();
		$location = Locator::locate();
		echo '<div class="wrap"><h1>' . esc_html__( 'Error Log', 'performant-error-log-viewer' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view that changes nothing.
		if ( isset( $_GET['perferrlog_action'] ) && 'support' === $_GET['perferrlog_action'] ) {
			SupportView::print_support( $location );
			echo '</div>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view that changes nothing.
		if ( isset( $_GET['perferrlog_action'] ) && 'confirm_clear' === $_GET['perferrlog_action'] && ClearView::print_confirm_clear( $location['path'] ) ) {
			echo '</div>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view that changes nothing.
		if ( isset( $_GET['perferrlog_action'] ) && 'confirm_stop_logging' === $_GET['perferrlog_action'] && OwnLogView::print_confirm_stop() ) {
			echo '</div>';
			return;
		}
		OwnLogView::print_settled( $settled );
		OwnLogView::print_result();
		ClearView::print_clear_result();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter values are allow-listed by Filter::sanitize(); window_choice() checks its own nonce before saving.
		$model = self::build( $location, self::window_choice( $_GET ), $_GET );
		echo '<p><a href="' . esc_url( self::screen_url( array( 'perferrlog_action' => 'support' ) ) ) . '">' . esc_html__( 'Copy for support', 'performant-error-log-viewer' ) . '</a></p>';
		ClearView::print_clear_offer( $model );
		self::print_model( $model );
		PublicCheckView::print_public_check( (string) $model['path'] );
		SetupPanel::render( ConfigCheck::check(), $model['state'] );
		echo '</div>';
	}

	/**
	 * Read, parse and group the log into a view model. Any failure becomes the `failed` state (F8).
	 *
	 * @param array{source:string,path:string,folder:string,state:string} $location From Locator.
	 * @param int                                                         $window   Bytes to read at most.
	 * @param array<string,mixed>                                         $request  Filter values (slashed, as $_GET is); sanitised here.
	 * @return array<string,mixed>
	 */
	public static function build( array $location, int $window, array $request = array() ): array {
		$model = array(
			'state'   => $location['state'],
			'source'  => $location['source'],
			'path'    => $location['path'],
			'folder'  => $location['folder'],
			'reason'  => '',
			'size'    => 0,
			'window'  => $window,
			'whole'   => true,
			'partial' => false,
			'raw'     => array(),
			'rows'    => array(),
			'bytes'   => 0,
			'entries' => 0,
		);
		if ( '' === $location['path'] ) {
			return $model;
		}
		try {
			$read           = TailReader::read( $location['path'], $window );
			$model['size']  = $read['file_size'];
			$model['bytes'] = $read['bytes_read'];
			if ( 'ok' !== $read['state'] ) {
				$model['state'] = $read['state'];
				return $model;
			}
			$parsed           = EntryParser::parse( $read['text'] );
			$model['state']   = 'ok';
			$model['entries'] = count( $parsed['entries'] );
			$model['whole']   = 0 === $read['start'];
			$model['partial'] = $read['skipped_partial'] || $parsed['leading_partial'];
			if ( ! $parsed['format_recognised'] ) {
				$model['state'] = 'raw';
				$model['raw']   = $parsed['raw'];
				return $model;
			}
			$grouper        = new Grouper( new Normaliser(), new SourceResolver() );
			$filter         = new Filter( $grouper );
			$groups         = $grouper->group( $parsed['entries'] );
			$model['args']  = $filter->sanitize( $request, $groups );
			$model['page']  = $filter->apply( $groups, $model['args'] );
			$model['rows']  = $model['page']['rows'];
			$model['total'] = $model['page']['total'];
			$model['shown'] = self::source_options( $groups );
		} catch ( \Throwable $e ) {
			$model['state']  = 'failed';
			$model['reason'] = $e->getMessage();
		}
		return $model;
	}

	/**
	 * Print the notice or the table for a model.
	 *
	 * @param array<string,mixed> $m View model from build().
	 */
	private static function print_model( array $m ): void {
		$path = esc_html( (string) $m['path'] );
		switch ( $m['state'] ) {
			case 'not_configured':
				self::notice( 'warning', esc_html__( 'No PHP error log is configured.', 'performant-error-log-viewer' ) );
				return;
			case 'syslog':
				self::notice( 'warning', esc_html__( 'PHP sends errors to the system log (syslog), not to a file this screen can read.', 'performant-error-log-viewer' ) );
				return;
			case 'missing':
			case 'empty':
				/* translators: %s: log file path. */
				self::notice( 'info', esc_html__( 'No errors logged yet', 'performant-error-log-viewer' ) . '</p><p>' . sprintf( esc_html__( 'Watching: %s', 'performant-error-log-viewer' ), $path ) );
				return;
			case 'unreadable':
				/* translators: %s: folder of the log file. */
				$text = sprintf( esc_html__( 'PHP cannot read the log file in %s.', 'performant-error-log-viewer' ), esc_html( (string) $m['folder'] ) );
				self::notice( 'error', $text . ' ' . esc_html__( 'Ask your host to give the web server user read access to this file.', 'performant-error-log-viewer' ) );
				return;
			case 'not_a_file':
				/* translators: %s: log path. */
				self::notice( 'error', sprintf( esc_html__( 'The log path is a folder, not a file: %s', 'performant-error-log-viewer' ), $path ) );
				return;
			case 'too_large':
				/* translators: %s: file size. */
				self::notice( 'error', sprintf( esc_html__( 'This PHP build cannot read past 2 GB in a file. The log is %s.', 'performant-error-log-viewer' ), esc_html( (string) size_format( (int) $m['size'], 1 ) ) ) );
				return;
			case 'failed':
				self::notice( 'error', esc_html__( 'Could not read the log', 'performant-error-log-viewer' ) . '</p><p>' . Escaper::html( (string) $m['reason'] ) );
				return;
		}
		self::print_summary( $m );
		if ( 'raw' === $m['state'] ) {
			self::notice( 'warning', esc_html__( 'Format not recognised, showing raw lines', 'performant-error-log-viewer' ) );
			echo '<pre>' . Escaper::html( implode( "\n", $m['raw'] ) ) . '</pre>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::html.
			return;
		}
		FilterBar::print_results( $m );
	}

	/**
	 * The read window in bytes: the allow-listed `window` (1 or 4 MB), else the saved choice, else 1 MB (F2).
	 * Saves the choice only with a valid nonce, so a crafted link can show a size but never save one.
	 *
	 * @param array<string,mixed> $request Request values (slashed, as $_GET is).
	 */
	public static function window_choice( array $request ): int {
		$sizes  = array(
			'1' => TailReader::DEFAULT_WINDOW,
			'4' => TailReader::MAX_WINDOW,
		);
		$value  = static fn( string $name ): string => isset( $request[ $name ] ) && is_scalar( $request[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $request[ $name ] ) ) : '';
		$choice = $value( 'window' );
		$user   = get_current_user_id();
		if ( isset( $sizes[ $choice ] ) ) {
			$bytes = $sizes[ $choice ];
			if ( $user && false !== wp_verify_nonce( $value( '_wpnonce' ), 'perferrlog_window' ) && (int) get_user_meta( $user, 'perferrlog_window', true ) !== $bytes ) {
				update_user_meta( $user, 'perferrlog_window', $bytes );
			}
		} else {
			$saved = (int) get_user_meta( $user, 'perferrlog_window', true );
			$bytes = in_array( $saved, $sizes, true ) ? $saved : TailReader::DEFAULT_WINDOW;
		}
		return TailReader::window_bytes( $bytes );
	}

	/**
	 * Source choices for the filter bar: key => label, one per source among the groups read.
	 *
	 * @param list<array<string,mixed>> $groups Groups read.
	 * @return array<string,string>
	 */
	private static function source_options( array $groups ): array {
		$options = array();
		foreach ( $groups as $group ) {
			$key = Filter::source_key( $group );
			if ( $key !== (string) $group['source']['key'] ) {
				$options[ $key ] = Grouper::row_label(
					array(
						'source'   => $group['caller']['source'],
						'via_core' => true,
					)
				);
				continue;
			}
			$options[ $key ] = SourceResolver::label( $group['source'] );
		}
		asort( $options );
		return $options;
	}

	/**
	 * Print the summary line (F2).
	 *
	 * @param array<string,mixed> $m View model.
	 */
	private static function print_summary( array $m ): void {
		$total = (string) size_format( (int) $m['size'], 1 );
		if ( $m['whole'] ) {
			/* translators: %s: file size. */
			$line = sprintf( esc_html__( 'Showing all %s.', 'performant-error-log-viewer' ), esc_html( $total ) );
		} else {
			/* translators: 1: window size, 2: file size. */
			$line = sprintf( esc_html__( 'Showing the last %1$s of %2$s.', 'performant-error-log-viewer' ), esc_html( (string) size_format( (int) $m['window'] ) ), esc_html( $total ) );
		}
		if ( $m['partial'] ) {
			$line .= ' ' . esc_html__( 'One older partial entry was skipped.', 'performant-error-log-viewer' );
		}
		/* translators: %s: log file path. */
		echo '<p>' . $line . '</p><p>' . sprintf( esc_html__( 'Reading %s', 'performant-error-log-viewer' ), esc_html( (string) $m['path'] ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each part is escaped above.
	}

	/**
	 * Print an inline notice. The caller passes escaped HTML.
	 *
	 * @param string $type  warning, error or info.
	 * @param string $html  Escaped content of the paragraph.
	 */
	public static function notice( string $type, string $html ): void {
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . $html . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
	}
}
