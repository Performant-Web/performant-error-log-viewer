<?php
/**
 * Nothing of ours hooks outside wp-admin (SPEC §6.8, §10).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Plugin;
use Performant\ErrorLogViewer\Plugin\Bootstrap;
use ReflectionClass;
use ReflectionFunction;
use WP_UnitTestCase;

/**
 * Covers the admin-only guard.
 */
class FrontEndZeroTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->reset_state();
	}

	public function tear_down(): void {
		$this->reset_state();
		parent::tear_down();
	}

	private function reset_state(): void {
		perferrlog_accessible( ( new ReflectionClass( Plugin::class ) )->getProperty( 'booted' ) )->setValue( null, false );
		perferrlog_accessible( ( new ReflectionClass( Bootstrap::class ) )->getProperty( 'registered' ) )->setValue( null, false );
	}

	/**
	 * Names of hooks with a callback in our namespace.
	 *
	 * @return string[]
	 */
	private function our_callbacks(): array {
		global $wp_filter;
		$found = array();
		foreach ( $wp_filter as $tag => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( $this->is_ours( $callback['function'] ) ) {
						$found[] = $tag;
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Whether a callback belongs to our namespace.
	 *
	 * @param mixed $function_ The callback.
	 */
	private function is_ours( $function_ ): bool {
		$ns = 'Performant\\ErrorLogViewer\\';
		if ( $this->in_tests( $function_ ) ) {
			return false;
		}
		if ( is_array( $function_ ) ) {
			$class = is_object( $function_[0] ) ? get_class( $function_[0] ) : (string) $function_[0];
			return str_starts_with( ltrim( $class, '\\' ), $ns );
		}
		if ( is_string( $function_ ) ) {
			return str_starts_with( ltrim( $function_, '\\' ), $ns );
		}
		if ( $function_ instanceof \Closure ) {
			$ref = new ReflectionFunction( $function_ );
			return str_starts_with( $ref->getNamespaceName() . '\\', $ns );
		}
		return false;
	}

	/**
	 * Whether a callback is test-suite code (this namespace's Tests\ part).
	 *
	 * @param mixed $function_ The callback.
	 */
	private function in_tests( $function_ ): bool {
		$tests = 'Performant\\ErrorLogViewer\\Tests\\';
		if ( $function_ instanceof \Closure ) {
			return str_starts_with( ( new ReflectionFunction( $function_ ) )->getNamespaceName() . '\\', $tests );
		}
		$name = is_array( $function_ ) ? ( is_object( $function_[0] ) ? get_class( $function_[0] ) : (string) $function_[0] ) : (string) $function_;
		return str_starts_with( ltrim( $name, '\\' ), $tests );
	}

	public function test_no_hook_of_ours_outside_wp_admin() {
		set_current_screen( 'front' );
		$this->assertFalse( is_admin() );
		Plugin::boot();
		Bootstrap::register();
		$this->assertSame( array(), $this->our_callbacks() );

		$this->reset_state();
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, simulated.
		Plugin::boot();
		Bootstrap::register();
		$this->assertSame( array(), $this->our_callbacks() );
	}

	public function test_own_log_actions_are_hooked_only_in_wp_admin() {
		set_current_screen( 'dashboard' );
		Plugin::boot();
		Bootstrap::register();
		$this->assertNotFalse( has_action( 'admin_post_perferrlog_start_logging' ) );
		$this->assertNotFalse( has_action( 'admin_post_perferrlog_stop_logging' ) );
	}

	public function test_no_cron_event() {
		foreach ( array( 'front', 'dashboard' ) as $screen ) {
			set_current_screen( $screen );
			$this->reset_state();
			Plugin::boot();
			foreach ( (array) _get_cron_array() as $events ) {
				foreach ( array_keys( (array) $events ) as $hook ) {
					$this->assertStringStartsNotWith( 'perferrlog_', (string) $hook );
				}
			}
		}
	}
}
