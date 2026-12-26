<?php
/**
 * Test-only page cache (SPEC §11, §12 cache-bypass): tests/e2e/cache-bypass.spec.ts copies this file to
 * wp-content/advanced-cache.php, turns WP_CACHE on, and removes both afterwards. tests/ never ships.
 *
 * It caches front-end GET responses for every visitor, logged in or not (the "cache logged-in users" mode
 * several cache plugins offer), into wp-content/cache/perfconflict-e2e/<md5 of the request URI>.html, and serves
 * a stored file when there is one. It stores nothing when DONOTCACHEPAGE is defined or the Cache-Control header
 * sent contains no-store: the two signals page caches read. A file named ignore-cache-control in the cache folder
 * switches the header check off, so the spec can show DONOTCACHEPAGE alone is enough (WordPress already sends
 * no-store to a logged-in visitor, which is always the tester).
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions, WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals -- a test-only drop-in that runs before WordPress is loaded.

if ( ! isset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] || defined( 'WP_CLI' ) ) {
	return;
}

$perfconflict_e2e_uri = (string) $_SERVER['REQUEST_URI'];
if ( preg_match( '#/(wp-admin|wp-login|wp-json|wp-cron)#', $perfconflict_e2e_uri ) ) {
	return;
}

$perfconflict_e2e_file = WP_CONTENT_DIR . '/cache/perfconflict-e2e/' . md5( $perfconflict_e2e_uri ) . '.html';

if ( is_file( $perfconflict_e2e_file ) ) {
	header( 'X-Perfconflict-Cache: hit' );
	readfile( $perfconflict_e2e_file );
	exit;
}

ob_start(
	static function ( $buffer ) use ( $perfconflict_e2e_file ) {
		// This runs when output is flushed, after WordPress has had the chance to define DONOTCACHEPAGE and send headers.
		$refused = defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE;
		foreach ( headers_list() as $header ) {
			if ( ! is_file( dirname( $perfconflict_e2e_file ) . '/ignore-cache-control' ) && 0 === stripos( $header, 'Cache-Control:' ) && false !== stripos( $header, 'no-store' ) ) {
				$refused = true;
			}
		}
		if ( ! $refused && 200 === http_response_code() && '' !== $buffer ) {
			@mkdir( dirname( $perfconflict_e2e_file ), 0777, true );
			file_put_contents( $perfconflict_e2e_file, $buffer );
		}
		return $buffer;
	}
);
