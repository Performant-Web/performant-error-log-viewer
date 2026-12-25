<?php
/**
 * A parser failure never becomes a fatal (SPEC §8 F8).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Tests;

use Performant\ErrorLogViewer\Admin\LogScreen;
use Performant\ErrorLogViewer\Tests\Support\LogFixtures;
use WP_UnitTestCase;

/**
 * Covers the failed state.
 */
class FailureTest extends WP_UnitTestCase {

	public function tear_down() {
		LogFixtures::cleanup();
		parent::tear_down();
	}

	public function test_a_throwing_filter_gives_the_failed_state_with_the_reason() {
		add_filter(
			'perferrlog_normaliser_rules',
			static function () {
				throw new \RuntimeException( 'rules exploded' );
			}
		);
		$model = LogScreen::build(
			array(
				'source' => 'host',
				'path'   => LogFixtures::copy( 'small.log' ),
				'folder' => '',
				'state'  => 'ok',
			),
			1048576
		);
		$this->assertSame( 'failed', $model['state'] );
		$this->assertSame( 'rules exploded', $model['reason'] );
	}
}
