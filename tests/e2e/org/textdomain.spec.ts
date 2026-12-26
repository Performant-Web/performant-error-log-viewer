import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testTranslation, wpCli } from '../utils/debug-log';

// Org pain suite, textdomain (QUALITY §3): in a non-English locale, our screen's heading is
// translated, and WordPress logs no early-load notice for our text domain (6.7+) and nothing
// from our files while visiting the screen, the Dashboard and the front end.
test.describe( 'Org pain suite: text domain', () => {
	test.beforeEach( () => {
		testTranslation( 'on' );
		wpCli( 'option update WPLANG de_DE' );
		wpCli( 'user meta update 1 locale de_DE' );
		clearDebugLog();
	} );

	test.afterEach( () => {
		wpCli( 'user meta delete 1 locale' );
		wpCli( 'option delete WPLANG' );
		testTranslation( 'off' );
		clearDebugLog();
	} );

	test( 'the heading is translated and nothing is loaded too early', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php?page=perferrlog' );
		await expect( page.getByRole( 'heading', { name: 'Fehlerprotokoll', level: 1 } ) ).toBeVisible();
		await page.goto( '/wp-admin/index.php' );
		await page.goto( '/' );

		const log = readDebugLog();
		expect( log ).not.toMatch( /_load_textdomain_just_in_time[^\n]*performant-error-log-viewer/ );
		expect( ourLogLines( log ) ).toEqual( [] );
	} );
} );
