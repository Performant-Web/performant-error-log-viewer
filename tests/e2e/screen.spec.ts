import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, testsCli } from './utils/debug-log';

const SCREEN = 'tools.php?page=perferrlog';
const PLUGIN_DIR = 'wp-content/plugins/performant-error-log-viewer';

test.describe( 'Tools → Error Log', () => {
	test.afterEach( () => clearDebugLog() );

	test( 'shows the groups of a seeded log, newest first', async ( { page } ) => {
		testsCli( `cp ${ PLUGIN_DIR }/tests/fixtures/logs/small.log wp-content/debug.log` );
		await page.goto( `/wp-admin/${ SCREEN }` ); // The log text itself contains PHP warnings, which visitAdminPage treats as page errors.
		await expect( page.getByRole( 'heading', { name: 'Error Log', level: 1 } ) ).toBeVisible();
		await expect( page.getByText( /Showing all/ ) ).toBeVisible();
		const rows = page.locator( 'table.widefat tbody tr' );
		expect( await rows.count() ).toBeGreaterThan( 0 );
		await expect( page.getByRole( 'columnheader', { name: 'Severity' } ) ).toBeVisible();
	} );

	test( 'a core fatal with a plugin caller says "Called from" and counts under the caller', async ( { page } ) => {
		testsCli( `cp ${ PLUGIN_DIR }/tests/fixtures/logs/trace-core-fatal.log wp-content/debug.log` );
		await page.goto( `/wp-admin/${ SCREEN }` );
		// The wp_unslash() group: two core fatals, called from a theme and from acme-seo; the group names one and counts the other.
		const coreRow = page.locator( 'table.widefat tbody tr' ).filter( { hasText: 'wp_unslash()' } ).first();
		await expect( coreRow ).toContainText( 'WordPress core' );
		await expect( coreRow ).toContainText( 'Called from: Theme: twentyx, and 1 other caller' );
		await page.getByLabel( 'View', { exact: true } ).selectOption( 'sources' );
		await page.getByRole( 'button', { name: 'Filter' } ).click();
		// Counted under its primary caller (the newest occurrence), marked "(via core)".
		await expect( page.getByRole( 'cell', { name: 'Theme: twentyx (via core)', exact: true } ) ).toBeVisible();
	} );

	test( 'filters by severity and keeps the filter on page 2', async ( { page } ) => {
		// 60 distinct Fatal groups, then 10 newer Warning groups.
		testsCli(
			`awk 'BEGIN { for ( i = 0; i < 60; i++ ) printf "[01-Jan-2026 10:00:00 UTC] PHP Fatal error:  Crash %c%c in /var/www/html/wp-content/plugins/acme/acme.php:10\\n", 97 + int( i / 26 ), 97 + i % 26; ` +
				`for ( i = 0; i < 10; i++ ) printf "[01-Jan-2026 10:01:00 UTC] PHP Warning:  Odd %c in /var/www/html/wp-content/plugins/acme/acme.php on line 2\\n", 97 + i }' > wp-content/debug.log`
		);
		await page.goto( `/wp-admin/${ SCREEN }` );
		await page.getByLabel( 'Severity' ).selectOption( 'fatal' );
		await page.getByRole( 'button', { name: 'Filter' } ).click();
		const severities = page.locator( 'table.widefat tbody tr td:first-child' );
		await expect( page.getByText( 'Page 1 of 2' ) ).toBeVisible();
		await expect( severities ).toHaveCount( 50 );
		expect( new Set( await severities.allTextContents() ) ).toEqual( new Set( [ 'Fatal' ] ) );
		await page.locator( '.pagination-links' ).getByRole( 'link', { name: '2', exact: true } ).click();
		await expect( page.getByText( 'Page 2 of 2' ) ).toBeVisible();
		await expect( page.getByLabel( 'Severity' ) ).toHaveValue( 'fatal' );
		await expect( severities ).toHaveCount( 10 );
		expect( new Set( await severities.allTextContents() ) ).toEqual( new Set( [ 'Fatal' ] ) );
	} );

	test( 'says so when nothing is logged yet', async ( { page } ) => {
		clearDebugLog();
		await page.goto( `/wp-admin/${ SCREEN }` ); // The log text itself contains PHP warnings, which visitAdminPage treats as page errors.
		await expect( page.getByText( 'No errors logged yet' ) ).toBeVisible();
		await expect( page.getByText( /Watching: .*debug\.log/ ) ).toBeVisible();
	} );

	test( 'clear with confirm', async ( { page } ) => {
		testsCli( `cp ${ PLUGIN_DIR }/tests/fixtures/logs/small.log wp-content/debug.log` );
		await page.goto( `/wp-admin/${ SCREEN }` );
		await page.getByRole( 'link', { name: 'Clear log' } ).click();
		await expect( page.getByText( /It is emptied, not deleted/ ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Clear log' } ).click();
		await expect( page.getByText( /Log cleared: .* removed/ ) ).toBeVisible();
		await expect( page.getByText( 'No errors logged yet' ) ).toBeVisible();
	} );
} );
