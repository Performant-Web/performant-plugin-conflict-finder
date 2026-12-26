<?php
/**
 * Covers the must-use loader: the filter for the tester only, discarded writes, cache bypass and every exit.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests read the stored rows directly.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Tests fire WordPress's own hooks.
// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Tests edit the cookie they just made.

namespace Performant\ConflictFinder\Tests\Loader;

use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;
use Performant\ConflictFinder\Tests\Lab\PluginFixtures;
use Performant\ConflictFinder\Tests\Lab\TestSession;
use WP_UnitTestCase;

/**
 * Each test runs in its own process: the loader defines functions, a constant and a shutdown function.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class LoaderTest extends WP_UnitTestCase {

	private const MARKER = 'perfconflict-fixture-marker/perfconflict-fixture-marker.php';
	private const OTHER  = 'perfconflict-fixture-base/perfconflict-fixture-base.php';

	/**
	 * The tester.
	 *
	 * @var int
	 */
	private int $user_id;

	public function set_up() {
		parent::set_up();
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base', 'perfconflict-fixture-writer', 'perfconflict-fixture-fatal' );
		PluginFixtures::activate( self::MARKER, self::OTHER );
		$this->user_id = self::factory()->user->create();
		wp_set_current_user( $this->user_id );
		$_GET = array();
		add_filter( 'wp_redirect', '__return_false' );
	}

	public function tear_down() {
		PluginFixtures::remove_all();
		unset( $_COOKIE[ Cookie::name() ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		parent::tear_down();
		$this->forget_meta_snapshot();
	}

	/**
	 * WordPress's test base keeps a snapshot of the meta registry on the test object, closures included. A failing
	 * assertion puts this object in its exception trace, and the isolated child process cannot serialize a closure.
	 */
	private function forget_meta_snapshot(): void {
		$property = new \ReflectionProperty( \WP_UnitTestCase_Base::class, 'original_meta_state' );
		$property->setValue( $this, array() );
	}

	private function stored( string $option ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
	}

	public function test_no_cookie_adds_no_filter_and_no_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		TestSession::run_loader();
		$this->assertFalse( has_filter( 'option_active_plugins', 'perfconflict_loader_filter_plugins' ) );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_valid_session_hides_the_plugin_keeps_the_saved_list_and_adds_one_query() {
		global $wpdb;
		TestSession::start( $this->user_id, array( self::MARKER ) );
		$before = $wpdb->num_queries;
		TestSession::run_loader();
		$this->assertSame( $before + 1, $wpdb->num_queries );

		$this->assertNotContains( self::MARKER, get_option( 'active_plugins' ) );
		$this->assertContains( self::OTHER, get_option( 'active_plugins' ) );
		$this->assertContains( self::MARKER, $GLOBALS['perfconflict_saved']['active_plugins'] );
	}

	/**
	 * The same three writes the writer fixture makes on init, made here directly: the writer is not loaded in this process.
	 */
	public function test_writes_during_a_test_are_discarded() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		$names  = array( 'active_plugins', 'template', 'stylesheet' );
		$before = array_map( array( $this, 'stored' ), $names );
		TestSession::run_loader();

		update_option( 'active_plugins', array() );
		update_option( 'template', 'twentytwentyfour' );
		update_option( 'stylesheet', 'twentytwentyfour' );

		$this->assertSame( $before, array_map( array( $this, 'stored' ), $names ) );
	}

	public function test_a_user_mismatch_redirects_to_the_request_path_on_the_home_origin() {
		$captured = null;
		remove_filter( 'wp_redirect', '__return_false' );
		add_filter(
			'wp_redirect',
			static function ( $location ) use ( &$captured ) {
				$captured = $location;
				return false;
			}
		);
		add_filter( 'option_home', static fn() => 'http://example.org/blog' );
		$_SERVER['REQUEST_URI']    = '/blog/page/';
		$_SERVER['REQUEST_METHOD'] = 'GET';

		TestSession::start( $this->user_id, array( self::MARKER ) );
		TestSession::run_loader();
		wp_set_current_user( self::factory()->user->create() );
		perfconflict_loader_check_user(); // The init callback, called directly so the rest of init does not run.

		// Not unset: WordPress's shutdown cron reads REQUEST_URI, and this process ends right after the test.
		$this->assertSame( 'http://example.org/blog/page/', $captured );
	}

	public function test_another_user_without_the_cookie_sees_the_saved_set() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		unset( $_COOKIE[ Cookie::name() ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		TestSession::run_loader();
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_a_wrong_mac_clears_the_cookie_and_filters_nothing() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		$_COOKIE[ Cookie::name() ] = substr( $_COOKIE[ Cookie::name() ], 0, -1 ) . ( 'a' === substr( $_COOKIE[ Cookie::name() ], -1 ) ? 'b' : 'a' );
		TestSession::run_loader();
		$this->assertArrayNotHasKey( Cookie::name(), $_COOKIE );
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	/**
	 * The mac is over the canonical user id. Written as '07' it must be refused, as Cookie::verify() refuses it.
	 */
	public function test_a_non_canonical_integer_with_a_valid_mac_clears_the_cookie_and_filters_nothing() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		$parts    = explode( '.', $_COOKIE[ Cookie::name() ] );
		$parts[1] = '0' . $this->user_id;

		$_COOKIE[ Cookie::name() ] = implode( '.', $parts );
		TestSession::run_loader();
		$this->assertArrayNotHasKey( Cookie::name(), $_COOKIE );
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_an_expired_cookie_clears_the_cookie_and_filters_nothing() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		$token                     = SessionStore::for_user( $this->user_id )['token'];
		$_COOKIE[ Cookie::name() ] = Cookie::issue( $token, $this->user_id, get_current_blog_id(), time() - 10 );
		TestSession::run_loader();
		$this->assertArrayNotHasKey( Cookie::name(), $_COOKIE );
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_a_deleted_session_clears_the_cookie_and_filters_nothing() {
		$token = TestSession::start( $this->user_id, array( self::MARKER ) );
		SessionStore::delete( $token );
		TestSession::run_loader();
		$this->assertArrayNotHasKey( Cookie::name(), $_COOKIE );
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_a_cookie_without_the_sign_in_cookie_filters_nothing() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		TestSession::run_loader();
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_end_url_with_a_valid_cookie_ends_the_test() {
		$token                    = TestSession::start( $this->user_id, array( self::MARKER ) );
		$_GET['perfconflict_end'] = '1';
		TestSession::run_loader();
		$this->assertNull( SessionStore::get( $token ) );
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_end_url_without_a_cookie_changes_nothing() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		unset( $_COOKIE[ Cookie::name() ] );
		$before                   = $this->stored( 'perfconflict_sessions' );
		$_GET['perfconflict_end'] = '1';
		TestSession::run_loader();
		$this->assertSame( $before, $this->stored( 'perfconflict_sessions' ) );
	}

	public function test_logout_ends_the_test() {
		$token = TestSession::start( $this->user_id, array( self::MARKER ) );
		TestSession::run_loader();
		do_action( 'wp_logout' );
		$this->assertNull( SessionStore::get( $token ) );
		$this->assertContains( self::MARKER, get_option( 'active_plugins' ) );
	}

	public function test_a_fatal_error_ends_the_test_and_saves_the_result() {
		$token = TestSession::start( $this->user_id, array( self::MARKER ) );
		TestSession::run_loader();
		perfconflict_loader_shutdown(
			array(
				'type'    => E_ERROR,
				'message' => 'x',
				'file'    => WP_PLUGIN_DIR . '/perfconflict-fixture-fatal/perfconflict-fixture-fatal.php',
				'line'    => 1,
			)
		);
		$this->assertNull( SessionStore::get( $token ) );
		$result = get_option( 'perfconflict_last_result' );
		$this->assertSame( 'fatal', $result['type'] );
		$this->assertSame( 'perfconflict-fixture-fatal', $result['plugin'] );
		$this->assertStringStartsNotWith( '/', $result['file'] );
		$this->assertStringEndsWith( 'perfconflict-fixture-fatal/perfconflict-fixture-fatal.php', $result['file'] );
	}

	public function test_a_warning_does_not_end_the_test() {
		$token = TestSession::start( $this->user_id, array( self::MARKER ) );
		TestSession::run_loader();
		perfconflict_loader_shutdown(
			array(
				'type'    => E_WARNING,
				'message' => 'x',
				'file'    => __FILE__,
				'line'    => 1,
			)
		);
		$this->assertNotNull( SessionStore::get( $token ) );
	}

	public function test_init_with_a_different_user_ends_the_test() {
		$token = TestSession::start( $this->user_id, array( self::MARKER ) );
		TestSession::run_loader();
		wp_set_current_user( self::factory()->user->create() );
		do_action( 'init' );
		$this->assertNull( SessionStore::get( $token ) );
	}

	public function test_caches_are_bypassed_during_a_test() {
		TestSession::start( $this->user_id, array( self::MARKER ) );
		TestSession::run_loader();
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
		$headers = apply_filters( 'nocache_headers', array() );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	public function test_network_plugins_are_hidden_on_that_site_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'active_sitewide_plugins', array( self::MARKER => time() ) );
		$other = self::factory()->blog->create();

		switch_to_blog( $other );
		TestSession::start( $this->user_id, array(), array( self::MARKER ) );
		restore_current_blog();
		TestSession::run_loader();
		$this->assertArrayHasKey( self::MARKER, get_site_option( 'active_sitewide_plugins' ), 'A cookie signed for another site does nothing.' );
	}

	public function test_a_network_write_during_a_test_is_discarded() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'active_sitewide_plugins', array( self::MARKER => time() ) );
		TestSession::start( $this->user_id, array(), array( self::MARKER ) );
		TestSession::run_loader();
		$before = $this->stored_site_option( 'active_sitewide_plugins' );

		update_site_option( 'active_sitewide_plugins', array( self::OTHER => time() ) );

		$this->assertSame( $before, $this->stored_site_option( 'active_sitewide_plugins' ) );
	}

	private function stored_site_option( string $option ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d", $option, get_current_network_id() ) );
	}

	public function test_network_plugins_in_off_network_are_dropped() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'active_sitewide_plugins', array( self::MARKER => time() ) );
		TestSession::start( $this->user_id, array(), array( self::MARKER ) );
		TestSession::run_loader();
		$this->assertArrayNotHasKey( self::MARKER, get_site_option( 'active_sitewide_plugins' ) );
		$this->assertArrayHasKey( self::MARKER, $GLOBALS['perfconflict_saved']['active_sitewide_plugins'] );
	}
}
