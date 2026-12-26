import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { MARKER, activateFixtures, answer, installLoader, onStep, removeFixtures, seesMarker, startTest } from './utils/conflict-test';

// SPEC §6.2, §12 no-data-change: a whole test, start to result, changes nothing in the database but
// our own options (tests/e2e/fixtures/db-checksum.php says what WordPress itself rewrites and is left out).
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon' ];

function checksum(): Record< string, string > {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-plugin-conflict-finder/tests/e2e/fixtures/db-checksum.php --skip-plugins --skip-themes' ) );
}

test.describe( 'No data change', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => activateFixtures( FIXTURES ) );
	test.afterAll( () => removeFixtures( FIXTURES ) );

	test( 'the database checksum before a whole test equals the one after it', async ( { page } ) => {
		await installLoader( page );
		const before = checksum();
		await startTest( page );
		for ( let guard = 0; guard < 20 && ( await onStep( page ) ); guard++ ) {
			await page.goto( '/' );
			await answer( page, ( await seesMarker( page ) ) ? 'Still broken' : 'Fixed' );
		}
		expect( await onStep( page ) ).toBe( false );

		expect( checksum() ).toEqual( before );
	} );
} );
