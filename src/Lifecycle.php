<?php
/**
 * Activation, deactivation and uninstall: what the plugin leaves behind, and what it removes (SPEC §14).
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder;

use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * Deactivation ends every test and removes the loader. Uninstall removes everything we stored, unless
 * "keep data" is ticked, which keeps only the last result. Neither touches the saved list of active plugins.
 */
final class Lifecycle {

	private const KEEP_DATA_OPTION = 'perfconflict_keep_data';
	private const LAST_RESULT      = 'perfconflict_last_result';

	/**
	 * Activation writes no file and no option, so it can never be the cause of a problem on a page load (SPEC §14).
	 */
	public static function activate(): void {
		// Deliberately empty.
	}

	/**
	 * End every running test, then remove the loader. On a network deactivation, every site's tests end.
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated across the whole network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		self::each_site(
			$network_wide,
			static function (): void {
				SessionStore::delete_all();
			}
		);
		LoaderInstaller::remove();
		self::clear_cookie();
	}

	/**
	 * Remove everything the plugin stored. The loader file is network-wide, so it is removed once, after the sites.
	 */
	public static function uninstall(): void {
		self::each_site( true, array( self::class, 'erase_site_data' ) );
		LoaderInstaller::remove();
		self::clear_cookie();
	}

	/**
	 * Delete this site's options. The last result is kept only when "keep data" is on; the keep flag itself always goes.
	 */
	private static function erase_site_data(): void {
		$keep = (bool) get_option( self::KEEP_DATA_OPTION );

		delete_option( 'perfconflict_secret' );
		delete_option( 'perfconflict_sessions' );
		delete_option( 'perfconflict_loader_version' );
		if ( ! $keep ) {
			delete_option( self::LAST_RESULT );
		}
		delete_option( self::KEEP_DATA_OPTION );
	}

	/**
	 * Run a task on the current site, or on every site of the network when asked (in id order).
	 *
	 * @param bool     $all  Whether to visit every site.
	 * @param callable $task The work for one site.
	 */
	private static function each_site( bool $all, callable $task ): void {
		if ( ! $all || ! is_multisite() ) {
			$task();
			return;
		}
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			$task();
			restore_current_blog();
		}
	}

	/**
	 * Expire the test cookie. After output has started no header can be sent; the loader is gone by then, so nothing reads it.
	 */
	private static function clear_cookie(): void {
		if ( ! headers_sent() ) {
			Cookie::clear();
		}
	}
}
