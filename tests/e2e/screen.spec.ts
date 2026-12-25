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
