<?php
/**
 * Plugin Name:       Performant Plugin Conflict Finder
 * Description:       Find which plugin causes a problem by switching plugins off in halves, for your own session only. Nothing is saved, so visitors never see it.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-plugin-conflict-finder
 *
 * @package Performant\ConflictFinder
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFCONFLICT_VERSION', '0.1.0' );
define( 'PERFCONFLICT_FILE', __FILE__ );
define( 'PERFCONFLICT_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ConflictFinder\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ConflictFinder\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ConflictFinder\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\ConflictFinder\Lifecycle::class, 'activate' ) );
// WordPress passes whether this is a network deactivation.
register_deactivation_hook( __FILE__, array( Performant\ConflictFinder\Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Performant\ConflictFinder\Plugin::class, 'boot' ) );
