<?php
/**
 * "Start logging" and "Stop logging": the buttons, the confirm page, the notices and the admin-post handlers (SPEC §8 F12, §6.7, §6.9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

use Performant\ErrorLogViewer\Log\Locator;
use Performant\ErrorLogViewer\Setup\OwnLog;
use Performant\ErrorLogViewer\Setup\PublicCheck;

/**
 * Calls Setup\OwnLog only on a POST with a nonce from an allowed user. Notice text comes from a result key, never the request.
 */
final class OwnLogView {

	/**
	 * Handle "Start logging": write the must-use file, then redirect with the result key.
	 */
	public static function handle_start(): void {
		self::guard( 'perferrlog_start_logging' );
		$result = OwnLog::start();
		self::redirect( $result['ok'] ? 'pending' : self::start_key( $result['message'] ) );
	}

	/**
	 * Handle the confirmed "Stop logging": remove only our must-use file, then redirect with the result key.
	 */
	public static function handle_stop(): void {
		self::guard( 'perferrlog_stop_logging' );
		$result = OwnLog::stop();
		self::redirect( $result['ok'] ? 'stopped' : 'stop_failed' );
	}

	/**
	 * Whether the own log is the one running: option state `on` and the must-use file is ours.
	 */
	public static function is_active(): bool {
		$state = OwnLog::get();
		return null !== $state && 'on' === $state['state'] && OwnLog::is_ours();
	}

	/**
	 * Settle a pending start. Call before the log is located. Returns '', 'on' or 'did_not_start'.
	 */
	public static function settle(): string {
		$state = OwnLog::get();
		if ( null === $state || 'pending' !== $state['state'] ) {
			return '';
		}
		$result = OwnLog::verify( (string) ini_get( 'error_log' ) );
		if ( 'on' === $result ) {
			PublicCheck::run( Locator::locate() );
		}
		return in_array( $result, array( 'on', 'did_not_start' ), true ) ? $result : '';
	}

	/**
	 * Print the notice for a settled start (F12).
	 *
	 * @param string $settled Result of settle().
	 */
	public static function print_settled( string $settled ): void {
		if ( 'on' === $settled ) {
			$path = Locator::locate()['path'];
			/* translators: %s: log file path. */
			$html  = sprintf( esc_html__( 'Logging started. New errors go to %s.', 'performant-error-log-viewer' ), '<code>' . esc_html( $path ) . '</code>' );
			$html .= '</p><p>' . esc_html__( 'On nginx, add this rule to block the log:', 'performant-error-log-viewer' ) . '</p><pre>' . esc_html( PublicCheck::fix_lines( $path )['nginx'] ) . '</pre><p>';
			LogScreen::notice( 'success', $html );
		} elseif ( 'did_not_start' === $settled ) {
			LogScreen::notice( 'error', esc_html__( 'Logging did not start on this host.', 'performant-error-log-viewer' ) . '</p><p>' . esc_html__( 'Your host ignores the setting from a must-use file. Use the lines above instead.', 'performant-error-log-viewer' ) );
		}
	}

