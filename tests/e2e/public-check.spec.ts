import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, outboundLogger, outboundRequests, testsCli, wpCli } from './utils/debug-log';

// "Is this log public?" (SPEC §8 F6) compared with the web server's own answer for the same URL,
// read with Playwright's request fixture. The screen's mapping mirrors PublicCheck::classify().
const SCREEN = '/wp-admin/tools.php?page=perferrlog';
const LOG_URL = '/wp-content/debug.log';
const LINE = '[01-Jan-2026 10:00:00 UTC] PHP Warning:  Public check line in /var/www/html/wp-content/plugins/acme/acme.php:10';
const HTACCESS = 'wp-content/.htaccess';
const MU = 'wp-content/mu-plugins/perferrlog-outside-log.php';
const OUTSIDE_LOG = '/tmp/perferrlog-outside.log';
const BUTTON = 'Check if this log is public';

function cleanUp(): void {
	testsCli( `rm -f ${ HTACCESS } ${ MU } ${ OUTSIDE_LOG }` );
	wpCli( 'option delete perferrlog_public_check' );
	outboundLogger( 'off' );
	clearDebugLog();
}

function seedLog(): void {
	testsCli( `printf '%s\\n' '${ LINE }' > wp-content/debug.log` );
}

test.describe( 'Is this log public?', () => {
	test.beforeEach( () => {
		cleanUp();
		seedLog();
	} );
	test.afterEach( cleanUp );

	test( 'public: the server serves the log and the screen says so', async ( { page, request } ) => {
		const response = await request.get( LOG_URL );
		expect( response.status() ).toBe( 200 );
		expect( await response.text() ).toContain( 'Public check line' );

		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: BUTTON } ).click();
		await expect( page.getByText( /Anyone can download this log from .*wp-content\/debug\.log/ ) ).toBeVisible();
		await expect( page.getByText( 'Not downloadable from outside' ) ).toHaveCount( 0 );
	} );

	test( 'not public: the server refuses the log and the screen says so', async ( { page, request } ) => {
		testsCli( `printf '<Files "debug.log">\\nRequire all denied\\n</Files>\\n' > ${ HTACCESS }` );
		const response = await request.get( LOG_URL );
		expect( [ 403, 404, 410 ] ).toContain( response.status() );

		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: BUTTON } ).click();
		await expect( page.getByText( 'Not downloadable from outside' ) ).toBeVisible();
		await expect( page.getByText( /Anyone can download this log/ ) ).toHaveCount( 0 );
	} );

	test( 'outside the web root: a sentence, no button, no request', async ( { page } ) => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/outside-log.php ${ MU } && ` +
				`printf '%s\\n' '${ LINE }' > ${ OUTSIDE_LOG } && chmod 666 ${ OUTSIDE_LOG }`
		);
		outboundLogger( 'on' );

		await page.goto( SCREEN );
		await expect( page.getByText( 'This log is outside the web root' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: BUTTON } ) ).toHaveCount( 0 );
		expect( outboundRequests() ).toEqual( [] );
	} );

	test( 'nothing is left behind', () => {
		cleanUp();
		const left = testsCli( `ls ${ HTACCESS } ${ MU } ${ OUTSIDE_LOG } 2>/dev/null || true` ).trim();
		expect( left ).toBe( '' );
		expect( wpCli( 'option get perferrlog_public_check' ).trim() ).toBe( '' );
	} );
} );
