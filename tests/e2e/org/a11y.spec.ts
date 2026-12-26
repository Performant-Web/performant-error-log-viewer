import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, testsCli } from '../utils/debug-log';

// Org pain suite, a11y (QUALITY §3, SPEC F10): axe-core on each state of Tools → Error Log.
// No serious or critical violation, with the WCAG 2.2 AA rule tags.
const SCREEN = '/wp-admin/tools.php?page=perferrlog';
const PLUGIN_DIR = 'wp-content/plugins/performant-error-log-viewer';
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

function seedSmallLog(): void {
	testsCli( `cp ${ PLUGIN_DIR }/tests/fixtures/logs/small.log wp-content/debug.log` );
}

/** Serious and critical axe violations in our screen's content (WordPress's own admin bar and menu are core's), one line each. */
async function seriousViolations( page: Page ): Promise< string[] > {
	await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
	const violations = await page.evaluate( async ( tags ) => {
		// @ts-expect-error axe is injected above.
		const result = await window.axe.run( '#wpbody-content', { runOnly: { type: 'tag', values: tags } } );
		return result.violations
			.filter( ( v: { impact: string } ) => 'serious' === v.impact || 'critical' === v.impact )
			.map( ( v: { id: string; impact: string; nodes: { target: unknown[] }[] } ) => `${ v.impact } ${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` );
	}, TAGS );
	return violations;
}

test.describe( 'Org pain suite: accessibility', () => {
	test.afterEach( () => clearDebugLog() );

	test( 'groups (seeded log)', async ( { page } ) => {
		seedSmallLog();
		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { name: 'Error Log', level: 1 } ) ).toBeVisible();
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'empty (no log)', async ( { page } ) => {
		testsCli( 'rm -f wp-content/debug.log' );
		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { name: 'Error Log', level: 1 } ) ).toBeVisible();
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'by-plugin view', async ( { page } ) => {
		seedSmallLog();
		await page.goto( `${ SCREEN }&view=sources` );
		await expect( page.getByLabel( 'View', { exact: true } ) ).toHaveValue( 'sources' );
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'no match after a search', async ( { page } ) => {
		seedSmallLog();
		await page.goto( `${ SCREEN }&s=zzz-no-such-text-zzz` );
		await expect( page.getByText( /No match in the part of the log read/ ) ).toBeVisible();
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'Clear confirm view', async ( { page } ) => {
		seedSmallLog();
		await page.goto( SCREEN );
		await page.getByRole( 'link', { name: 'Clear log' } ).click();
		await expect( page.getByRole( 'button', { name: 'Clear log' } ) ).toBeVisible();
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'Copy for support view', async ( { page } ) => {
		seedSmallLog();
		await page.goto( SCREEN );
		await page.getByRole( 'link', { name: 'Copy for support' } ).click();
		await expect( page ).toHaveURL( /perferrlog_action=support/ );
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );
} );
