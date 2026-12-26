import { createHash } from 'node:crypto';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { MARKER, activateFixtures, endTest, removeFixtures, startTest } from './utils/conflict-test';

// SPEC F2, §11, §12 cache-bypass: with a page cache in front of WordPress, a test request is stored by
// nothing, so no visitor is served the tester's page (§6.3). The cache is a test-only drop-in.
const FIXTURES = [ MARKER ];
const DROPIN = 'wp-content/plugins/performant-plugin-conflict-finder/tests/e2e/fixtures/page-cache-dropin.php';
const CACHE_DIR = 'wp-content/cache/perfconflict-e2e';
const BEFORE = '/?perfconflict_e2e=before';
const DURING = '/?perfconflict_e2e=during';
const CONSTANT_ONLY = '/?perfconflict_e2e=constant-only';

const cacheFile = ( uri: string ) => `${ CACHE_DIR }/${ createHash( 'md5' ).update( uri ).digest( 'hex' ) }.html`;
const isCached = ( uri: string ) => testsCli( `test -f ${ cacheFile( uri ) } && echo yes || echo no` ).trim() === 'yes';

let oldWpCache = '';

test.describe( 'Cache bypass', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		oldWpCache = wpCli( 'config get WP_CACHE --type=constant' ).trim();
		testsCli( `rm -rf ${ CACHE_DIR }; cp ${ DROPIN } wp-content/advanced-cache.php; wp config set WP_CACHE true --raw` );
	} );

	test.afterAll( () => {
		testsCli( `rm -f wp-content/advanced-cache.php; rm -rf ${ CACHE_DIR }` );
		testsCli( oldWpCache ? `wp config set WP_CACHE ${ oldWpCache } --raw` : 'wp config delete WP_CACHE || true' );
		removeFixtures( FIXTURES );
		expect( testsCli( 'test -e wp-content/advanced-cache.php && echo left || echo gone' ).trim() ).toBe( 'gone' );
	} );

	test( 'a test request is stored by no page cache and no visitor sees it', async ( { page, browser } ) => {
		// Control: the fixture caches an ordinary request. A logged-in page already says no-store, so a visitor loads it.
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		// PHP's opcache may serve the old wp-config.php for a moment after WP_CACHE is set, so ask until it is cached.
		await expect
			.poll( async () => {
				await visitor.request.get( BEFORE );
				return isCached( BEFORE );
			}, { message: 'the control page was cached', timeout: 15_000 } )
			.toBe( true );

		await startTest( page );
		const during = await page.request.get( DURING );
		expect( during.headers()[ 'cache-control' ] ).toContain( 'no-store' );
		expect( isCached( DURING ), 'the test page was cached' ).toBe( false );

		// WordPress sends no-store to a logged-in tester anyway, so with the header check off the constant must be enough.
		testsCli( `touch ${ CACHE_DIR }/ignore-cache-control` );
		await page.request.get( CONSTANT_ONLY );
		expect( isCached( CONSTANT_ONLY ), 'the page was cached though DONOTCACHEPAGE was defined' ).toBe( false );

		// A visitor gets the saved set (the marker plugin is on), not the tester's page.
		const body = await ( await visitor.request.get( DURING ) ).text();
		expect( body ).toContain( `<!-- ${ MARKER } -->` );
		await visitor.close();

		await endTest( page );
	} );
} );
