<?php
/**
 * Covers activation, deactivation and uninstall (SPEC §14, CORE C12).
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- Tests read the options table and temporary files directly.

namespace Performant\ConflictFinder\Tests;

use Performant\ConflictFinder\Lifecycle;
use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Session\SessionStore;
use WP_UnitTestCase;

/**
 * WPMU_PLUGIN_DIR is a temporary folder (tests/phpunit/bootstrap.php); each test starts without it.
 */
class LifecycleTest extends WP_UnitTestCase {

	private const OUR_OPTIONS = array(
		'perfconflict_secret',
		'perfconflict_sessions',
		'perfconflict_loader_version',
		'perfconflict_last_result',
		'perfconflict_keep_data',
	);

	public function set_up() {
		parent::set_up();
		$this->wipe();
		foreach ( self::OUR_OPTIONS as $option ) {
			delete_option( $option );
		}
		delete_option( 'active_plugins' );
	}

	public function tear_down() {
		$this->wipe();
		parent::tear_down();
	}

	private function wipe() {
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			chmod( WPMU_PLUGIN_DIR, 0755 );
			foreach ( glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	/**
	 * The raw stored value of an option on the current site, read past the options cache. Null when absent.
	 *
	 * @param string $name The option name.
	 * @return string|null
	 */
	private function option_row( string $name ): ?string {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		return null === $value ? null : (string) $value;
	}

	/**
	 * Names of our options that are still stored on the current site.
	 *
	 * @return string[]
	 */
	private function our_rows(): array {
		global $wpdb;
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfconflict\\_%'" );
		sort( $names );
		return $names;
	}

	public function test_activation_creates_no_option_and_no_file() {
		mkdir( WPMU_PLUGIN_DIR );
		Lifecycle::activate();
		$this->assertSame( array(), $this->our_rows() );
		$this->assertSame( array(), glob( WPMU_PLUGIN_DIR . '/*' ) );
	}

	public function test_deactivation_ends_every_test_and_removes_the_loader() {
		mkdir( WPMU_PLUGIN_DIR );
		$this->assertTrue( LoaderInstaller::install() );
		SessionStore::create( array( 'user_id' => 1 ) );
		SessionStore::create( array( 'user_id' => 2 ) );
		$this->assertNotNull( $this->option_row( 'perfconflict_sessions' ) );

		update_option( 'active_plugins', array( 'hello/hello.php' ) );
		$before = $this->option_row( 'active_plugins' );

		Lifecycle::deactivate( false );

		$this->assertFileDoesNotExist( LoaderFile::path() );
		$this->assertNull( $this->option_row( 'perfconflict_sessions' ) );
		$this->assertSame( $before, $this->option_row( 'active_plugins' ) );
	}

	public function test_uninstall_removes_the_loader_and_all_five_options() {
		mkdir( WPMU_PLUGIN_DIR );
		LoaderInstaller::install();
		SessionStore::create( array( 'user_id' => 1 ) );
		update_option( 'perfconflict_last_result', 'x', false );
		update_option( 'perfconflict_keep_data', false, false );

		Lifecycle::uninstall();

		$this->assertFileDoesNotExist( LoaderFile::path() );
		$this->assertSame( array(), $this->our_rows() );
	}

	public function test_keep_data_leaves_only_the_last_result() {
		mkdir( WPMU_PLUGIN_DIR );
		LoaderInstaller::install();
		SessionStore::create( array( 'user_id' => 1 ) );
		update_option( 'perfconflict_last_result', 'x', false );
		update_option( 'perfconflict_keep_data', true, false );

		Lifecycle::uninstall();

		$this->assertFileDoesNotExist( LoaderFile::path() );
		$this->assertSame( array( 'perfconflict_last_result' ), $this->our_rows() );
	}

	public function test_network_deactivation_removes_the_sessions_of_two_sites() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Single-site run: network deactivation needs the multisite run of bin/check.' );
		}
		$first  = get_current_blog_id();
		$second = self::factory()->blog->create();

		foreach ( array( $first, $second ) as $site_id ) {
			switch_to_blog( $site_id );
			SessionStore::create( array( 'user_id' => 1 ) );
			restore_current_blog();
		}

		Lifecycle::deactivate( true );

		foreach ( array( $first, $second ) as $site_id ) {
			switch_to_blog( $site_id );
			$this->assertNull( $this->option_row( 'perfconflict_sessions' ), "Sessions left on site {$site_id}." );
			restore_current_blog();
		}
	}
}
