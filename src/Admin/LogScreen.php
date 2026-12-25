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
use Performant\ErrorLogViewer\Log\Truncator;
use Performant\ErrorLogViewer\Output\Escaper;
use Performant\ErrorLogViewer\Parse\EntryParser;
use Performant\ErrorLogViewer\Parse\Normaliser;
use Performant\ErrorLogViewer\Parse\SourceResolver;
use Performant\ErrorLogViewer\Setup\ConfigCheck;
use Performant\ErrorLogViewer\Setup\PublicCheck;
use Performant\ErrorLogViewer\Support\Redactor;

/**
 * Reads nothing until the capability check has passed. Every byte of log text goes through Escaper (SPEC §6.2).
 */
final class LogScreen {

	public const SLUG = 'perferrlog';

	/** Named by its fixed start: its ending differs across WordPress versions. */
	private const STOP_LINE = "/* That's all, stop editing! */";

	private const GUIDE_URL = 'https://performantweb.com/guides';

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
		$location = Locator::locate();
		echo '<div class="wrap"><h1>' . esc_html__( 'Error Log', 'performant-error-log-viewer' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view that changes nothing.
		if ( isset( $_GET['perferrlog_action'] ) && 'support' === $_GET['perferrlog_action'] ) {
			self::print_support( $location );
			echo '</div>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view that changes nothing.
		if ( isset( $_GET['perferrlog_action'] ) && 'confirm_clear' === $_GET['perferrlog_action'] && self::print_confirm_clear( $location['path'] ) ) {
			echo '</div>';
			return;
		}
		self::print_clear_result();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter values are allow-listed by Filter::sanitize(); window_choice() checks its own nonce before saving.
		$model = self::build( $location, self::window_choice( $_GET ), $_GET );
		echo '<p><a href="' . esc_url( self::screen_url( array( 'perferrlog_action' => 'support' ) ) ) . '">' . esc_html__( 'Copy for support', 'performant-error-log-viewer' ) . '</a></p>';
		self::print_clear_offer( $model );
		self::print_model( $model );
		self::print_public_check( (string) $model['path'] );
		self::print_setup( ConfigCheck::check(), $model['state'] );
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
			$options[ (string) $group['source']['key'] ] = SourceResolver::label( $group['source'] );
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
	 * Print the "Copy for support" view: a read-only textarea, no script. Changes nothing (F9).
	 *
	 * @param array{source:string,path:string,folder:string,state:string} $location From Locator.
	 */
	private static function print_support( array $location ): void {
		$model    = self::build( $location, self::window_choice( array() ) );
		$redactor = Redactor::for_site();
		$block    = $redactor->support_block( self::site_facts( (int) $model['window'] ), self::read_facts( $model, $redactor ), 'ok' === $model['state'] ? $model['rows'] : array() );
		echo '<h2>' . esc_html__( 'Copy for support', 'performant-error-log-viewer' ) . '</h2>';
		echo '<p>' . esc_html__( 'Select all and copy this text into your support request. Email addresses, IP addresses, URLs, user names and paths outside WordPress are replaced.', 'performant-error-log-viewer' ) . '</p>';
		echo '<p><label for="perferrlog-support">' . esc_html__( 'Support text', 'performant-error-log-viewer' ) . '</label></p>';
		echo '<textarea readonly rows="25" class="large-text code" id="perferrlog-support">' . Escaper::textarea( $block ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::textarea.
		echo '<p><a href="' . esc_url( self::screen_url() ) . '">' . esc_html__( 'Back to the error log', 'performant-error-log-viewer' ) . '</a></p>';
	}

	/**
	 * Facts about the site, gathered only when the support view opens (CORE C8). No URL.
	 *
	 * @param int $window Read window in bytes.
	 * @return array<string,mixed>
	 */
	private static function site_facts( int $window ): array {
		global $wpdb;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$plugins[] = $data['Name'] . ' ' . $data['Version'];
			}
		}
		$theme  = wp_get_theme();
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$parts  = explode( ' ', $server );
		return array(
			'wp'             => get_bloginfo( 'version' ),
			'php'            => PHP_VERSION,
			'db'             => (string) $wpdb->db_server_info(),
			'server'         => $parts[0],
			'multisite'      => is_multisite(),
			'plugin_version' => defined( 'PERFERRLOG_VERSION' ) ? PERFERRLOG_VERSION : '',
			'window'         => $window,
			'theme'          => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'plugins'        => $plugins,
		);
	}

	/**
	 * Facts about the log and the problems found (F9).
	 *
	 * @param array<string,mixed> $m        View model from build().
	 * @param Redactor            $redactor Redactor, to make the path relative.
	 * @return array<string,mixed>
	 */
	private static function read_facts( array $m, Redactor $redactor ): array {
		$words    = array(
			'none'          => 'no log configured',
			'host'          => 'the host\'s error_log setting',
			'constant_true' => 'WP_DEBUG_LOG set to true',
			'constant_path' => 'WP_DEBUG_LOG set to a path',
		);
		$problems = array();
		foreach ( ConfigCheck::check()['checks'] as $row ) {
			if ( ! $row['active'] ) {
				$problems[] = $row['line'] . ' is not active: ' . $row['difference'];
			}
		}
		$last = PublicCheck::last( time() );
		if ( $last ) {
			$problems[] = 'Public check: ' . $last['state'];
		}
		if ( Truncator::is_large( (int) $m['size'] ) ) {
			$problems[] = 'The log file is large. Logging left on makes it grow without end.';
		}
		return array(
			'source'     => $words[ $m['source'] ] ?? (string) $m['source'],
			'path'       => $redactor->redact( (string) $m['path'] ) . ' (' . $m['state'] . ')',
			'size'       => $m['size'],
			'bytes_read' => $m['bytes'],
			'entries'    => $m['entries'],
			'problems'   => $problems,
		);
	}

	/**
	 * Handle the confirmed "Clear log": truncate the one located log, then redirect with the result (F7, SPEC §6.9).
	 */
	public static function handle_clear(): void {
		if ( ! self::can_view() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'performant-error-log-viewer' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action needs a POST request.', 'performant-error-log-viewer' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'perferrlog_clear' );
		$result = Truncator::truncate( Locator::locate() ); // The path comes from the Locator, never the request (SPEC §6.6).
		wp_safe_redirect(
			self::screen_url(
				array(
					'perferrlog_clear' => $result['state'],
					'perferrlog_bytes' => $result['bytes_removed'],
				)
			)
		);
		exit;
	}

	/**
	 * Print the large-file notice or the plain "Clear log" link when the log has content (F7).
	 *
	 * @param array<string,mixed> $m View model.
	 */
	private static function print_clear_offer( array $m ): void {
		$size = (int) $m['size'];
		if ( '' === $m['path'] || $size < 1 ) {
			return;
		}
		$link = '<a class="button" href="' . esc_url( self::screen_url( array( 'perferrlog_action' => 'confirm_clear' ) ) ) . '">' . esc_html__( 'Clear log', 'performant-error-log-viewer' ) . '</a>';
		if ( Truncator::is_large( $size ) ) {
			/* translators: %s: file size. */
			$text = sprintf( esc_html__( 'The log file is %s. Logging left on makes it grow without end.', 'performant-error-log-viewer' ), esc_html( (string) size_format( $size, 1 ) ) );
			self::notice( 'warning', $text . '</p><p>' . $link );
			return;
		}
		echo '<p>' . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * Print the confirm page. Changes nothing. Returns false when there is no file to clear.
	 *
	 * @param string $path Log path from the Locator.
	 */
	private static function print_confirm_clear( string $path ): bool {
		if ( '' === $path || ! is_file( $path ) ) {
			return false;
		}
		clearstatcache( true, $path );
		/* translators: 1: log file path, 2: file size. */
		$text = sprintf( esc_html__( 'Clear the log file %1$s (%2$s)? It is emptied, not deleted, and its contents cannot be recovered.', 'performant-error-log-viewer' ), '<code>' . esc_html( $path ) . '</code>', esc_html( (string) size_format( (int) filesize( $path ), 1 ) ) );
		echo '<p>' . $text . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perferrlog_clear" />';
		wp_nonce_field( 'perferrlog_clear' );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Clear log', 'performant-error-log-viewer' ) . '</button> ';
		echo '<a href="' . esc_url( self::screen_url() ) . '">' . esc_html__( 'Cancel', 'performant-error-log-viewer' ) . '</a></form>';
		return true;
	}

	/**
	 * Print the notice for the state the handler redirected back with (F7).
	 */
	private static function print_clear_result(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display of an allow-listed state.
		$state = isset( $_GET['perferrlog_clear'] ) ? sanitize_key( wp_unslash( $_GET['perferrlog_clear'] ) ) : '';
		$bytes = isset( $_GET['perferrlog_bytes'] ) ? absint( wp_unslash( $_GET['perferrlog_bytes'] ) ) : 0;
		// phpcs:enable
		if ( 'cleared' === $state ) {
			/* translators: %s: size removed. */
			self::notice( 'success', sprintf( esc_html__( 'Log cleared: %s removed.', 'performant-error-log-viewer' ), esc_html( (string) size_format( $bytes, 1 ) ) ) );
		} elseif ( 'not_writable' === $state ) {
			$folder = Locator::locate()['folder'];
			/* translators: %s: folder of the log file. */
			self::notice( 'error', sprintf( esc_html__( 'The log file is not writable by the web server, so nothing was changed. Ask your host to give the web server user write access to %s.', 'performant-error-log-viewer' ), esc_html( $folder ) ) );
		} elseif ( 'busy' === $state ) {
			self::notice( 'error', esc_html__( 'The log file is in use, so nothing was changed. Try again in a moment.', 'performant-error-log-viewer' ) );
		} elseif ( in_array( $state, array( 'missing', 'not_a_file', 'failed' ), true ) ) {
			self::notice( 'error', esc_html__( 'Could not clear the log; nothing was changed.', 'performant-error-log-viewer' ) );
		}
	}

	/**
	 * Handle the "Check if this log is public" press: one request to the site's own URL (F6, SPEC §6.4).
	 */
	public static function handle_check_public(): void {
		if ( ! self::can_view() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'performant-error-log-viewer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perferrlog_check_public' );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action needs a POST request.', 'performant-error-log-viewer' ), '', array( 'response' => 405 ) );
		}
		PublicCheck::run( Locator::locate() ); // The path comes from the Locator, never the request (SPEC §6.6).
		wp_safe_redirect( self::screen_url() );
		exit;
	}

	/**
	 * Print the public-check button or the outside-the-web-root sentence, then the stored result (F6).
	 *
	 * @param string $path Log path from the Locator, '' when there is none.
	 */
	private static function print_public_check( string $path ): void {
		if ( '' === $path ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Is this log public?', 'performant-error-log-viewer' ) . '</h2>';
		if ( '' === PublicCheck::url_for( $path, ABSPATH, site_url() ) ) {
			echo '<p>' . esc_html__( 'This log is outside the web root, so it cannot be downloaded from the site.', 'performant-error-log-viewer' ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perferrlog_check_public" />';
		wp_nonce_field( 'perferrlog_check_public' );
		echo '<button type="submit" class="button">' . esc_html__( 'Check if this log is public', 'performant-error-log-viewer' ) . '</button></form>';
		$last = PublicCheck::last( time() );
		if ( $last ) {
			self::print_public_result( $last, $path );
		}
	}

	/**
	 * Print the stored result as a notice, with the fix when the log is public.
	 *
	 * @param array{state:string,code:int,time:int,message:string} $last Stored result.
	 * @param string                                               $path Log path.
	 */
	private static function print_public_result( array $last, string $path ): void {
		/* translators: %s: time since the check, such as "5 minutes". */
		$ago = '</p><p>' . sprintf( esc_html__( 'Checked %s ago', 'performant-error-log-viewer' ), esc_html( human_time_diff( $last['time'], time() ) ) );
		if ( 'public' === $last['state'] ) {
			$fix = PublicCheck::fix_lines( $path );
			/* translators: %s: the log's URL. */
			$html  = sprintf( esc_html__( 'Anyone can download this log from %s.', 'performant-error-log-viewer' ), esc_html( PublicCheck::url_for( $path, ABSPATH, site_url() ) ) );
			$html .= '</p><p>' . esc_html__( 'Move it above the web root:', 'performant-error-log-viewer' ) . '</p><pre>' . esc_html( $fix['move'] ) . '</pre>';
			$html .= '<p>' . esc_html__( 'or block it with a server rule:', 'performant-error-log-viewer' ) . '</p>';
			$html .= '<p>Apache</p><pre>' . esc_html( $fix['apache'] ) . '</pre><p>nginx</p><pre>' . esc_html( $fix['nginx'] ) . '</pre>';
			$html .= '<p><a href="' . esc_url( self::GUIDE_URL ) . '">' . esc_html__( 'Learn more', 'performant-error-log-viewer' ) . '</a>';
			self::notice( 'error', $html . $ago );
		} elseif ( 'not_public' === $last['state'] ) {
			self::notice( 'success', esc_html__( 'Not downloadable from outside', 'performant-error-log-viewer' ) . $ago );
		} else {
			/* translators: %s: reason the check failed. */
			self::notice( 'warning', sprintf( esc_html__( 'Could not check: %s', 'performant-error-log-viewer' ), esc_html( $last['message'] ) ) . $ago );
		}
	}

	/**
	 * Print the "Set up logging" panel (F1, F3, F8). Open while logging is off and in the two states that need setup.
	 *
	 * @param array<string,mixed> $check ConfigCheck::check() result.
	 * @param string              $state Read state from build().
	 */
	private static function print_setup( array $check, string $state ): void {
		$open = ! $check['logging_on'] || in_array( $state, array( 'not_configured', 'failed' ), true );
		echo '<details class="perferrlog-setup"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html__( 'Set up logging', 'performant-error-log-viewer' ) . '</summary>';
		if ( $check['logging_on'] ) {
			echo '<p>' . esc_html__( 'To switch logging off, change these lines in wp-config.php:', 'performant-error-log-viewer' ) . '</p>';
			self::print_lines( $check['lines_off'] );
			echo '<p>' . esc_html__( 'Production sites should keep logging off when not troubleshooting.', 'performant-error-log-viewer' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Paste these lines above the line', 'performant-error-log-viewer' ) . ' <code>' . esc_html( self::STOP_LINE ) . '</code> ' . esc_html__( 'in wp-config.php:', 'performant-error-log-viewer' ) . '</p>';
			self::print_lines( $check['lines_on'] );
			echo '<p>' . esc_html__( 'This plugin never edits wp-config.php.', 'performant-error-log-viewer' ) . '</p>';
		}
		self::print_checks( $check['checks'] );
		echo '<p><a href="' . esc_url( self::GUIDE_URL ) . '">' . esc_html__( 'Learn more', 'performant-error-log-viewer' ) . '</a></p></details>';
	}

	/**
	 * Print the lines to paste, one per line, in a preformatted block.
	 *
	 * @param array<int,string> $lines Fixed lines from ConfigCheck.
	 */
	private static function print_lines( array $lines ): void {
		echo '<pre>' . esc_html( implode( "\n", $lines ) ) . '</pre>';
	}

	/**
	 * Print each check: its line, a word for whether it is active, and the difference when it is not.
	 *
	 * @param list<array{name:string,line:string,active:bool,difference:string}> $checks From ConfigCheck.
	 */
	private static function print_checks( array $checks ): void {
		echo '<ul>';
		foreach ( $checks as $row ) {
			$label = $row['active'] ? '<strong>' . esc_html__( 'active', 'performant-error-log-viewer' ) . '</strong>' : '<strong>' . esc_html__( 'not active', 'performant-error-log-viewer' ) . '</strong>';
			echo '<li><code>' . esc_html( $row['line'] ) . '</code> ' . $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			if ( ! $row['active'] ) {
				echo ': ' . esc_html( $row['difference'] );
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Print an inline notice. The caller passes escaped HTML.
	 *
	 * @param string $type  warning, error or info.
	 * @param string $html  Escaped content of the paragraph.
	 */
	private static function notice( string $type, string $html ): void {
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . $html . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
	}
}
