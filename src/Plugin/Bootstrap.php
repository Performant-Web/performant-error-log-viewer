<?php
/**
 * The one place admin hooks are added.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Plugin;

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
	 * Add the hooks, once. None yet.
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
	}
}
