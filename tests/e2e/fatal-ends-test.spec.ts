import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { MARKER, SCREEN, activateFixtures, readOption, removeFixtures, startTest } from './utils/conflict-test';

// SPEC F4 (sixth box), §6.4, §12 fatal-ends-test, §15.3: a real fatal from a plugin in the test set ends the
// test on the request that fatals; the next request loads the normal site; our screen names the file and plugin.
// PHPUnit only fakes the shutdown error, so this spec is the one that proves a real fatal does it.
const FATAL = 'perfconflict-fixture-fatal';
const FIXTURES = [ FATAL, MARKER ];
const FATAL_OPTION = 'perfconflict_fixture_fatal';
const FATAL_FILE = `plugins/${ FATAL }/${ FATAL }.php`;

/** The fixture fatals on every request while this option is 1, so it is on only for the one request under test. */
function setFatal( on: boolean ): void {
	testsCli( `wp option update ${ FATAL_OPTION } ${ on ? 1 : 0 } --skip-plugins --skip-themes` );
}

/** The fixture's fatal is expected: drop its lines so debug-log.spec.ts and bin/check count only real problems. */
function forgetFatalLines(): void {
	testsCli( `sed -i '/${ FATAL }/d' wp-content/debug.log 2>/dev/null || true` );
}

test.describe( 'Fatal ends the test', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => activateFixtures( FIXTURES ) );
	test.afterAll( () => {
		setFatal( false );
		removeFixtures( FIXTURES );
		forgetFatalLines();
	} );

	test( 'a real fatal ends the test, the next load is normal, and the screen names the file and plugin', async ( { page } ) => {
		// The checkbox is labelled with the plugin's name, not its folder.
		await startTest( page, [ 'Fixture: fatal' ] );

		// The locked-out case of §15.3: the admin request itself fatals.
		setFatal( true );
		const fatal = await page.goto( '/wp-admin/' );
		expect( fatal?.status() ).toBe( 500 );

		// Off again before any other request, or every visitor's request would fatal too.
		setFatal( false );

		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.perfconflict-banner' ) ).toHaveCount( 0 );
		expect( Object.keys( readOption( 'perfconflict_sessions' ) as object ) ).toEqual( [] );

		await page.goto( SCREEN );
		const content = page.locator( '#wpbody-content' );
		await expect( content ).toContainText( 'A fatal error ended the test' );
		await expect( content ).toContainText( FATAL_FILE );
		await expect( content ).toContainText( `Plugin: ${ FATAL }` );
	} );
} );
