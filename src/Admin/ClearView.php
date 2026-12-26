<?php
/**
 * "Clear log": the offer, the confirm page, the result notice and the admin-post handler (SPEC §8 F7, §6.9).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

use Performant\ErrorLogViewer\Log\Locator;
use Performant\ErrorLogViewer\Log\Truncator;

/**
 * Truncates only the located log, only on a confirmed POST with a nonce.
 */
final class ClearView {

	/**
	 * Handle the confirmed "Clear log": truncate the one located log, then redirect with the result (F7, SPEC §6.9).
	 */
	public static function handle_clear(): void {
		if ( ! LogScreen::can_view() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'performant-error-log-viewer' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action needs a POST request.', 'performant-error-log-viewer' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'perferrlog_clear' );
		$result = Truncator::truncate( Locator::locate() ); // The path comes from the Locator, never the request (SPEC §6.6).
		wp_safe_redirect(
			LogScreen::screen_url(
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
	public static function print_clear_offer( array $m ): void {
		$size = (int) $m['size'];
		if ( '' === $m['path'] || $size < 1 ) {
			return;
		}
		$link = '<a class="button" href="' . esc_url( LogScreen::screen_url( array( 'perferrlog_action' => 'confirm_clear' ) ) ) . '">' . esc_html__( 'Clear log', 'performant-error-log-viewer' ) . '</a>';
		if ( Truncator::is_large( $size ) ) {
			/* translators: %s: file size. */
			$text = sprintf( esc_html__( 'The log file is %s. Logging left on makes it grow without end.', 'performant-error-log-viewer' ), esc_html( (string) size_format( $size, 1 ) ) );
			LogScreen::notice( 'warning', $text . '</p><p>' . $link );
			return;
		}
		echo '<p>' . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * Print the confirm page. Changes nothing. Returns false when there is no file to clear.
	 *
	 * @param string $path Log path from the Locator.
	 */
	public static function print_confirm_clear( string $path ): bool {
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
		echo '<a href="' . esc_url( LogScreen::screen_url() ) . '">' . esc_html__( 'Cancel', 'performant-error-log-viewer' ) . '</a></form>';
		return true;
	}

	/**
	 * Print the notice for the state the handler redirected back with (F7).
	 */
	public static function print_clear_result(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display of an allow-listed state.
		$state = isset( $_GET['perferrlog_clear'] ) ? sanitize_key( wp_unslash( $_GET['perferrlog_clear'] ) ) : '';
		$bytes = isset( $_GET['perferrlog_bytes'] ) ? absint( wp_unslash( $_GET['perferrlog_bytes'] ) ) : 0;
		// phpcs:enable
		if ( 'cleared' === $state ) {
			/* translators: %s: size removed. */
			LogScreen::notice( 'success', sprintf( esc_html__( 'Log cleared: %s removed.', 'performant-error-log-viewer' ), esc_html( (string) size_format( $bytes, 1 ) ) ) );
		} elseif ( 'not_writable' === $state ) {
			$folder = Locator::locate()['folder'];
			/* translators: %s: folder of the log file. */
			LogScreen::notice( 'error', sprintf( esc_html__( 'The log file is not writable by the web server, so nothing was changed. Ask your host to give the web server user write access to %s.', 'performant-error-log-viewer' ), esc_html( $folder ) ) );
		} elseif ( 'busy' === $state ) {
			LogScreen::notice( 'error', esc_html__( 'The log file is in use, so nothing was changed. Try again in a moment.', 'performant-error-log-viewer' ) );
		} elseif ( in_array( $state, array( 'missing', 'not_a_file', 'failed' ), true ) ) {
			LogScreen::notice( 'error', esc_html__( 'Could not clear the log; nothing was changed.', 'performant-error-log-viewer' ) );
		}
	}
}
