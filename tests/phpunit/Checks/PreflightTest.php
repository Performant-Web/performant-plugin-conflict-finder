<?php
/**
 * Covers whether a test may start, the reasons it may not, the status header, and ending stale tests.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- A test of real files in a temporary folder.

namespace Performant\ConflictFinder\Tests\Checks;

use Performant\ConflictFinder\Checks\Preflight;
use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Session\SessionStore;
use WP_UnitTestCase;

/**
 * WPMU_PLUGIN_DIR is a temporary folder (tests/phpunit/bootstrap.php); each test starts with no loader,
 * no sessions and no pending update.
 */
class PreflightTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->wipe();
		SessionStore::delete_all();
		delete_site_transient( 'update_plugins' );
		delete_option( 'perfconflict_secret' );
		delete_option( 'perfconflict_loader_version' );
	}

	public function tear_down() {
		$this->wipe();
		SessionStore::delete_all();
		delete_site_transient( 'update_plugins' );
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

	private function codes(): array {
		return array_column( Preflight::reasons(), 'code' );
	}

	private function install_current_loader() {
		LoaderInstaller::install();
		$this->assertSame( LoaderInstaller::CURRENT, LoaderInstaller::status() );
	}

	private function create_session( int $user_id ): void {
		SessionStore::create(
			array(
				'user_id' => $user_id,
				'blog_id' => 1,
				'kept'    => array(),
			)
		);
	}

	private function pending_update() {
		set_site_transient(
			'update_plugins',
			(object) array( 'response' => array( 'example/example.php' => (object) array( 'new_version' => '2.0' ) ) )
		);
	}

	public function test_no_loader_means_loader_missing_and_header_says_so() {
		$this->assertSame( array( 'loader_missing' ), $this->codes() );
		$this->assertSame( 'Loader not installed', Preflight::header( get_current_user_id() ) );
	}

	public function test_a_file_that_is_not_ours_means_loader_foreign() {
		mkdir( WPMU_PLUGIN_DIR );
		file_put_contents( LoaderFile::path(), "<?php\n// Someone else's.\n" );
		$this->assertContains( 'loader_foreign', $this->codes() );
		$this->assertSame( 'Loader not installed', Preflight::header( get_current_user_id() ) );
	}

	public function test_a_loader_of_another_version_means_loader_stale() {
		mkdir( WPMU_PLUGIN_DIR );
		$old = str_replace( LoaderFile::version(), 'aaaaaaaaaaaa', LoaderFile::contents() );
		file_put_contents( LoaderFile::path(), $old );
		$this->assertContains( 'loader_stale', $this->codes() );
		$this->assertSame( 'Loader out of date', Preflight::header( get_current_user_id() ) );
	}

	public function test_a_pending_plugin_update_is_a_reason_with_a_link() {
		$this->install_current_loader();
		$this->pending_update();

		$reasons = Preflight::reasons();
		$this->assertSame( array( 'updates_pending' ), array_column( $reasons, 'code' ) );
		$this->assertSame( self_admin_url( 'update-core.php' ), $reasons[0]['link'] );
		$this->assertSame( 'Not safe to test: updates pending', Preflight::header( get_current_user_id() ) );
	}

	public function test_a_pending_database_upgrade_is_a_reason_with_a_link() {
		global $wp_db_version;
		$this->install_current_loader();
		$saved = get_option( 'db_version' );
		update_option( 'db_version', (int) $wp_db_version - 1 );

		$reasons = Preflight::reasons();
		$header  = Preflight::header( get_current_user_id() );
		update_option( 'db_version', $saved );

		$this->assertSame( array( 'db_upgrade_pending' ), array_column( $reasons, 'code' ) );
		$this->assertSame( self_admin_url( 'update-core.php' ), $reasons[0]['link'] );
		$this->assertSame( 'Not safe to test: updates pending', $header );
	}

	public function test_current_loader_no_updates_and_matching_db_version_is_ready() {
		global $wp_db_version;
		$this->install_current_loader();
		update_option( 'db_version', (int) $wp_db_version );

		$this->assertSame( array(), Preflight::reasons() );
		$this->assertSame( 'Ready', Preflight::header( get_current_user_id() ) );
	}

	public function test_a_live_session_for_the_user_makes_the_header_testing() {
		$this->install_current_loader();
		$this->pending_update();
		$user_id = get_current_user_id();
		$this->create_session( $user_id );

		$this->assertSame( 'Testing', Preflight::header( $user_id ) );
	}

	public function test_a_session_of_another_user_does_not_make_the_header_testing() {
		$this->install_current_loader();
		global $wp_db_version;
		update_option( 'db_version', (int) $wp_db_version );
		$this->create_session( get_current_user_id() + 1000 );

		$this->assertSame( 'Ready', Preflight::header( get_current_user_id() ) );
	}

	public function test_a_stale_loader_ends_the_sessions_and_counts_them() {
		mkdir( WPMU_PLUGIN_DIR );
		file_put_contents( LoaderFile::path(), str_replace( LoaderFile::version(), 'aaaaaaaaaaaa', LoaderFile::contents() ) );
		$this->create_session( 1 );
		$this->create_session( 2 );

		$this->assertSame( 2, Preflight::end_tests_if_stale() );
		$this->assertFalse( get_option( 'perfconflict_sessions', false ) );
	}

	public function test_a_current_loader_keeps_the_sessions() {
		$this->install_current_loader();
		$this->create_session( 1 );
		$this->create_session( 2 );

		$this->assertSame( 0, Preflight::end_tests_if_stale() );
		$this->assertCount( 2, get_option( 'perfconflict_sessions', array() ) );
	}
}
