<?php
/**
 * Plugin Name: Fixture: marker
 * Description: Fixture plugin for the Plugin Conflict Finder tests. Test code only.
 * Version: 1.0.0
 *
 * @package Performant\ConflictFinder\Fixtures
 */

add_action(
	'wp_footer',
	static function () {
		echo '<!-- perfconflict-fixture-marker -->';
	}
);
add_action(
	'admin_footer',
	static function () {
		echo '<!-- perfconflict-fixture-marker -->';
	}
);
