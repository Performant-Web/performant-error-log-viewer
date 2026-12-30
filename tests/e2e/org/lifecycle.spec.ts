import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → start our own log
// → deactivate → uninstall, with nothing of ours in debug.log and, after uninstall, nothing
// with our prefix left (tests/e2e/fixtures/leftovers.php). Deactivation runs through WP-CLI: the hook that
// stops the own log is registered on the admin screen and WP-CLI only, so a REST deactivation would not run it.
// Uninstall runs uninstall.php through WP-CLI with --skip-delete: the plugin's folder is this checkout, which
// deleting would remove. When the plugin can keep its data on uninstall, the PR that adds the choice adds a
// second run with it ticked.
const MU = 'wp-content/mu-plugins/perferrlog-own-log.php';

function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/leftovers.php' ) );
}

function muFileExists(): boolean {
	return testsCli( `test -f ${ MU } && echo yes || echo no` ).trim() === 'yes';
}

function ownLogFolders(): string {
	return testsCli( 'ls -d wp-content/uploads/perferrlog-*/ 2>/dev/null || true' ).trim();
}

/**
 * Start our own log with the call the Start logging button makes. The button is not offered while another log is
 * active, and the e2e site keeps debug.log on, so the spec cannot click it (see the fixture).
 */
function startOwnLog(): void {
	expect( wpCli( 'eval-file wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/start-own-log.php' ) ).toContain( 'started' );
	expect( muFileExists(), 'the must-use file exists after starting the own log' ).toBe( true );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, start our own log, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		startOwnLog();
		const folders = ownLogFolders();
		expect( folders, 'our log folder exists after Start logging' ).not.toBe( '' );

		wpCli( 'plugin deactivate performant-error-log-viewer' );
		expect( muFileExists(), 'no must-use file after deactivation' ).toBe( false );
		expect( ownLogFolders(), 'deactivation keeps the log folder' ).toBe( folders );

		expect( wpCli( 'plugin uninstall performant-error-log-viewer --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );
} );
