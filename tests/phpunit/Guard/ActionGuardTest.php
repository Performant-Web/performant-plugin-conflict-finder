<?php
/**
 * Covers the refusals during a test and the automatic-update hold.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applies core's hooks to see what we added.

namespace Performant\ConflictFinder\Tests\Guard;

use Performant\ConflictFinder\Guard\ActionGuard;
use WP_UnitTestCase;

/**
 * Runs as an administrator, and as a super administrator on multisite.
 */
class ActionGuardTest extends WP_UnitTestCase {

	private const REFUSED = array(
		'install_plugins',
		'update_plugins',
		'delete_plugins',
		'install_themes',
		'update_themes',
		'delete_themes',
		'switch_themes',
		'update_core',
	);

	private const WITH_FILE = array( 'activate_plugin', 'deactivate_plugin', 'resume_plugin' );

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		delete_option( 'perfconflict_sessions' );
		unset( $GLOBALS['perfconflict_loader_session'] );
		$_REQUEST = array();
		remove_all_filters( 'map_meta_cap' );
		remove_all_filters( 'upgrader_pre_download' );
		remove_all_filters( 'automatic_updater_disabled' );
	}

	public function tear_down() {
		unset( $GLOBALS['perfconflict_loader_session'] );
		$_REQUEST = array();
		delete_option( 'perfconflict_sessions' );
		parent::tear_down();
	}

	private function start_test() {
		$GLOBALS['perfconflict_loader_session'] = array( 'token' => 'abc' );
		ActionGuard::register();
	}

	public function test_capabilities_are_refused_during_a_test() {
		$this->start_test();
		foreach ( self::REFUSED as $cap ) {
			$this->assertFalse( current_user_can( $cap ), $cap );
		}
		foreach ( self::WITH_FILE as $cap ) {
			$this->assertFalse( current_user_can( $cap, 'hello.php' ), $cap );
		}
		$this->assertTrue( current_user_can( 'activate_plugins' ) );
	}

	public function test_capabilities_are_allowed_without_a_test() {
		ActionGuard::register();
		foreach ( self::REFUSED as $cap ) {
			$this->assertTrue( current_user_can( $cap ), $cap );
		}
		foreach ( self::WITH_FILE as $cap ) {
			$this->assertTrue( current_user_can( $cap, 'hello.php' ), $cap );
		}
	}

	public function test_screen_guard_dies_on_a_changing_action() {
		$_REQUEST['action'] = 'activate-selected';
		try {
			ActionGuard::guard_screen();
			$this->fail( 'Expected wp_die.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( 'End the test first.', $e->getMessage() );
			$this->assertSame( 403, $e->getCode() );
		}
	}

	public function test_screen_guard_checks_the_bulk_action_field() {
		$_REQUEST['action']  = '-1';
		$_REQUEST['action2'] = 'delete-selected';
		$this->expectException( \WPDieException::class );
		ActionGuard::guard_screen();
	}

	public function test_screen_guard_ignores_other_actions() {
		// A wp_die() here would throw WPDieException and fail the test, so no exception is the assertion.
		$this->expectNotToPerformAssertions();
		$_REQUEST['action'] = '';
		ActionGuard::guard_screen();
		$_REQUEST['action'] = 'search';
		ActionGuard::guard_screen();
	}

	public function test_downloads_are_refused_during_a_test() {
		$this->start_test();
		$result = apply_filters( 'upgrader_pre_download', false, 'https://example.com/a.zip', null, array() );
		$this->assertWPError( $result );
		$this->assertSame( 'perfconflict_test_running', $result->get_error_code() );
	}

	public function test_automatic_updates_are_held_only_while_a_test_is_live() {
		ActionGuard::register();
		$this->assertFalse( apply_filters( 'automatic_updater_disabled', false ) );

		update_option( 'perfconflict_sessions', array( 'a' => array( 'expires' => time() - 5 ) ), false );
		$this->assertFalse( apply_filters( 'automatic_updater_disabled', false ) );

		update_option( 'perfconflict_sessions', array( 'a' => array( 'expires' => time() + 500 ) ), false );
		$this->assertTrue( apply_filters( 'automatic_updater_disabled', false ) );
	}
}
