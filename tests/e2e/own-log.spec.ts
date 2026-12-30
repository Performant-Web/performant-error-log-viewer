import { request as playwrightRequest, type Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deliberateNotice, perfHarness, perfSamples, testsCli, wpCli } from './utils/debug-log';

// F12 main flow (SPEC §8 F12, §10, §12; ROADMAP v0.3): start the own log, see a PHP notice from a
// front-end request in it, stop it, and read it still. axe runs on each view, and the front-end
// query count is the same with the own log on as off (frontend-zero's count, §10).
//
// It needs logging off to start. The dev stack turns WP_DEBUG_LOG on (compose.yaml), so on that
// stack the spec skips with the reason; it never edits wp-config.php to get around it (SPEC §6.3).
const SCREEN = '/wp-admin/tools.php?page=perferrlog';
const MU = 'wp-content/mu-plugins/perferrlog-own-log.php';
const NOTICE = 'perferrlog-deliberate-notice: the e2e debug.log check must catch this';
const HOME_RUNS = 5;
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

/** Whether the stack already logs (WP_DEBUG_LOG or a host setting), as ConfigCheck decides it. */
function loggingOn(): boolean {
	return wpCli( `eval 'echo Performant\\ErrorLogViewer\\Setup\\ConfigCheck::check()["logging_on"] ? "on" : "off";'` ).trim() === 'on';
}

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
	for ( let i = 0; i < HOME_RUNS; i++ ) {
		await visitor.get( '/', { maxRedirects: 0 } );
	}
	await visitor.dispose();
	const rows = perfSamples()[ '/' ] ?? [];
	expect( rows.length, 'home page samples' ).toBeGreaterThanOrEqual( HOME_RUNS );
	const counts = rows.map( ( row ) => row.queries ).sort( ( a, b ) => a - b );
	return counts[ Math.floor( counts.length / 2 ) ];
}

test.describe( 'Own log: start, see the log, stop', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		if ( loggingOn() ) {
			return;
		}
		deliberateNotice( false );
		testsCli( `rm -f ${ MU }` );
		perfHarness( 'on' );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		deliberateNotice( false );
		wpCli( `eval 'Performant\\ErrorLogViewer\\Setup\\OwnLog::stop();'` );
		testsCli( `rm -f ${ MU }` );
	} );

	test( 'start, see the notice in the log, stop, and keep reading it', async ( { page, baseURL } ) => {
		test.skip( loggingOn(), 'logging is already on in this stack' );

		await page.goto( SCREEN );
		expect( await seriousViolations( page ), 'axe at the start' ).toEqual( [] );
		const before = await homeQueries( baseURL );

		await page.getByRole( 'button', { name: 'Start logging' } ).click();
		await expect( page.locator( '.notice-success', { hasText: 'Logging started.' } ) ).toBeVisible();
		await expect( page.locator( '.notice', { hasText: 'nginx' } ) ).toBeVisible();
		expect( mustUseFileExists(), 'the must-use file is written' ).toBe( true );

		deliberateNotice( true );
		const response = await page.request.get( '/?perferrlog-deliberate-notice=1' );
		expect( response.status(), 'the front-end page loads' ).toBe( 200 );

		await page.goto( SCREEN );
		await expect( page.getByText( NOTICE ).first() ).toBeVisible();

		const during = await homeQueries( baseURL );
		expect( during, 'front-end queries with the own log on equal those with it off' ).toBe( before );

		await page.getByRole( 'link', { name: 'Stop logging' } ).click();
		await expect( page.getByRole( 'button', { name: 'Stop logging' } ) ).toBeVisible();
		expect( await seriousViolations( page ), 'axe on the confirm page' ).toEqual( [] );

		await page.getByRole( 'button', { name: 'Stop logging' } ).click();
		await expect( page.locator( '.notice-success', { hasText: 'Logging stopped.' } ) ).toBeVisible();
		expect( mustUseFileExists(), 'Stop logging removes the must-use file' ).toBe( false );

		await expect( page.getByText( NOTICE ).first(), 'the log is still read after stopping' ).toBeVisible();
		expect( await seriousViolations( page ), 'axe after stopping' ).toEqual( [] );
	} );
} );
