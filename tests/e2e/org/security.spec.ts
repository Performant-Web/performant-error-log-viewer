import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext, Browser } from '@playwright/test';
import { securityProbe, testsCli, wpCli } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
//
// Both admin-post actions (SPEC §9: `perferrlog_clear`, `perferrlog_check_public`) are POST-only and
// check `manage_options` (super administrator on multisite) and a nonce named like the action. What
// they would change is the log file (clear) and the stored public-check result (check_public); each
// refusal below leaves both as they were.
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST = [ 'admin_post_perferrlog_check_public', 'admin_post_perferrlog_clear', 'admin_post_perferrlog_start_logging', 'admin_post_perferrlog_stop_logging' ];
const SUBSCRIBER = { username: 'perferrlog_subscriber', email: 'perferrlog-subscriber@example.com', password: 'subscriber-password' };
const LOG = 'wp-content/debug.log';
const FIXTURE_LOG = 'wp-content/plugins/performant-error-log-viewer/tests/fixtures/logs/small.log';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

/** What a refused request must leave alone: the log's bytes and the stored public-check result. */
function state(): string {
	return JSON.stringify( [ testsCli( `wc -c < ${ LOG }` ).trim(), wpCli( 'option get perferrlog_public_check --format=json' ).trim() ] );
}

/** A request context logged in as the subscriber, with no cookies of the administrator. */
async function subscriberRequest( browser: Browser ): Promise< { request: APIRequestContext; close: () => Promise< void > } > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), SUBSCRIBER.username, SUBSCRIBER.password );
	return { request: context.request, close: () => context.close() };
}

async function nonceFor( request: APIRequestContext, action: string ): Promise< string > {
	const response = await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ action }` );
	expect( response.status(), 'the probe gives a logged-in user their nonce' ).toBe( 200 );
	return ( ( await response.json() ) as Probe ).nonce;
}

async function post( request: APIRequestContext, action: string, nonce?: string ): Promise< number > {
	const form: Record< string, string > = { action };
	if ( nonce !== undefined ) {
		form._wpnonce = nonce;
	}
	const response = await request.post( '/wp-admin/admin-post.php', { form, maxRedirects: 0 } );
	return response.status();
}

test.describe( 'Org pain suite: our entry points', () => {
	let subscriberId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		subscriberId = ( await requestUtils.createUser( { ...SUBSCRIBER, roles: [ 'subscriber' ] } ) ).id;
		testsCli( `cp ${ FIXTURE_LOG } ${ LOG }` );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		securityProbe( 'off' );
		testsCli( `: > ${ LOG }` );
		if ( subscriberId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ subscriberId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	for ( const hook of ADMIN_POST ) {
		const action = hook.replace( /^admin_post_/, '' );

		test( `${ action } refuses anonymous users, subscribers, and the administrator without a valid nonce`, async ( { page, browser } ) => {
			const before = state();
			expect( before, 'the log has content, so a clear would be seen' ).not.toContain( '"0"' );

			const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			expect( await post( anonymous.request, action ), 'anonymous' ).toBeGreaterThanOrEqual( 400 );
			await anonymous.close();

			const subscriber = await subscriberRequest( browser );
			const own = await nonceFor( subscriber.request, action );
			expect( own, 'the subscriber has a valid nonce of their own' ).not.toBe( '' );
			expect( await post( subscriber.request, action, own ), 'subscriber with their own valid nonce' ).toBe( 403 );
			await subscriber.close();

			expect( await post( page.request, action ), 'administrator without a nonce' ).toBe( 403 );
			expect( await post( page.request, action, 'notanonce' ), 'administrator with a wrong nonce' ).toBe( 403 );
			expect( await post( page.request, action, await nonceFor( page.request, 'some_other_action' ) ), 'administrator with a nonce for another action' ).toBe( 403 );

			expect( state(), 'nothing changed' ).toBe( before );
		} );
	}
} );
