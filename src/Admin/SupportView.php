<?php
/**
 * "Copy for support": a read-only, redacted text block (SPEC §8 F9, §6.10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

use Performant\ErrorLogViewer\Output\Escaper;
use Performant\ErrorLogViewer\Setup\ConfigCheck;
use Performant\ErrorLogViewer\Setup\PublicCheck;
use Performant\ErrorLogViewer\Support\Redactor;
use Performant\ErrorLogViewer\Log\Truncator;

/**
 * Changes nothing and sends nothing; the user copies the block themselves.
 */
final class SupportView {

	/**
	 * Print the "Copy for support" view: a read-only textarea, no script. Changes nothing (F9).
	 *
	 * @param array{source:string,path:string,folder:string,state:string} $location From Locator.
	 */
	public static function print_support( array $location ): void {
		$model    = LogScreen::build( $location, LogScreen::window_choice( array() ) );
		$redactor = Redactor::for_site();
		$block    = $redactor->support_block( self::site_facts( (int) $model['window'] ), self::read_facts( $model, $redactor ), 'ok' === $model['state'] ? $model['rows'] : array() );
		echo '<h2>' . esc_html__( 'Copy for support', 'performant-error-log-viewer' ) . '</h2>';
		echo '<p>' . esc_html__( 'Select all and copy this text into your support request. Email addresses, IP addresses, URLs, user names and paths outside WordPress are replaced.', 'performant-error-log-viewer' ) . '</p>';
		echo '<p><label for="perferrlog-support">' . esc_html__( 'Support text', 'performant-error-log-viewer' ) . '</label></p>';
		echo '<textarea readonly rows="25" class="large-text code" id="perferrlog-support">' . Escaper::textarea( $block ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaper::textarea.
		echo '<p><a href="' . esc_url( LogScreen::screen_url() ) . '">' . esc_html__( 'Back to the error log', 'performant-error-log-viewer' ) . '</a></p>';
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
}
