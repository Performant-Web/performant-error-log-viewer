<?php
/**
 * Starts our own log through the same call as the Start logging button, for the lifecycle spec. The button is
 * not offered while another log is active, and the e2e site keeps debug.log on, so the spec cannot click it.
 *
 * @package Performant\ErrorLogViewer
 */

$perferrlog_result = Performant\ErrorLogViewer\Setup\OwnLog::start();
echo $perferrlog_result['ok'] ? 'started' : 'failed: ' . $perferrlog_result['message'];
