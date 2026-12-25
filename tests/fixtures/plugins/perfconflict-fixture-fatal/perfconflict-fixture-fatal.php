<?php
/**
 * Plugin Name: Fixture: fatal
 * Description: Fixture plugin for the Plugin Conflict Finder tests. Test code only.
 * Version: 1.0.0
 *
 * @package Performant\ConflictFinder\Fixtures
 */

add_action(
	'plugins_loaded',
	static function () {
		if ( '1' === (string) get_option( 'perfconflict_fixture_fatal' ) ) {
			perfconflict_fixture_undefined_function();
		}
	}
);
