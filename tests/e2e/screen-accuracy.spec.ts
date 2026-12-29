import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { clearDebugLog, testsCli } from './utils/debug-log';

// The numbers on Tools → Error Log, compared with the log file read outside the plugin's parser:
// `wc -c` for bytes, `grep -c` for entries, and core's size_format() for the text (SPEC §8 F1, F2, F5, F7, F8).
const SCREEN = '/wp-admin/tools.php?page=perferrlog';
const LOG = 'wp-content/debug.log';
const MESSAGES = 120; // Distinct messages the generator writes.
const PER_PAGE = 50; // Group\Filter::PER_PAGE.
const PLUGIN_LINE = 'in /var/www/html/wp-content/plugins/acme/acme.php';

// Message i has severity i % 3 and is written (i % 4) + 1 times, so the counts differ per group.
const SEVERITIES = [
	{ filter: 'fatal', pattern: 'PHP Fatal error:' },
	{ filter: 'warning', pattern: 'PHP Warning:' },
	{ filter: 'notice', pattern: 'PHP Notice:' },
];

function generateKnownLog(): void {
	testsCli(
		`awk 'BEGIN { split( "PHP Fatal error:|PHP Warning:|PHP Notice:", p, "|" ); ` +
			`for ( i = 0; i < ${ MESSAGES }; i++ ) for ( r = 0; r < i % 4 + 1; r++ ) ` +
			`printf "[01-Jan-2026 10:%02d:00 UTC] %s  Item %c%c%c in /var/www/html/wp-content/plugins/acme/acme.php:10\\n", r, p[ i % 3 + 1 ], 97 + int( i / 676 ), 97 + int( i / 26 ) % 26, 97 + i % 26 }' > ${ LOG }`
	);
}

function generateLargeLog(): void {
	// Just over the 1 MB default window: 14000 entries of about 90 bytes, each distinct.
	testsCli(
		`awk 'BEGIN { for ( i = 0; i < 14000; i++ ) printf "[01-Jan-2026 10:00:00 UTC] PHP Warning:  Large entry %d ${ PLUGIN_LINE }:10\\n", i }' > ${ LOG }`
	);
}

const bytes = (): number => parseInt( testsCli( `wc -c < ${ LOG }` ).trim(), 10 );
const entries = ( pattern: string ): number => parseInt( testsCli( `grep -c '${ pattern }' ${ LOG } || true` ).trim(), 10 );

/** WordPress's own size_format(), not the plugin's code. */
const sizeFormat = ( n: number, decimals: number ): string => testsCli( `wp eval 'echo size_format( ${ n }, ${ decimals } );'` ).trim();

/** The sum of a column over every page of a view. */
async function sumColumn( page: Page, query: string, column: number ): Promise< number > {
	let sum = 0;
	for ( let paged = 1; ; paged++ ) {
		await page.goto( `${ SCREEN }&${ query }&paged=${ paged }` );
		// Wait for the table, so the pager check below reads a rendered page.
		await expect( page.locator( 'table.widefat' ) ).toBeVisible();
		const cells = page.locator( `table.widefat tbody tr td:nth-child(${ column })` );
		const texts = await cells.allTextContents();
		sum += texts.reduce( ( total, text ) => total + parseInt( text, 10 ), 0 );
		// A one-page view prints no pager (FilterBar::print_pages), so count() instead of waiting for it.
		const pager = page.locator( '.displaying-num' );
		const pages = ( await pager.count() ) ? parseInt( ( ( await pager.first().textContent() ) ?? '' ).replace( /.* of /, '' ), 10 ) : 1;
		if ( paged >= pages ) {
			return sum;
		}
	}
}

test.describe( 'Error Log screen: numbers match the file', () => {
	test.afterAll( () => clearDebugLog() );

	test( 'summary, severity counts, by-plugin total, page count and clear', async ( { page } ) => {
		generateKnownLog();
		const size = bytes();

		await page.goto( SCREEN );
		await expect( page.getByText( `Showing all ${ sizeFormat( size, 1 ) }.` ) ).toBeVisible();

		for ( const { filter, pattern } of SEVERITIES ) {
			expect( await sumColumn( page, `severity=${ filter }`, 4 ) ).toBe( entries( pattern ) );
		}

		const allEntries = entries( 'PHP ' );
		expect( await sumColumn( page, 'view=sources', 2 ) ).toBe( allEntries );
		expect( await sumColumn( page, 'view=groups', 4 ) ).toBe( allEntries );

		await page.goto( SCREEN );
		await expect( page.getByText( `Page 1 of ${ Math.ceil( MESSAGES / PER_PAGE ) }` ) ).toBeVisible();

		const beforeClear = bytes();
		await page.getByRole( 'link', { name: 'Clear log' } ).click();
		await page.getByRole( 'button', { name: 'Clear log' } ).click();
		await expect( page.getByText( `Log cleared: ${ sizeFormat( beforeClear, 1 ) } removed.` ) ).toBeVisible();
	} );

	test( 'a log above the window says "Showing the last 1 MB of X"', async ( { page } ) => {
		generateLargeLog();
		const size = bytes();
		expect( size ).toBeGreaterThan( 1048576 );

		await page.goto( SCREEN );
		await expect( page.getByText( `Showing the last ${ sizeFormat( 1048576, 0 ) } of ${ sizeFormat( size, 1 ) }.` ) ).toBeVisible();
	} );
} );