	/**
	 * Print the notice for the result key the handler redirected back with.
	 */
	public static function print_result(): void {
		$key  = isset( $_GET['perferrlog_own_log'] ) ? sanitize_key( wp_unslash( $_GET['perferrlog_own_log'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of an allow-listed key.
		$fail = array(
			'failed_folder' => __( 'Could not create the log folder.', 'performant-error-log-viewer' ),
			'failed_file'   => __( 'Could not write the must-use file.', 'performant-error-log-viewer' ),
			'exists'        => __( 'A file named perferrlog-own-log.php is already in the must-use plugins folder.', 'performant-error-log-viewer' ),
		);
		if ( isset( $fail[ $key ] ) ) {
			/* translators: %s: the step that failed. */
			LogScreen::notice( 'error', sprintf( esc_html__( 'Logging did not start: %s', 'performant-error-log-viewer' ), esc_html( $fail[ $key ] ) ) );
		} elseif ( 'stopped' === $key ) {
			LogScreen::notice( 'success', esc_html__( 'Logging stopped. The must-use file is removed and the log is kept.', 'performant-error-log-viewer' ) );
		} elseif ( 'stop_failed' === $key ) {
			LogScreen::notice( 'error', esc_html__( 'Could not stop logging: the must-use file could not be removed.', 'performant-error-log-viewer' ) );
		}
	}

	/**
	 * Print the Start logging button, or the reason there is none (F12).
	 *
	 * @param array<string,mixed> $check  ConfigCheck::check() result.
	 * @param string|null         $mu_dir Must-use folder, for tests; defaults to WPMU_PLUGIN_DIR.
	 */
	public static function print_start_control( array $check, ?string $mu_dir = null ): void {
		$can = OwnLog::can_start( $check, $mu_dir );
		if ( ! $can['ok'] ) {
			if ( ! empty( $check['logging_on'] ) ) {
				$reason = __( 'Another log is already active, so there is nothing to start.', 'performant-error-log-viewer' );
			} elseif ( str_contains( $can['reason'], 'must-use' ) ) {
				$reason = __( 'The must-use plugins folder (wp-content/mu-plugins) does not exist or is not writable, so use the lines above.', 'performant-error-log-viewer' );
			} else {
				$reason = __( 'The uploads folder is not writable, so use the lines above.', 'performant-error-log-viewer' );
			}
			echo '<p>' . esc_html( $reason ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perferrlog_start_logging" />';
		wp_nonce_field( 'perferrlog_start_logging' );
		echo '<button type="submit" class="button">' . esc_html__( 'Start logging', 'performant-error-log-viewer' ) . '</button></form>';
		echo '<p>' . esc_html__( 'Errors that happen before must-use plugins load are not written to this log.', 'performant-error-log-viewer' ) . '</p>';
	}

	/**
	 * Print the "own log is on" line with the Stop logging link.
	 */
	public static function print_active(): void {
		$link = '<a href="' . esc_url( LogScreen::screen_url( array( 'perferrlog_action' => 'confirm_stop_logging' ) ) ) . '">' . esc_html__( 'Stop logging', 'performant-error-log-viewer' ) . '</a>';
		echo '<p>' . esc_html__( "Logging to this plugin's own log.", 'performant-error-log-viewer' ) . ' ' . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * Print the stop confirm page. Changes nothing. Returns false when the own log is not on.
	 */
	public static function print_confirm_stop(): bool {
		if ( ! self::is_active() ) {
			return false;
		}
		echo '<p>' . esc_html__( 'Stop logging? The must-use file is removed; the log is kept so you can read or clear it.', 'performant-error-log-viewer' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perferrlog_stop_logging" />';
		wp_nonce_field( 'perferrlog_stop_logging' );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Stop logging', 'performant-error-log-viewer' ) . '</button> ';
		echo '<a href="' . esc_url( LogScreen::screen_url() ) . '">' . esc_html__( 'Cancel', 'performant-error-log-viewer' ) . '</a></form>';
		return true;
	}

	/**
	 * Capability, method and nonce, as ClearView::handle_clear does.
	 *
	 * @param string $nonce_action Nonce action.
	 */
	private static function guard( string $nonce_action ): void {
		if ( ! LogScreen::can_view() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'performant-error-log-viewer' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action needs a POST request.', 'performant-error-log-viewer' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Map OwnLog::start()'s failure message to a result key.
	 *
	 * @param string $message Message from OwnLog.
	 */
	private static function start_key( string $message ): string {
		if ( str_contains( $message, 'already in' ) ) {
			return 'exists';
		}
		return str_contains( $message, 'folder' ) ? 'failed_folder' : 'failed_file';
	}

	/**
	 * Redirect to the screen with a result key.
	 *
	 * @param string $key Result key.
	 */
	private static function redirect( string $key ): void {
		wp_safe_redirect( LogScreen::screen_url( array( 'perferrlog_own_log' => $key ) ) );
		exit;
	}
}
