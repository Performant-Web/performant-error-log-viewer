import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC §15.2 and §12 (F12): does ini_set( 'error_log' ) from a must-use file take effect on a fresh
// front-end request? F12's "Logging is on" must not claim something this host does not do. Not a PHPUnit
// test: PHPUnit's process has already loaded the mu-plugins, so it cannot prove a fresh request's ini value.
const FIXTURE = 'wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/own-log-probe.php';
const MU = 'wp-content/mu-plugins/perferrlog-own-log-probe.php';
const LOG = 'wp-content/uploads/perferrlog-own-probe.log';

function removeProbe(): void {
	testsCli( `rm -f ${ MU } ${ LOG }` );
}

function leftovers(): string {
	return testsCli( `ls ${ MU } ${ LOG } 2>/dev/null || true` ).trim();
}

test.describe( 'Own log host: ini_set( error_log ) from a must-use file', () => {
	test.afterAll( () => {
		removeProbe();
		expect( leftovers(), 'nothing from the probe left in mu-plugins or uploads' ).toBe( '' );
	} );

	test( 'a warning on a fresh front-end request lands in our own file', async ( { request } ) => {
		removeProbe();
		testsCli( `mkdir -p wp-content/mu-plugins wp-content/uploads && cp ${ FIXTURE } ${ MU }` );
		const versions = wpCli( `eval 'echo "PHP " . PHP_VERSION . ", WordPress " . get_bloginfo( "version" );'` ).trim();
		const n = Math.random().toString( 36 ).slice( 2, 12 );
		const probe = `perferrlog own-log probe ${ n }`;

		await request.get( `/?perferrlog_probe=warn&n=${ n }` );

		const log = testsCli( `cat ${ LOG } 2>/dev/null || true` );
		expect(
			log.includes( probe ),
			`ini_set( 'error_log' ) from a must-use file did not take effect on this stack (${ versions })`
		).toBe( true );
	} );
} );
