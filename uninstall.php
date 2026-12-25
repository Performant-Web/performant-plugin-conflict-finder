<?php
/**
 * Uninstall: removes the loader and our stored data, unless "keep data" is ticked (SPEC §14).
 *
 * @package Performant\ConflictFinder
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The main file isn't loaded during uninstall, but the loader's template path comes from these constants.
if ( ! defined( 'PERFCONFLICT_DIR' ) ) {
	define( 'PERFCONFLICT_DIR', __DIR__ );
}
if ( ! defined( 'PERFCONFLICT_FILE' ) ) {
	define( 'PERFCONFLICT_FILE', __DIR__ . '/performant-plugin-conflict-finder.php' );
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ConflictFinder\Autoloader::register( __DIR__ . '/src' );

Performant\ConflictFinder\Lifecycle::uninstall();
