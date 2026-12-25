<?php
/**
 * The lab: stores a test session and runs the must-use loader against it.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Lab;

use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * Tests that run the loader do it in a separate process: the loader defines functions and a constant.
 */
class TestSession {

	/**
	 * Store a session and set the cookies of its request.
	 *
	 * @param int      $user_id     The tester.
	 * @param string[] $off         Plugin files switched off.
	 * @param string[] $off_network Network-active plugin files switched off.
	 * @return string The session token.
	 */
	public static function start( int $user_id, array $off, array $off_network = array() ): string {
		if ( ! get_option( 'perfconflict_secret' ) ) {
			update_option( 'perfconflict_secret', str_repeat( 'k', 64 ), false );
		}
		$token   = SessionStore::create(
			array(
				'user_id'     => $user_id,
				'blog_id'     => get_current_blog_id(),
				'off'         => $off,
				'off_network' => $off_network,
			)
		);
		$session = SessionStore::get( $token );

		$_COOKIE[ Cookie::name() ]   = Cookie::issue( $token, $user_id, get_current_blog_id(), (int) $session['expires'] );
		$_COOKIE[ LOGGED_IN_COOKIE ] = 'lab';
		return $token;
	}

	/**
	 * Include the loader as WordPress would at mu-plugins time.
	 */
	public static function run_loader(): void {
		$path = tempnam( sys_get_temp_dir(), 'perfconflict-loader' );
		file_put_contents( $path, LoaderFile::contents() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file in the test.
		include $path;
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test code.
	}
}
