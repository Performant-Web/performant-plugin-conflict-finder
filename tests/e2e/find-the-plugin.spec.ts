import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { MARKER, activateFixtures, answer, onStep, removeFixtures, seesMarker, startTest } from './utils/conflict-test';

// SPEC §12 F2: with a fixture that echoes a marker, the test names it using only the answer buttons.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon', 'perfconflict-fixture-writer' ];

test.describe( 'Find the plugin', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => activateFixtures( FIXTURES ) );
	test.afterAll( () => removeFixtures( FIXTURES ) );

	test( 'names the marker plugin using only the answer buttons', async ( { page } ) => {
		await startTest( page );
		for ( let guard = 0; guard < 20 && ( await onStep( page ) ); guard++ ) {
			await answer( page, ( await seesMarker( page ) ) ? 'Still broken' : 'Fixed' );
		}

		await expect( page.getByText( /Found it: Fixture: marker/ ).first() ).toBeVisible();
		await expect( page.getByLabel( 'Plain-text note for a support request' ) ).toHaveValue( /Fixture: marker/ );
	} );
} );
