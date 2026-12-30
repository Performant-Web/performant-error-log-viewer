<?php
/**
 * The one place admin hooks are added.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Plugin;

use Performant\ErrorLogViewer\Admin\ClearView;
use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Admin\OwnLogView;
use Performant\ErrorLogViewer\Admin\PublicCheckView;

/**
 * Registers the plugin's admin hooks. Called only for admin requests (Plugin::boot), so nothing of ours
 * is hooked on the front end, login or REST (SPEC §6.8). Later issues add their hooks here (SPEC §9).
 */
final class Bootstrap {

	/**
	 * Whether register() has run.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Add the hooks, once.
	 */
	public static function register(): void {
		if ( self::$registered || ! is_admin() ) {
			return;
		}
		self::$registered = true;
		add_action( 'admin_menu', array( LogScreen::class, 'register_menu' ) );
		add_action( 'network_admin_menu', array( LogScreen::class, 'register_network_menu' ) );
		add_action( 'admin_post_perferrlog_clear', array( ClearView::class, 'handle_clear' ) );
		add_action( 'admin_post_perferrlog_start_logging', array( OwnLogView::class, 'handle_start' ) );
		add_action( 'admin_post_perferrlog_stop_logging', array( OwnLogView::class, 'handle_stop' ) );
		add_action( 'admin_post_perferrlog_check_public', array( PublicCheckView::class, 'handle_check_public' ) );
	}
}
