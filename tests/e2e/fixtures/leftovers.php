<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfconflict_like  = '%' . $wpdb->esc_like( 'perfconflict' ) . '%';
$perfconflict_found = array();
$perfconflict_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfconflict_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		// Core's own cache of a plugin's dependency lookups is keyed by the dependency's slug, and the fixture
		// plugins' slugs carry our prefix. Core writes it, not us; our code never touches it.
		if ( 0 === strpos( (string) $name, '_site_transient_wp_plugin_dependencies_' ) || 0 === strpos( (string) $name, '_site_transient_timeout_wp_plugin_dependencies_' ) ) {
			continue;
		}
		$perfconflict_found[] = $where . ':' . $name;
	}
};

$perfconflict_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfconflict_sites as $perfconflict_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfconflict_site );
	}
	$perfconflict_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfconflict_like ) );
	$perfconflict_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfconflict_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfconflict_hooks ) {
		foreach ( array_keys( (array) $perfconflict_hooks ) as $perfconflict_hook ) {
			if ( false !== strpos( (string) $perfconflict_hook, 'perfconflict' ) ) {
				$perfconflict_found[] = 'cron:' . $perfconflict_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfconflict_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfconflict' ) . '%' ) );
	$perfconflict_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfconflict_groups ) ) ) ) {
		$perfconflict_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfconflict_groups} WHERE slug LIKE %s", $perfconflict_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfconflict_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfconflict_like ) );
}
$perfconflict_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfconflict_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfconflict*' ) as $perfconflict_path ) {
	$perfconflict_found[] = 'uploads:' . basename( (string) $perfconflict_path );
}

$perfconflict_found = array_values( array_unique( $perfconflict_found ) );
sort( $perfconflict_found );
echo wp_json_encode( $perfconflict_found );
