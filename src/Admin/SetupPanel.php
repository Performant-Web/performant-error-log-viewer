<?php
/**
 * The "Set up logging" panel (SPEC §8 F1, F3, F8).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Admin;

/**
 * Prints the paste-in lines and the checks. Never edits wp-config.php (SPEC §6.1).
 */
final class SetupPanel {

	/** Named by its fixed start: its ending differs across WordPress versions. */
	private const STOP_LINE = "/* That's all, stop editing! */";

	/**
	 * Print the "Set up logging" panel (F1, F3, F8). Open while logging is off and in the two states that need setup.
	 *
	 * @param array<string,mixed> $check ConfigCheck::check() result.
	 * @param string              $state Read state from build().
	 */
	public static function render( array $check, string $state ): void {
		$open = ! $check['logging_on'] || in_array( $state, array( 'not_configured', 'failed' ), true );
		echo '<details class="perferrlog-setup"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html__( 'Set up logging', 'performant-error-log-viewer' ) . '</summary>';
		if ( OwnLogView::is_active() ) {
			OwnLogView::print_active();
		} elseif ( $check['logging_on'] ) {
			echo '<p>' . esc_html__( 'To switch logging off, change these lines in wp-config.php:', 'performant-error-log-viewer' ) . '</p>';
			self::print_lines( $check['lines_off'] );
			echo '<p>' . esc_html__( 'Production sites should keep logging off when not troubleshooting.', 'performant-error-log-viewer' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Paste these lines above the line', 'performant-error-log-viewer' ) . ' <code>' . esc_html( self::STOP_LINE ) . '</code> ' . esc_html__( 'in wp-config.php:', 'performant-error-log-viewer' ) . '</p>';
			self::print_lines( $check['lines_on'] );
			echo '<p>' . esc_html__( 'This plugin never edits wp-config.php.', 'performant-error-log-viewer' ) . '</p>';
		}
		if ( ! OwnLogView::is_active() ) {
			OwnLogView::print_start_control( $check );
		}
		self::print_checks( $check['checks'] );
		echo '<p><a href="' . esc_url( LogScreen::GUIDE_URL ) . '">' . esc_html__( 'Learn more', 'performant-error-log-viewer' ) . '</a></p></details>';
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
}
