<?php
/**
 * Test-only must-use plugin: points PHP's error_log outside the web root (SPEC §8 F6).
 * Copied into the tests site's wp-content/mu-plugins by tests/e2e/public-check.spec.ts and removed after.
 *
 * @package Performant\ErrorLogViewer
 */

// phpcs:ignore WordPress.PHP.IniSet.Risky -- Test fixture.
ini_set( 'error_log', '/tmp/perferrlog-outside.log' );
