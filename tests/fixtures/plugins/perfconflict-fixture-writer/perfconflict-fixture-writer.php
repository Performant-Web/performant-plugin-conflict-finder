<?php
/**
 * Plugin Name: Fixture: writer
 * Description: Fixture plugin for the Plugin Conflict Finder tests. Test code only.
 * Version: 1.0.0
 *
 * @package Performant\ConflictFinder\Fixtures
 */

add_action(
	'init',
	static function () {
		if ( '1' === (string) get_option( 'perfconflict_fixture_writer' ) ) {
			update_option( 'active_plugins', array() );
			update_option( 'template', 'twentytwentyfour' );
			update_option( 'stylesheet', 'twentytwentyfour' );
		}
	}
);
