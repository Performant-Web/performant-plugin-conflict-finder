<?php
/**
 * Says whether a test may start, why not, what the status header reads, and ends tests the loader no longer matches.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Checks;

use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * Reads only, except end_tests_if_stale(), which ends tests when the loader is no longer current (SPEC §14).
 * A pending update or database upgrade is checked before a test starts, so the tester is not testing a set of
 * plugins that is about to change (SPEC §6.6).
 */
final class Preflight {

	/**
	 * Why a test may not start. An empty list means it may.
	 *
	 * @return list<array{code: string, message: string, link: ?string}>
	 */
	public static function reasons(): array {
		$status  = LoaderInstaller::status();
		$reasons = array();

		if ( LoaderInstaller::MISSING === $status ) {
			$reasons[] = self::reason( 'loader_missing', __( 'The loader is not installed.', 'performant-plugin-conflict-finder' ) );
		}
		if ( LoaderInstaller::FOREIGN === $status ) {
			$reasons[] = self::reason( 'loader_foreign', __( 'A file with the loader\'s name is in the must-use folder, and it is not ours.', 'performant-plugin-conflict-finder' ) );
		}
		if ( LoaderInstaller::STALE === $status ) {
			$reasons[] = self::reason( 'loader_stale', __( 'The loader is out of date.', 'performant-plugin-conflict-finder' ) );
		}
		if ( self::updates_pending() ) {
			$reasons[] = self::reason(
				'updates_pending',
				__( 'A plugin update is waiting. Update first, so the test runs on the plugins you will keep.', 'performant-plugin-conflict-finder' ),
				self_admin_url( 'update-core.php' )
			);
		}
		if ( self::db_upgrade_pending() ) {
			$reasons[] = self::reason(
				'db_upgrade_pending',
				__( 'A WordPress database upgrade is waiting.', 'performant-plugin-conflict-finder' ),
				self_admin_url( 'update-core.php' )
			);
		}

		return $reasons;
	}

	/**
	 * The one-line status shown at the top of the screen.
	 *
	 * @param int $user_id The tester's user id.
	 * @return string
	 */
	public static function header( int $user_id ): string {
		if ( null !== SessionStore::for_user( $user_id ) ) {
			return __( 'Testing', 'performant-plugin-conflict-finder' );
		}

		$codes = array_column( self::reasons(), 'code' );
		if ( array_intersect( $codes, array( 'loader_missing', 'loader_foreign' ) ) ) {
			return __( 'Loader not installed', 'performant-plugin-conflict-finder' );
		}
		if ( in_array( 'loader_stale', $codes, true ) ) {
			return __( 'Loader out of date', 'performant-plugin-conflict-finder' );
		}
		if ( array_intersect( $codes, array( 'updates_pending', 'db_upgrade_pending' ) ) ) {
			return __( 'Not safe to test: updates pending', 'performant-plugin-conflict-finder' );
		}
		return __( 'Ready', 'performant-plugin-conflict-finder' );
	}

	/**
	 * End every test when the loader is not the current one. Returns how many records there were.
	 *
	 * @return int
	 */
	public static function end_tests_if_stale(): int {
		if ( LoaderInstaller::CURRENT === LoaderInstaller::status() ) {
			return 0;
		}
		$sessions = get_option( 'perfconflict_sessions', array() );
		if ( ! is_array( $sessions ) || array() === $sessions ) {
			return 0;
		}
		SessionStore::delete_all();
		return count( $sessions );
	}

	/**
	 * Build one reason in the shape reasons() returns.
	 *
	 * @param string  $code    A stable code for the reason.
	 * @param string  $message The translated text.
	 * @param ?string $link    Where to fix it, or null.
	 * @return array{code: string, message: string, link: ?string}
	 */
	private static function reason( string $code, string $message, ?string $link = null ): array {
		return array(
			'code'    => $code,
			'message' => $message,
			'link'    => $link,
		);
	}

	/**
	 * Whether WordPress has a plugin update waiting. Core's own transient only; other plugins' upgrade notices are
	 * not detected in v0.1 (SPEC §15.5).
	 *
	 * @return bool
	 */
	private static function updates_pending(): bool {
		$updates = get_site_transient( 'update_plugins' );
		return is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) && array() !== $updates->response;
	}

	/**
	 * Whether the database version in use differs from the one this WordPress expects.
	 *
	 * @return bool
	 */
	private static function db_upgrade_pending(): bool {
		return (int) get_option( 'db_version' ) !== (int) $GLOBALS['wp_db_version'];
	}
}
