<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder;

use Performant\ConflictFinder\Admin\Actions;
use Performant\ConflictFinder\Admin\Banner;
use Performant\ConflictFinder\Admin\Screen;
use Performant\ConflictFinder\Guard\ActionGuard;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		ActionGuard::register();
		Actions::register();
		Banner::register();
		Screen::register();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfconflict_loaded' );
	}
}
