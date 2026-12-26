import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { MARKER, activateFixtures, answer, onStep, removeFixtures, seesMarker, startTest } from './utils/conflict-test';

// SPEC §6.3, §12 other-users-unaffected: while one administrator tests, another administrator and a
// visitor keep every plugin, so they see the marker at every step; the tester does not where it is off.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon' ];
const OTHER = 'perfconflict_other_admin';
// A test-only account on the throwaway tests site, made and deleted by this spec.
const OTHER_PASSWORD = 'perfconflict-other-admin-pass';

async function otherAdmin( browser: Browser ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await submitLoginForm( page, OTHER, OTHER_PASSWORD );
	await expect( page.locator( '#wpadminbar' ) ).toBeAttached();
	return context;
}

test.describe( 'Other users unaffected', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		testsCli( `wp user delete ${ OTHER } --yes || true; wp user create ${ OTHER } ${ OTHER }@example.test --role=administrator --user_pass=${ OTHER_PASSWORD }` );
	} );
	test.afterAll( () => {
		testsCli( `wp user delete ${ OTHER } --yes || true` );
		removeFixtures( FIXTURES );
	} );

	test( 'another administrator and a visitor see the marker at every step', async ( { browser, page } ) => {
		const admin = await otherAdmin( browser );
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const adminPage = await admin.newPage();
		const visitorPage = await visitor.newPage();

		await startTest( page );
		let steps = 0;
		let testerMissed = 0;
		for ( ; steps < 20 && ( await onStep( page ) ); steps++ ) {
			expect( await seesMarker( adminPage ), `the other administrator at step ${ steps + 1 }` ).toBe( true );
			expect( await seesMarker( visitorPage ), `the visitor at step ${ steps + 1 }` ).toBe( true );
			const present = await seesMarker( page );
			testerMissed += present ? 0 : 1;
			await answer( page, present ? 'Still broken' : 'Fixed' );
		}

		expect( steps, 'the test had steps' ).toBeGreaterThan( 0 );
		expect( testerMissed, 'the tester did not see the marker at a step where it was off' ).toBeGreaterThan( 0 );
		await admin.close();
		await visitor.close();
	} );
} );
