import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { MARKER, SCREEN, activateFixtures, endTest, readOption, removeFixtures, seesMarker, startTest } from './utils/conflict-test';

// SPEC §6.4, §12 exit: every way out of a test works in a real browser. The banner is on every admin
// screen, "Testing: end" ends it from the front end, so do the end URL (with no screen) and logout, and an
// expired record loads the saved set again.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon' ];
const EDITOR = 'perfconflict_exit_editor';
// A test-only account on the throwaway tests site, made and deleted by this spec.
const EDITOR_PASSWORD = 'perfconflict-exit-editor-pass';
const ADMIN_PAGES = [
	'/wp-admin/index.php',
	'/wp-admin/edit.php',
	'/wp-admin/edit.php?post_type=page',
	'/wp-admin/plugins.php',
	'/wp-admin/users.php',
	'/wp-admin/options-general.php',
	SCREEN,
];

type Sessions = Record< string, { user_id: number; expires: number } >;

// The session records (PHP saves none as [], not {}); the option does not exist while no test has run.
function sessions(): Sessions[ string ][] {
	try {
		return Object.values( ( readOption( 'perfconflict_sessions' ) || {} ) as Sessions );
	} catch {
		return [];
	}
}

async function cookieNames( context: BrowserContext ): Promise< string[] > {
	return ( await context.cookies() ).map( ( c ) => c.name ).filter( ( n ) => n.startsWith( 'perfconflict_' ) );
}

async function editorContext( browser: Browser ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), EDITOR, EDITOR_PASSWORD );
	return context;
}

test.describe( 'Exits from a test', () => {
	test.describe.configure( { timeout: 300_000, mode: 'serial' } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		testsCli( `wp user delete ${ EDITOR } --yes || true; wp user create ${ EDITOR } ${ EDITOR }@example.test --role=editor --user_pass=${ EDITOR_PASSWORD }` );
	} );
	test.afterAll( () => {
		testsCli( `wp user delete ${ EDITOR } --yes || true` );
		removeFixtures( FIXTURES );
		testsCli( 'rm -f wp-content/mu-plugins/performant-plugin-conflict-finder-loader.php' );
	} );

	test( 'the banner is on every admin screen, and an editor sees none', async ( { browser, page } ) => {
		await startTest( page );
		for ( const path of ADMIN_PAGES ) {
			await page.goto( path );
			const banner = page.locator( '.perfconflict-banner' );
			await expect( banner, path ).toContainText( 'Testing:' );
			for ( const name of [ 'Still broken', 'Fixed', 'End test' ] ) {
				await expect( banner.getByRole( 'button', { name } ), `${ name } on ${ path }` ).toBeVisible();
			}
		}

		const editor = await editorContext( browser );
		const editorPage = await editor.newPage();
		await editorPage.goto( '/wp-admin/index.php' );
		await expect( editorPage.locator( '.perfconflict-banner' ) ).toHaveCount( 0 );
		await editorPage.goto( '/' );
		await expect( editorPage.locator( '#wp-admin-bar-perfconflict-end' ) ).toHaveCount( 0 );
		await editor.close();

		await endTest( page );
	} );

	test( 'Testing: end in the admin bar ends the test', async ( { page } ) => {
		await startTest( page );
		await page.goto( '/' );
		await page.locator( '#wp-admin-bar-perfconflict-end' ).getByRole( 'menuitem' ).click();
		await page.waitForURL( /page=performant-plugin-conflict-finder/ );
		expect( await seesMarker( page ) ).toBe( true );
		expect( sessions() ).toHaveLength( 0 );
	} );

	test( 'the end URL ends it with no screen, and does nothing without the cookie', async ( { browser, page } ) => {
		await startTest( page );
		expect( await cookieNames( page.context() ) ).toHaveLength( 1 );

		const stranger = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await ( await stranger.newPage() ).goto( '/?perfconflict_end=1' );
		await stranger.close();
		expect( sessions() ).toHaveLength( 1 );

		await page.goto( '/?perfconflict_end=1' );
		await expect( page ).toHaveURL( /page=performant-plugin-conflict-finder/ );
		expect( await cookieNames( page.context() ) ).toEqual( [] );
		expect( sessions() ).toHaveLength( 0 );
	} );

	test( 'logging out ends it', async ( { browser } ) => {
		// Its own login: logging out ends that login for good, and the other tests share the stored one.
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, 'admin', 'password' );
		await startTest( page );
		expect( sessions() ).toHaveLength( 1 );
		await page.goto( '/wp-login.php?action=logout' );
		await page.getByRole( 'link', { name: /log out/i } ).click();
		await page.waitForURL( /loggedout=true/ );
		expect( sessions() ).toHaveLength( 0 );
		await context.close();
	} );

	test( 'an expired record loads the saved set and is removed on the next visit to the screen', async ( { page } ) => {
		await startTest( page );
		expect( await seesMarker( page ) ).toBe( false );

		testsCli(
			'wp eval \'$s = get_option( "perfconflict_sessions" ); foreach ( $s as $k => $r ) { $s[ $k ]["expires"] = time() - 1; } update_option( "perfconflict_sessions", $s, false );\' --skip-plugins --skip-themes'
		);
		expect( await seesMarker( page ) ).toBe( true );

		await page.goto( SCREEN );
		expect( sessions() ).toHaveLength( 0 );
	} );
} );
