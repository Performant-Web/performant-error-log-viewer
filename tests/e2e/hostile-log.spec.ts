import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, testsCli } from './utils/debug-log';

test.describe( 'Hostile log text', () => {
	test.afterEach( () => clearDebugLog() );

	test( 'is shown escaped: no markup, no control byte, no dialog', async ( { page } ) => {
		testsCli( 'cp wp-content/plugins/performant-error-log-viewer/tests/fixtures/logs/hostile.log wp-content/debug.log' );
		let dialogs = 0;
		page.on( 'dialog', async ( dialog ) => {
			dialogs++;
			await dialog.dismiss();
		} );
		await page.goto( '/wp-admin/tools.php?page=perferrlog' );
		const source = await ( await page.request.get( page.url() ) ).text();
		const body = source.slice( source.indexOf( '<table' ), source.indexOf( '</table>' ) );
		expect( body ).toContain( '<table' );
		expect( body ).toContain( 'Called from: Plugin:' ); // The hostile core fatal's caller line is on the page, escaped.
		expect( body ).not.toMatch( /<script/i );
		expect( body ).not.toMatch( /<[a-z][^>]*\sonerror\s*=/i );
		expect( body ).not.toMatch( /[\x00-\x08\x0B-\x1F\x7F]/ );
		expect( dialogs ).toBe( 0 );
	} );
} );
