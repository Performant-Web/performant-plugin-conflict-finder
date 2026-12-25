import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// SPEC §12 F2: with a fixture that echoes a marker, the test names it using only the answer buttons.
const MARKER = 'perfconflict-fixture-marker';
const OTHERS = [ 'perfconflict-fixture-base', 'perfconflict-fixture-addon', 'perfconflict-fixture-writer' ];
const PLUGINS = `wp-content/plugins`;
const SOURCE = `${ PLUGINS }/performant-plugin-conflict-finder/tests/fixtures/plugins`;

test.describe( 'Find the plugin', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		for ( const slug of [ MARKER, ...OTHERS ] ) {
			testsCli( `cp -r ${ SOURCE }/${ slug } ${ PLUGINS }/${ slug }` );
		}
		testsCli( `wp plugin activate ${ [ MARKER, ...OTHERS ].join( ' ' ) } performant-plugin-conflict-finder` );
	} );

	test.afterAll( () => {
		const slugs = [ MARKER, ...OTHERS ];
		testsCli( `wp plugin deactivate ${ slugs.join( ' ' ) } || true; wp plugin delete ${ slugs.join( ' ' ) } || true; rm -f wp-content/mu-plugins/perfconflict-loader.php; wp option delete perfconflict_last_result perfconflict_sessions || true` );
	} );

	test( 'names the marker plugin using only the answer buttons', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-plugin-conflict-finder' );
		const install = page.getByRole( 'button', { name: /^(Install|Update) the loader$/ } );
		if ( await install.count() ) {
			await install.click();
		}
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Start the test' } ).click() ] );

		for ( let guard = 0; guard < 20; guard++ ) {
			if ( ! ( await page.getByRole( 'heading', { name: /^Step \d+:/ } ).count() ) ) {
				break;
			}
			const front = await page.request.get( '/' );
			const present = ( await front.text() ).includes( `<!-- ${ MARKER } -->` );
			const answer = page.locator( '#wpbody-content' ).getByRole( 'button', { name: present ? 'Still broken' : 'Fixed' } );
			await Promise.all( [ page.waitForNavigation(), answer.click() ] );
		}

		await expect( page.getByText( /Found it: Fixture: marker/ ).first() ).toBeVisible();
		await expect( page.getByLabel( 'Plain-text note for a support request' ) ).toHaveValue( /Fixture: marker/ );
	} );
} );
