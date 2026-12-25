<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// A direct call on the front end, login or REST hooks nothing (SPEC §6.8).
		if ( is_admin() ) {
			Plugin\Bootstrap::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perferrlog_loaded' );
	}
}
