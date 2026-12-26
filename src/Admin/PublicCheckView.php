<?php
/**
 * "Is this log public?": the button, the result and the admin-post handler (SPEC §8 F6, §6.4).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

use Performant\ErrorLogViewer\Log\Locator;
use Performant\ErrorLogViewer\Setup\PublicCheck;

/**
 * One request to the site's own URL, only on a POST with a nonce.
 */
final class PublicCheckView {

	/**
	 * Handle the "Check if this log is public" press: one request to the site's own URL (F6, SPEC §6.4).
	 */
	public static function handle_check_public(): void {
		if ( ! LogScreen::can_view() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'performant-error-log-viewer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perferrlog_check_public' );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action needs a POST request.', 'performant-error-log-viewer' ), '', array( 'response' => 405 ) );
		}
		PublicCheck::run( Locator::locate() ); // The path comes from the Locator, never the request (SPEC §6.6).
		wp_safe_redirect( LogScreen::screen_url() );
		exit;
	}

	/**
	 * Print the public-check button or the outside-the-web-root sentence, then the stored result (F6).
	 *
	 * @param string $path Log path from the Locator, '' when there is none.
	 */
	public static function print_public_check( string $path ): void {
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
			$html .= '<p><a href="' . esc_url( LogScreen::GUIDE_URL ) . '">' . esc_html__( 'Learn more', 'performant-error-log-viewer' ) . '</a>';
			LogScreen::notice( 'error', $html . $ago );
		} elseif ( 'not_public' === $last['state'] ) {
			LogScreen::notice( 'success', esc_html__( 'Not downloadable from outside', 'performant-error-log-viewer' ) . $ago );
		} else {
			/* translators: %s: reason the check failed. */
			LogScreen::notice( 'warning', sprintf( esc_html__( 'Could not check: %s', 'performant-error-log-viewer' ), esc_html( $last['message'] ) ) . $ago );
		}
	}
}
