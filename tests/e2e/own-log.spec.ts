import { request as playwrightRequest, type Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, testsCli, wpCli } from './utils/debug-log';

// F12 main flow (SPEC §8 F12, §10, §12; ROADMAP v0.3): start the own log, see a PHP notice from a
// front-end request in it, stop it, and find the file kept. axe runs on each view, and the front-end
// query count is the same with the own log on as off (frontend-zero's count, §10).
//
// It needs logging off to start. The dev stack turns WP_DEBUG_LOG on (compose.yaml), so the spec installs a
// test-only must-use file that empties error_log (fixtures/logging-off.php) and the site looks like one with
// no log. It never edits wp-config.php (SPEC §6.3).
const SCREEN = '/wp-admin/tools.php?page=perferrlog';
const MU = 'wp-content/mu-plugins/perferrlog-own-log.php';
const OFF = 'wp-content/mu-plugins/0-perferrlog-logging-off.php';
const OFF_FIXTURE = 'wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/logging-off.php';
// The notice file must load after the own log's file (mu-plugins load alphabetically), so its notice goes to
// the own log, as a plugin's would; the shared helper's name loads before it.
const NOTICE_MU = 'wp-content/mu-plugins/zz-perferrlog-deliberate-notice.php';
const NOTICE_FIXTURE = 'wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/deliberate-notice-loader.php';
const NOTICE = 'perferrlog-deliberate-notice: the e2e debug.log check must catch this';
const HOME_RUNS = 5;
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

function mustUseFileExists(): boolean {
	return testsCli( `ls ${ MU } 2>/dev/null || true` ).trim() !== '';
}

/** Serious and critical axe violations in the screen's content, one line each. */
async function seriousViolations( page: Page ): Promise< string[] > {
	await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
	return page.evaluate( async ( tags ) => {
		// @ts-expect-error axe is injected above.
		const result = await window.axe.run( '#wpbody-content', { runOnly: { type: 'tag', values: tags } } );
		return result.violations
			.filter( ( v: { impact: string } ) => 'serious' === v.impact || 'critical' === v.impact )
			.map( ( v: { id: string; impact: string; nodes: { target: unknown[] }[] } ) => `${ v.impact } ${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` );
	}, TAGS );
}

/** Median front-end query count of the home page, measured server-side by the perf harness, anonymous. */
async function homeQueries( baseURL: string | undefined ): Promise< number > {
	const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	await visitor.get( '/', { maxRedirects: 0 } ); // Warm-up, unmeasured.
	perfSamples(); // Empties the samples so far.
	for ( let i = 0; i < HOME_RUNS; i++ ) {
		await visitor.get( '/', { maxRedirects: 0, headers: { 'X-Perferrlog-Perf': '1' } } );
	}
	await visitor.dispose();
	const rows = perfSamples()[ '/' ] ?? [];
	expect( rows.length, 'home page samples' ).toBeGreaterThanOrEqual( HOME_RUNS );
	const counts = rows.map( ( row ) => row.queries ).sort( ( a, b ) => a - b );
	return counts[ Math.floor( counts.length / 2 ) ];
}

test.describe( 'Own log: start, see the log, stop', () => {
	test.describe.configure( { mode: 'serial' } );

	let started = false;

	test.beforeAll( () => {
		testsCli( `rm -f ${ NOTICE_MU } ${ MU }; mkdir -p wp-content/mu-plugins && cp ${ OFF_FIXTURE } ${ OFF }` );
		perfHarness( 'on' );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		testsCli( `rm -f ${ NOTICE_MU }` );
		// Only a log this spec started: never touch one the stack had before.
		if ( started ) {
			wpCli( `eval 'Performant\\ErrorLogViewer\\Setup\\OwnLog::stop();'` );
			testsCli( `rm -f ${ MU }` );
		}
		testsCli( `rm -f ${ OFF }` );
	} );

	test( 'start, see the notice in the log, stop, and keep the file', async ( { page, baseURL } ) => {

		await page.goto( SCREEN );
		await expect( page.getByRole( 'button', { name: 'Start logging' } ), 'the screen offers to start (logging looks off)' ).toBeVisible();
		expect( await seriousViolations( page ), 'axe at the start' ).toEqual( [] );
		const before = await homeQueries( baseURL );

		started = true;
		await page.getByRole( 'button', { name: 'Start logging' } ).click();
		await expect( page.locator( '.notice-success', { hasText: 'Logging started.' } ) ).toBeVisible();
		await expect( page.locator( '.notice', { hasText: 'nginx' } ) ).toBeVisible();
		expect( await seriousViolations( page ), 'axe after starting' ).toEqual( [] );
		expect( mustUseFileExists(), 'the must-use file is written' ).toBe( true );

		testsCli( `cp ${ NOTICE_FIXTURE } ${ NOTICE_MU }` );
		const response = await page.request.get( '/?perferrlog-deliberate-notice=1' );
		expect( response.status(), 'the front-end page loads' ).toBe( 200 );

		await page.goto( SCREEN );
		await expect( page.getByText( NOTICE ).first() ).toBeVisible();

		const during = await homeQueries( baseURL );
		expect( during, 'front-end queries with the own log on equal those with it off' ).toBe( before );

		await page.getByText( 'Set up logging', { exact: true } ).click(); // The panel is closed while logging works.
		await page.getByRole( 'link', { name: 'Stop logging' } ).click();
		await expect( page.getByRole( 'button', { name: 'Stop logging' } ) ).toBeVisible();
		expect( await seriousViolations( page ), 'axe on the confirm page' ).toEqual( [] );

		await page.getByRole( 'button', { name: 'Stop logging' } ).click();
		await expect( page.locator( '.notice-success', { hasText: 'Logging stopped.' } ) ).toBeVisible();
		expect( mustUseFileExists(), 'Stop logging removes the must-use file' ).toBe( false );

		// The file stays on disk (F12). The screen reads the running error_log (F3), which is empty again, so it
		// does not list the file after the stop: see the PR description.
		expect( testsCli( `grep -rl '${ NOTICE }' wp-content/uploads/perferrlog-*/ || true` ).trim(), 'the log file is kept after stopping' ).not.toBe( '' );
		expect( await seriousViolations( page ), 'axe after stopping' ).toEqual( [] );
	} );
} );
