<?php
/**
 * The readme describes v0.1 and quotes the screen's own messages.
 *
 * @package Performant\ErrorLogViewer
 */

declare( strict_types=1 );

namespace Performant\ErrorLogViewer\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Readme content tests.
 */
final class ReadmeTest extends TestCase {

	private function readme(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	private function source(): string {
		$all = '';
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$all .= file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}
		}
		return $all;
	}

	public function test_short_description_fits(): void {
		$parts = preg_split( '/\R\R/', $this->readme() );
		$this->assertLessThanOrEqual( 150, strlen( trim( $parts[1] ) ) );
	}

	public function test_messages_appear_in_readme_and_source(): void {
		foreach ( array( 'No errors logged yet', 'Could not read the log', 'Format not recognised, showing raw lines', 'Not downloadable from outside', 'Showing the last', 'Called from', 'Caller not found in the first 200 trace lines' ) as $message ) {
			$this->assertStringContainsString( $message, $this->readme(), $message );
			$this->assertStringContainsString( $message, $this->source(), $message );
		}
	}

	public function test_config_lines_verbatim(): void {
		foreach ( array( "define( 'WP_DEBUG', true );", "define( 'WP_DEBUG_LOG', true );", "define( 'WP_DEBUG_DISPLAY', false );", "@ini_set( 'display_errors', 0 );" ) as $line ) {
			$this->assertStringContainsString( $line, $this->readme() );
		}
	}

	public function test_sections_exist(): void {
		$this->assertStringContainsString( '== External services ==', $this->readme() );
		$this->assertStringContainsString( '== Privacy ==', $this->readme() );
	}
}
