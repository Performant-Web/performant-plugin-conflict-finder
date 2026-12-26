<?php
/**
 * Covers the admin-post handlers: who may act, the nonce, and what each one stores.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- A test posts its own requests and works on temporary files.

namespace Performant\ConflictFinder\Tests\Admin;

use Performant\ConflictFinder\Admin\Actions;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;
use Performant\ConflictFinder\Tests\Lab\PluginFixtures;
use WP_UnitTestCase;

/**
 * A redirect or a wp_die() is turned into an exception so the handler's exit is never reached.
 */
class ActionsTest extends WP_UnitTestCase {

	private const MARKER = 'perfconflict-fixture-marker/perfconflict-fixture-marker.php';
	private const BASE   = 'perfconflict-fixture-base/perfconflict-fixture-base.php';
	private const ADDON  = 'perfconflict-fixture-addon/perfconflict-fixture-addon.php';

	/**
	 * The administrator running the handlers.
	 *
	 * @var int
	 */
	private $admin;

	public function set_up() {
		parent::set_up();
		$this->wipe_loader();
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base', 'perfconflict-fixture-addon' );
		PluginFixtures::activate( self::MARKER, self::BASE, self::ADDON, plugin_basename( PERFCONFLICT_FILE ) );
		delete_option( 'perfconflict_sessions' );
		delete_option( 'perfconflict_last_result' );
		delete_option( 'perfconflict_secret' );
		delete_option( 'update_plugins' );
		delete_site_transient( 'update_plugins' );
		mkdir( WPMU_PLUGIN_DIR );
		LoaderInstaller::install();

		$this->admin = $this->make_admin();
		wp_set_current_user( $this->admin );
		$_POST    = array();
		$_REQUEST = array();
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ), 1000 );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
	}

	public function tear_down() {
		Cookie::use_sender( null );
		$_POST    = array();
		$_REQUEST = array();
		PluginFixtures::remove_all();
		$this->wipe_loader();
		delete_option( 'perfconflict_sessions' );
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
	}

	private function make_admin( string $role = 'administrator' ): int {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		if ( is_multisite() && 'administrator' === $role ) {
			grant_super_admin( $user );
		}
		return $user;
	}

	/**
	 * Run a handler with a valid nonce unless told otherwise, and return what it ended with.
	 *
	 * @param string $action The action without the prefix.
	 * @param array  $post   The posted fields.
	 * @param bool   $nonce  Whether to send a valid nonce.
	 * @return string
	 */
	private function call_handler( string $action, array $post = array(), bool $nonce = true ): string {
		$_POST = $post;
		if ( $nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfconflict_' . $action );
		}
		// The run's own output has started the headers, so setcookie() warns; the handler's other work is what counts here.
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

	private function notice( string $result ): string {
		$this->assertStringStartsWith( 'redirect:', $result );
		parse_str( (string) wp_parse_url( $result, PHP_URL_QUERY ), $query );
		return (string) $query['perfconflict_notice'];
	}

	private function session(): ?array {
		return SessionStore::for_user( $this->admin );
	}

	private function active_plugins_raw(): string {
		global $wpdb;
		return (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'active_plugins'" );
	}

	private function autoload_of( string $option ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) );
	}

	public function test_nobody_but_a_tester_may_act() {
		foreach ( array( 'editor', 'subscriber', '' ) as $role ) {
			wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
			foreach ( array( 'install', 'start', 'answer', 'end', 'keep_data' ) as $action ) {
				$this->assertSame( 'die:403', $this->call_handler( $action ), $role . ' ' . $action );
			}
		}
		$this->assertNull( get_option( 'perfconflict_sessions', null ) );
		$this->assertFalse( get_option( 'perfconflict_keep_data' ) );
	}

	public function test_a_missing_or_wrong_nonce_is_refused() {
		$this->assertSame( 'die:403', $this->call_handler( 'start', array(), false ) );
		$_REQUEST['_wpnonce'] = 'wrong';
		$this->assertSame( 'die:403', $this->call_handler( 'keep_data', array( 'keep_data' => '1' ), false ) );
		$this->assertFalse( get_option( 'perfconflict_keep_data' ) );
		$this->assertNull( $this->session() );
	}

	public function test_no_nopriv_hook_is_added() {
		Actions::register();
		$this->assertFalse( has_action( 'admin_post_nopriv_perfconflict_start' ) );
		$this->assertNotFalse( has_action( 'admin_post_perfconflict_start' ) );
	}

	public function test_install_creates_the_loader() {
		$this->wipe_loader();
		$this->assertSame( 'installed', $this->notice( $this->call_handler( 'install' ) ) );
		$this->assertSame( LoaderInstaller::CURRENT, LoaderInstaller::status() );
	}

	public function test_install_leaves_a_foreign_file() {
		file_put_contents( \Performant\ConflictFinder\Loader\LoaderFile::path(), "<?php // not ours\n" );
		$this->assertSame( 'foreign', $this->notice( $this->call_handler( 'install' ) ) );
	}

	public function test_start_is_refused_while_an_update_is_pending() {
		set_site_transient( 'update_plugins', (object) array( 'response' => array( self::BASE => (object) array() ) ) );
		$this->assertSame( 'not_safe', $this->notice( $this->call_handler( 'start' ) ) );
		$this->assertNull( $this->session() );
	}

	public function test_start_keeps_the_chosen_plugin_and_what_it_needs() {
		$post   = array( 'keep_on' => array( self::ADDON, 'not-active/not-active.php' ) );
		$result = $this->call_handler( 'start', $post );
		$this->assertSame( 'started', $this->notice( $result ) );

		$session = $this->session();
		$this->assertSame( array( self::ADDON, self::BASE, plugin_basename( PERFCONFLICT_FILE ) ), array_values( array_intersect( array( self::ADDON, self::BASE, plugin_basename( PERFCONFLICT_FILE ) ), $session['kept'] ) ) );
		$this->assertSame( 3, count( $session['kept'] ) );
		$this->assertSame( array( self::MARKER ), array_merge( $session['off'], $session['off_network'] ) );
		$this->assertSame( 0, $session['step'] );
	}

	public function test_start_sets_a_cookie_the_loader_accepts() {
		$sent = array();
		Cookie::use_sender(
			static function ( $name, $value ) use ( &$sent ) {
				$sent[] = array( $name, $value );
			}
		);
		$this->call_handler( 'start' );
		$session = $this->session();
		$found   = array_values(
			array_filter(
				$sent,
				static fn ( $cookie ) => Cookie::name() === $cookie[0]
			)
		);
		$this->assertCount( 1, $found );
		$value = $found[0][1];
		$this->assertSame( $session['token'], Cookie::verify( $value )['token'] ?? null );
		$this->assertSame( $this->admin, Cookie::verify( $value )['user_id'] ?? null );
		$this->assertSame( get_current_blog_id(), Cookie::verify( $value )['blog_id'] ?? null );
	}

	public function test_a_site_administrator_who_is_not_a_super_admin_is_refused() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: on single site an administrator passes activate_plugins and may act.' );
		}
		$site_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertFalse( is_super_admin( $site_admin ) );

		wp_set_current_user( $site_admin );
		foreach ( array( 'install', 'start', 'answer', 'end', 'keep_data' ) as $action ) {
			$this->assertSame( 'die:403', $this->call_handler( $action, array( 'keep_data' => '1' ) ), $action );
		}
		$this->assertNull( SessionStore::for_user( $site_admin ) );
		$this->assertNull( get_option( 'perfconflict_sessions', null ) );
		$this->assertFalse( get_option( 'perfconflict_keep_data' ) );
	}

	public function test_answer_moves_on_and_refuses_the_same_step_twice() {
		$this->call_handler( 'start' );
		$first = $this->session();
		$post  = array(
			'answer'   => 'fixed',
			'step_key' => $first['step_key'],
		);
		$this->assertSame( 'started', $this->notice( $this->call_handler( 'answer', $post ) ) );

		$second = $this->session();
		$this->assertSame( 1, $second['step'] );
		$this->assertNotSame( $first['step_key'], $second['step_key'] );
		$this->assertSame( array( 'fixed' ), $second['answers'] );
		$this->assertCount( 1, $second['history'] );

		$this->assertSame( 'old_answer', $this->notice( $this->call_handler( 'answer', $post ) ) );
		$this->assertSame( array( 'fixed' ), $this->session()['answers'] );
	}

	public function test_answering_to_the_end_stores_the_culprit_and_ends_the_test() {
		$this->call_handler( 'start' );
		for ( $i = 0; $i < 10; $i++ ) {
			if ( null === $this->session() ) {
				break;
			}
			$session = $this->session();
			$off     = array_merge( $session['off'], $session['off_network'] );
			$answer  = in_array( self::MARKER, $off, true ) ? 'fixed' : 'broken';
			$this->call_handler(
				'answer',
				array(
					'answer'   => $answer,
					'step_key' => $session['step_key'],
				)
			);
		}
		$this->assertNull( $this->session() );
		$last = get_option( 'perfconflict_last_result' );
		$this->assertSame( 'culprit', $last['type'] );
		$this->assertSame( self::MARKER, $last['plugins'][0]['file'] );
		$this->assertContains( $this->autoload_of( 'perfconflict_last_result' ), array( 'no', 'off', 'auto-off' ) );
	}

	public function test_end_deletes_only_the_users_session() {
		$other = $this->make_admin();
		$token = SessionStore::create( array( 'user_id' => $other ) );
		$this->call_handler( 'start' );
		$this->assertNotNull( $this->session() );

		$this->assertSame( 'ended', $this->notice( $this->call_handler( 'end' ) ) );
		$this->assertNull( $this->session() );
		$this->assertNotNull( SessionStore::get( $token ) );
	}

	public function test_keep_data_is_saved_without_autoload() {
		$this->assertSame( 'keep_data_saved', $this->notice( $this->call_handler( 'keep_data', array( 'keep_data' => '1' ) ) ) );
		$this->assertEquals( 1, get_option( 'perfconflict_keep_data' ) );
		$this->assertContains( $this->autoload_of( 'perfconflict_keep_data' ), array( 'no', 'off', 'auto-off' ) );

		$this->call_handler( 'keep_data' );
		$this->assertEquals( 0, get_option( 'perfconflict_keep_data' ) );
		$this->assertNotFalse( get_option( 'perfconflict_keep_data' ) );
	}

	public function test_a_whole_run_never_writes_the_active_plugins() {
		$before = $this->active_plugins_raw();
		$this->call_handler( 'start', array( 'keep_on' => array( self::ADDON ) ) );
		$session = $this->session();
		$this->call_handler(
			'answer',
			array(
				'answer'   => 'fixed',
				'step_key' => $session['step_key'],
			)
		);
		$this->call_handler( 'end' );
		$this->assertSame( $before, $this->active_plugins_raw() );
	}
}
