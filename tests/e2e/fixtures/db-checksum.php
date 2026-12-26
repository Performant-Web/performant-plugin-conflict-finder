<?php
/**
 * Test-only: a checksum of the site's database for tests/e2e/no-data-change.spec.ts (SPEC §6.2, §12).
 * Run with `wp eval-file <this file>`: it uses no plugin code.
 *
 * Prints JSON `{table: CHECKSUM TABLE value}` for every table with the site's prefix. The options table
 * is listed by row instead, `md5` of each option_value keyed `options:<name>`, leaving out our own
 * options (perfconflict_*, which §6.2 allows to change), and transients and cron, which WordPress itself
 * rewrites on any page load.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfconflict_sums   = array();
$perfconflict_tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
foreach ( $perfconflict_tables as $perfconflict_table ) {
	if ( $perfconflict_table === $wpdb->options ) {
		continue;
	}
	$perfconflict_row                          = $wpdb->get_row( "CHECKSUM TABLE `{$perfconflict_table}`", ARRAY_A );
	$perfconflict_sums[ $perfconflict_table ] = is_array( $perfconflict_row ) ? (string) $perfconflict_row['Checksum'] : '';
}

$perfconflict_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT option_name, MD5(option_value) AS sum FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name <> 'cron' ORDER BY option_name",
		$wpdb->esc_like( 'perfconflict_' ) . '%',
		$wpdb->esc_like( '_transient_' ) . '%',
		$wpdb->esc_like( '_site_transient_' ) . '%'
	),
	ARRAY_A
);
foreach ( (array) $perfconflict_rows as $perfconflict_option ) {
	$perfconflict_sums[ 'options:' . $perfconflict_option['option_name'] ] = (string) $perfconflict_option['sum'];
}

ksort( $perfconflict_sums );
echo wp_json_encode( $perfconflict_sums );
