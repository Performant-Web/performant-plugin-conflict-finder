import { expect, type Page } from '@playwright/test';
import { testsCli } from './debug-log';

// Drives a test from Tools → Conflict Finder, as a tester would, for the specs of SPEC §12.
export const SCREEN = '/wp-admin/tools.php?page=performant-plugin-conflict-finder';
export const MARKER = 'perfconflict-fixture-marker';
const PLUGINS = 'wp-content/plugins';
const SOURCE = `${ PLUGINS }/performant-plugin-conflict-finder/tests/fixtures/plugins`;
const LOADER = 'wp-content/mu-plugins/performant-plugin-conflict-finder-loader.php';

/** Copy the fixture plugins (tests/fixtures/plugins) into the site and activate them with ours. */
export function activateFixtures( slugs: string[] ): void {
	for ( const slug of slugs ) {
		testsCli( `cp -r ${ SOURCE }/${ slug } ${ PLUGINS }/${ slug }` );
	}
	testsCli( `wp plugin activate ${ slugs.join( ' ' ) } performant-plugin-conflict-finder` );
}

/**
 * Remove the fixture plugins, our loader and what a test left in our options.
 * The last command fails the calling spec if the loader is still there: a wrong path in `rm -f` would
 * otherwise pass silently, which is how the #53 cleanup bug survived.
 */
export function removeFixtures( slugs: string[] ): void {
	testsCli(
		`wp plugin deactivate ${ slugs.join( ' ' ) } || true; wp plugin delete ${ slugs.join( ' ' ) } || true; ` +
			`rm -f ${ LOADER }; wp option delete perfconflict_last_result perfconflict_sessions || true; test ! -e ${ LOADER }`
	);
}

/** Open the screen and install (or update) the loader when it offers to. */
export async function installLoader( page: Page ): Promise< void > {
	await page.goto( SCREEN );
	const install = page.getByRole( 'button', { name: /^(Install|Update) the loader$/ } );
	if ( await install.count() ) {
		await Promise.all( [ page.waitForNavigation(), install.click() ] );
	}
}

/** Start a test, ticking "keep on" for each plugin named (its label starts with the name). */
export async function startTest( page: Page, keepOn: string[] = [] ): Promise< void > {
	await installLoader( page );
	for ( const name of keepOn ) {
		await page.getByRole( 'checkbox', { name: new RegExp( `^${ name }\\b` ) } ).check();
	}
	await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Start the test' } ).click() ] );
}

/** Whether the screen shows a step (a test is running). */
export async function onStep( page: Page ): Promise< boolean > {
	return ( await page.getByRole( 'heading', { name: /^Step \d+:/ } ).count() ) > 0;
}

/** Answer the current step from the screen. */
export async function answer( page: Page, label: 'Still broken' | 'Fixed' ): Promise< void > {
	await page.goto( SCREEN );
	const button = page.locator( '#wpbody-content' ).getByRole( 'button', { name: label } );
	await Promise.all( [ page.waitForNavigation(), button.click() ] );
}

/** End the running test from the screen. */
export async function endTest( page: Page ): Promise< void > {
	await page.goto( SCREEN );
	const button = page.locator( '#wpbody-content' ).getByRole( 'button', { name: 'End test' } );
	await Promise.all( [ page.waitForNavigation(), button.click() ] );
	expect( await onStep( page ) ).toBe( false );
}

/** Whether the front end, loaded in this page's browser context, shows the marker fixture's comment. */
export async function seesMarker( page: Page ): Promise< boolean > {
	const front = await page.request.get( '/' );
	return ( await front.text() ).includes( `<!-- ${ MARKER } -->` );
}

/** An option's value, read with WP-CLI `wp option get --format=json`, skipping plugins so none can write. */
export function readOption( name: string ): unknown {
	return JSON.parse( testsCli( `wp option get ${ name } --format=json --skip-plugins --skip-themes` ) );
}
