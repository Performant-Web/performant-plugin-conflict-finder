import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { MARKER, SCREEN, activateFixtures, answer, onStep, readOption, removeFixtures, seesMarker, startTest } from './utils/conflict-test';

// SPEC §6.1, §12 never-writes-plugin-list: a plugin that rewrites the active plugins and the theme on
// every request it loads in, kept on through a test, changes none of them for the tester's requests.
const WRITER = 'perfconflict-fixture-writer';
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon', WRITER ];
const WATCHED = [ 'active_plugins', 'template', 'stylesheet' ];

// The writer writes only while this flag is 1 (#11). Set with plugins skipped, so this request never runs it.
function writerFlag( on: boolean ): void {
	testsCli( `wp option update perfconflict_fixture_writer ${ on ? 1 : 0 } --skip-plugins --skip-themes` );
}

test.describe( 'Never writes the plugin list', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		writerFlag( false );
		// So the "Last result" heading below can only come from this test's result.
		testsCli( 'wp option delete perfconflict_last_result --skip-plugins --skip-themes || true' );
	} );
	test.afterAll( () => {
		writerFlag( false );
		testsCli( 'wp option delete perfconflict_fixture_writer --skip-plugins --skip-themes || true' );
		removeFixtures( FIXTURES );
	} );

	test( 'the active plugins and theme are unchanged after a test with a writer kept on', async ( { page } ) => {
		const before = WATCHED.map( ( name ) => JSON.stringify( readOption( name ) ) );
		await startTest( page, [ 'Fixture: writer' ] );
		expect( await onStep( page ) ).toBe( true );

		writerFlag( true );
		let visited = 0;
		try {
			// At two steps, the tester loads the front end and an admin page while the writer is armed.
			// The answer between them comes from the screen, so it is a tester's request too.
			while ( visited < 2 && ( await onStep( page ) ) ) {
				await page.goto( '/' );
				await page.goto( '/wp-admin/profile.php' );
				visited++;
				expect( WATCHED.map( ( name ) => JSON.stringify( readOption( name ) ) ), `the options after step ${ visited }` ).toEqual( before );
				if ( visited < 2 ) {
					await answer( page, ( await seesMarker( page ) ) ? 'Still broken' : 'Fixed' );
				}
			}
		} finally {
			writerFlag( false );
		}
		expect( visited, 'the tester loaded pages at two steps' ).toBe( 2 );

		// The loop answers from the screen, so the page must be back on it: the profile page has no step.
		await page.goto( SCREEN );
		for ( let guard = 0; guard < 20 && ( await onStep( page ) ); guard++ ) {
			await answer( page, ( await seesMarker( page ) ) ? 'Still broken' : 'Fixed' );
		}
		expect( await onStep( page ) ).toBe( false );
		await expect( page.getByRole( 'heading', { name: 'Last result' } ), 'the test reached a result' ).toBeVisible();

		const after = WATCHED.map( ( name ) => JSON.stringify( readOption( name ) ) );
		expect( after ).toEqual( before );
	} );
} );
