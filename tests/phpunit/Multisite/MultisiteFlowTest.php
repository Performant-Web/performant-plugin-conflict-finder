<?php
/**
 * Covers a whole test on a network, run by a super administrator from a site's own Tools screen (SPEC §11).
 *
 * @package Performant\ConflictFinder
 *
 * @group multisite
 */

// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A test posts its own requests, works on temporary files and reads the stored rows.

namespace Performant\ConflictFinder\Tests\Multisite;

use Performant\ConflictFinder\Admin\Actions;
use Performant\ConflictFinder\Admin\Screen;
use Performant\ConflictFinder\Checks\Preflight;
use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Loader\LoaderInstaller;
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
class MultisiteFlowTest extends WP_UnitTestCase {

	private const MARKER = 'perfconflict-fixture-marker/perfconflict-fixture-marker.php';
	private const BASE   = 'perfconflict-fixture-base/perfconflict-fixture-base.php';

	/**
	 * The super administrator.
	 *
	 * @var int
	 */
	private $super;

	/**
	 * The second site of the network.
	 *
	 * @var int
	 */
	private $site2;

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->wipe_loader();
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base' );
		$this->site2 = self::factory()->blog->create();
		update_site_option(
			'active_sitewide_plugins',
			array(
				self::MARKER                         => time(),
				plugin_basename( PERFCONFLICT_FILE ) => time(),
			)
		);
		switch_to_blog( $this->site2 );
		PluginFixtures::activate( self::BASE );
		restore_current_blog();
		delete_site_transient( 'update_plugins' );

		$this->super = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $this->super );
		wp_set_current_user( $this->super );
		$_POST    = array();
		$_REQUEST = array();
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ), 1000 );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
	}

	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		unset( $_COOKIE[ Cookie::name() ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		PluginFixtures::remove_all();
		$this->wipe_loader();
		parent::tear_down();
	}

	public function catch_redirect( $location ) {
		throw new \RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test code.
	}

	public function die_handler() {
		return static function ( $message, $title, $args ) {
			$args = is_array( $args ) ? $args : array();
			throw new \RuntimeException( 'die:' . (int) ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test code.
		};
	}

	private function wipe_loader() {
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			foreach ( glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( WPMU_PLUGIN_DIR );
		}
		mkdir( WPMU_PLUGIN_DIR );
	}

	private function call_handler( string $action, array $post = array() ): string {
		$_POST                = $post;
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfconflict_' . $action );
		set_error_handler( static fn ( $no, $message ) => false !== strpos( $message, 'headers already sent' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Test code.
		try {
			call_user_func( array( Actions::class, 'handle_' . $action ) );
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			restore_error_handler();
		}
		return 'no exit';
	}

	/**
	 * Present the current session's cookie, as the browser would on the next request.
	 */
	private function send_cookie(): array {
		$session                     = SessionStore::for_user( $this->super );
		$_COOKIE[ Cookie::name() ]   = Cookie::issue( $session['token'], $this->super, get_current_blog_id(), (int) $session['expires'] );
		$_COOKIE[ LOGGED_IN_COOKIE ] = 'lab';
		return $session;
	}

	private function raw_site_option( string $name ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d", $name, get_current_network_id() ) );
	}

	private function raw_option( string $name ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	public function test_step_zero_on_site_two_switches_both_off_for_the_tester_only() {
		switch_to_blog( $this->site2 );
		LoaderInstaller::install();
		$this->assertStringContainsString( 'started', $this->call_handler( 'start' ) );
		$session = $this->send_cookie();
		$this->assertContains( self::MARKER, $session['off_network'] );
		$this->assertContains( self::BASE, $session['off'] );

		TestSession::run_loader();
		$this->assertArrayNotHasKey( self::MARKER, get_site_option( 'active_sitewide_plugins' ) );
		$this->assertNotContains( self::BASE, get_option( 'active_plugins' ) );
		restore_current_blog();
	}

	public function test_the_same_cookie_on_site_one_changes_nothing() {
		switch_to_blog( $this->site2 );
		LoaderInstaller::install();
		$this->call_handler( 'start' );
		$this->send_cookie();
		restore_current_blog();

		TestSession::run_loader();
		$this->assertSame( 1, get_current_blog_id() );
		$this->assertArrayHasKey( self::MARKER, get_site_option( 'active_sitewide_plugins' ), 'The cookie is bound to site 2, so site 1 is untouched.' );
	}

	public function test_a_whole_run_leaves_the_saved_lists_byte_identical() {
		switch_to_blog( $this->site2 );
		LoaderInstaller::install();
		$network = $this->raw_site_option( 'active_sitewide_plugins' );
		$site    = $this->raw_option( 'active_plugins' );

		$this->call_handler( 'start' );
		for ( $i = 0; $i < 10; $i++ ) {
			$session = SessionStore::for_user( $this->super );
			if ( null === $session ) {
				break;
			}
			$off = array_merge( $session['off'], $session['off_network'] );
			$this->call_handler(
				'answer',
				array(
					'answer'   => in_array( self::MARKER, $off, true ) ? 'fixed' : 'broken',
					'step_key' => $session['step_key'],
				)
			);
		}

		$this->assertNull( SessionStore::for_user( $this->super ) );
		$this->assertSame( 'culprit', get_option( 'perfconflict_last_result' )['type'] );
		$this->assertSame( $network, $this->raw_site_option( 'active_sitewide_plugins' ) );
		$this->assertSame( $site, $this->raw_option( 'active_plugins' ) );
		restore_current_blog();
	}

	public function test_a_site_administrator_cannot_start_and_has_no_menu() {
		switch_to_blog( $this->site2 );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$this->assertFalse( is_super_admin( $admin ) );
		$this->assertSame( 'die:403', $this->call_handler( 'start' ) );
		$this->assertNull( SessionStore::for_user( $admin ) );

		global $submenu;
		Screen::add_menu();
		$slugs = array_column( $submenu['tools.php'] ?? array(), 2 );
		$this->assertNotContains( 'performant-plugin-conflict-finder', $slugs );
		restore_current_blog();
	}

	public function test_one_loader_serves_every_site() {
		switch_to_blog( $this->site2 );
		$this->assertSame( 'redirect', substr( $this->call_handler( 'install' ), 0, 8 ) );
		$this->assertFileExists( LoaderFile::path() );
		$this->assertCount( 1, glob( WPMU_PLUGIN_DIR . '/*' ) );
		restore_current_blog();

		$this->assertSame( LoaderInstaller::CURRENT, LoaderInstaller::status() );
		$this->assertSame( 'Ready', Preflight::header( $this->super ) );
		$this->assertSame( array(), Preflight::reasons() );
	}

	public function test_a_test_started_on_another_site_creates_that_sites_secret() {
		switch_to_blog( $this->site2 );
		$this->call_handler( 'install' );
		restore_current_blog();
		$this->assertFalse( get_option( 'perfconflict_secret' ), 'Site 1 has no secret yet.' );

		$this->assertStringContainsString( 'started', $this->call_handler( 'start' ) );

		$this->assertNotEmpty( get_option( 'perfconflict_secret' ) );
		$session = SessionStore::for_user( $this->super );
		$this->assertNotNull( $session );
		$cookie = Cookie::issue( $session['token'], $this->super, 1, (int) $session['expires'] );
		$this->assertSame( $session['token'], Cookie::verify( $cookie )['token'] ?? null );
	}
}
