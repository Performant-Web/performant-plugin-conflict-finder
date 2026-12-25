<?php
/**
 * Performant Plugin Conflict Finder: loader (a must-use file).
 *
 * This file was written by the Performant Plugin Conflict Finder plugin so that it can switch plugins off for one
 * person's test, before any other plugin loads. Visitors never see the change. It is removed when the plugin is
 * deactivated, when the test is run from the plugin's own screen, or when the plugin's folder is gone (below).
 * Nothing in this file is used by the plugin's other code, and the plugin does not need this file to run.
 *
 * @package Performant\ConflictFinder
 */

// Performant Plugin Conflict Finder loader. Remove it only with the plugin's own button or by deactivating the plugin.

defined( 'ABSPATH' ) || exit;

// The plugin was deleted but this file stayed behind. Remove the file and do nothing else.
if ( ! file_exists( WP_PLUGIN_DIR . '/' . '__PERFCONFLICT_PLUGIN_FILE__' ) ) {
	// Silenced: a failed delete must not add a notice to every page. The file is left for the next request to try again.
	@unlink( __FILE__ ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
	return;
}

define( 'PERFCONFLICT_LOADER_VERSION', '__PERFCONFLICT_LOADER_VERSION__' );
