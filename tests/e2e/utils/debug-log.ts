import { execFileSync } from 'node:child_process';

// wp-content/debug.log of the site under test, read and cleared through wp-env's tests-cli
// container, or directly when the tests run inside the site's own container (bin/check sets
// PERFERRLOG_WP_ROOT to the WordPress folder).
const PLUGIN_PATH = 'plugins/performant-error-log-viewer/';

export function testsCli( script: string ): string {
	const options = { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } as const;
	const root = process.env.PERFERRLOG_WP_ROOT;
	if ( root ) {
		return execFileSync( 'sh', [ '-c', script ], { ...options, cwd: root } );
	}
	return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'sh', '-c', script ], options );
}

export function clearDebugLog(): void {
	testsCli( ': > wp-content/debug.log' );
}

/** Test-only switch: a deliberate PHP notice from our plugin's folder (tests/e2e/fixtures/deliberate-notice.php). */
export function deliberateNotice( on: boolean ): void {
	testsCli(
		on
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/deliberate-notice-loader.php wp-content/mu-plugins/perferrlog-deliberate-notice.php'
			: 'rm -f wp-content/mu-plugins/perferrlog-deliberate-notice.php'
	);
}

export function readDebugLog(): string {
	return testsCli( 'cat wp-content/debug.log 2>/dev/null || true' );
}

/**
 * Lines that are ours: anything mentioning our plugin's files, and any fatal error.
 * Core and other plugins may log deprecations on trunk or new PHP versions; those aren't ours to fix.
 */
export function ourLogLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( PLUGIN_PATH ) || /PHP Fatal error/.test( line ) );
}

/**
 * Test-only performance harness (tests/e2e/fixtures/perf-mu-plugin.php, QUALITY §5): `on` copies it into
 * the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function perfHarness( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/perf-mu-plugin.php wp-content/mu-plugins/perferrlog-perf.php && rm -f wp-content/perferrlog-perf.json'
			: 'rm -f wp-content/mu-plugins/perferrlog-perf.php wp-content/perferrlog-perf.json'
	);
}

/** The harness's samples so far, keyed by request URI, then emptied. */
export function perfSamples(): Record< string, { queries: number; query_ms: number; memory: number; total_ms: number }[] > {
	const json = testsCli( 'cat wp-content/perferrlog-perf.json 2>/dev/null || true; rm -f wp-content/perferrlog-perf.json' );
	return json.trim() ? JSON.parse( json ) : {};
}

/**
 * Test-only outbound request logger (tests/e2e/fixtures/outbound-logger.php, QUALITY §3): `on` copies it
 * into the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function outboundLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/outbound-logger.php wp-content/mu-plugins/perferrlog-outbound.php && rm -f wp-content/perferrlog-outbound.jsonl'
			: 'rm -f wp-content/mu-plugins/perferrlog-outbound.php wp-content/perferrlog-outbound.jsonl'
	);
}

export type OutboundRequest = { url: string; loopback: boolean; callers: string[] };

/** The requests the logger has seen so far, then emptied. */
export function outboundRequests(): OutboundRequest[] {
	const lines = testsCli( 'cat wp-content/perferrlog-outbound.jsonl 2>/dev/null || true; rm -f wp-content/perferrlog-outbound.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as OutboundRequest );
}

/** Run every cron event that is due, as WP-Cron would. */
export function runDueCron(): void {
	testsCli( 'wp cron event run --due-now' );
}

/** Each autoloaded option's size in bytes (name and value), keyed by name. */
export function autoloadedOptions(): Record< string, number > {
	return JSON.parse(
		testsCli( `wp eval '$sizes = array(); foreach ( wp_load_alloptions() as $name => $value ) { $sizes[ $name ] = strlen( $name ) + strlen( (string) $value ); } echo wp_json_encode( $sizes );'` )
	);
}

/** Delete our options (perferrlog_*), so the next activation starts as a first one. */
export function forgetOurOptions(): void {
	testsCli( `wp option list --search='perferrlog_*' --field=option_name | xargs -r -n1 wp option delete` );
}

/**
 * WP-CLI on the site under test, for a command the spec builds from its own constants (never from
 * test input). A failing command returns what it printed to stdout, so the spec can decide.
 */
export function wpCli( command: string ): string {
	return testsCli( `wp ${ command } || true` );
}

/**
 * Test-only security probe (tests/e2e/fixtures/security-probe.php, #42): `on` copies it into the tests
 * site's mu-plugins, `off` removes it.
 */
export function securityProbe( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-error-log-viewer/tests/e2e/fixtures/security-probe.php wp-content/mu-plugins/perferrlog-security-probe.php'
			: 'rm -f wp-content/mu-plugins/perferrlog-security-probe.php'
	);
}

const TEST_TRANSLATION = 'wp-content/languages/plugins/performant-error-log-viewer-de_DE.mo';

/** A minimal gettext .mo file (no hash table; WordPress needs the header entry, so keep the '' key first) for the given msgid → msgstr pairs. */
function buildMo( pairs: Record< string, string > ): Buffer {
	const entries = Object.entries( pairs ).map( ( [ id, str ] ) => [ Buffer.from( id ), Buffer.from( str ) ] );
	const count = entries.length;
	const originalsAt = 28;
	const translationsAt = originalsAt + count * 8;
	let offset = translationsAt + count * 8;
	const header = Buffer.alloc( translationsAt + count * 8 );
	[ 0x950412de, 0, count, originalsAt, translationsAt, 0, 0 ].forEach( ( value, i ) => header.writeUInt32LE( value, i * 4 ) );
	const strings: Buffer[] = [];
	for ( const [ column, base ] of [ [ 0, originalsAt ], [ 1, translationsAt ] ] ) {
		entries.forEach( ( entry, i ) => {
			const text = entry[ column ];
			header.writeUInt32LE( text.length, base + i * 8 );
			header.writeUInt32LE( offset, base + i * 8 + 4 );
			strings.push( Buffer.concat( [ text, Buffer.from( [ 0 ] ) ] ) );
			offset += text.length + 1;
		} );
	}
	return Buffer.concat( [ header, ...strings ] );
}

/** Test-only German translation of ours that translates "Error Log" (and nothing else), or removes it. */
export function testTranslation( action: 'on' | 'off' ): void {
	if ( 'off' === action ) {
		testsCli( `rm -f ${ TEST_TRANSLATION }` );
		return;
	}
	const base64 = buildMo( { '': 'Content-Type: text/plain; charset=UTF-8\nPlural-Forms: nplurals=2; plural=(n != 1);\n', 'Error Log': 'Fehlerprotokoll' } ).toString( 'base64' );
	testsCli( `mkdir -p wp-content/languages/plugins && echo ${ base64 } | base64 -d > ${ TEST_TRANSLATION }` );
}
