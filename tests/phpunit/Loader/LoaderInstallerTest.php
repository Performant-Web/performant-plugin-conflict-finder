<?php
/**
 * Covers writing, removing and classifying the must-use loader.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- A test of real files in a temporary folder.

namespace Performant\ConflictFinder\Tests\Loader;

use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use WP_Error;
use WP_UnitTestCase;

/**
 * WPMU_PLUGIN_DIR is a temporary folder (tests/phpunit/bootstrap.php); each test starts without it.
 */
class LoaderInstallerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->wipe();
		delete_option( 'perfconflict_secret' );
		delete_option( 'perfconflict_loader_version' );
	}

	public function tear_down() {
		$this->wipe();
		parent::tear_down();
	}

	private function wipe() {
		if ( is_file( WPMU_PLUGIN_DIR ) ) {
			unlink( WPMU_PLUGIN_DIR );
		}
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			chmod( WPMU_PLUGIN_DIR, 0755 );
			foreach ( glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	private function autoload_of( string $option ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) );
	}

	public function test_fresh_install_writes_the_file_whole() {
		mkdir( WPMU_PLUGIN_DIR );
		$this->assertTrue( LoaderInstaller::install() );
		$this->assertSame( LoaderFile::contents(), file_get_contents( LoaderFile::path() ) );
		$this->assertSame( array(), glob( WPMU_PLUGIN_DIR . '/*.tmp-*' ) );
		$this->assertSame( LoaderInstaller::CURRENT, LoaderInstaller::status() );
		$this->assertSame( LoaderFile::version(), get_option( 'perfconflict_loader_version' ) );
		$this->assertNotEmpty( get_option( 'perfconflict_secret' ) );
		$this->assertSame( 'off', $this->autoload_of( 'perfconflict_loader_version' ) );
		$this->assertSame( 'off', $this->autoload_of( 'perfconflict_secret' ) );
	}

	public function test_missing_folder_is_created() {
		$this->assertSame( LoaderInstaller::MISSING, LoaderInstaller::status() );
		$this->assertTrue( LoaderInstaller::install() );
		$this->assertFileExists( LoaderFile::path() );
	}

	public function test_foreign_file_is_never_overwritten() {
		mkdir( WPMU_PLUGIN_DIR );
		file_put_contents( LoaderFile::path(), "<?php\n// Someone else's.\n" );
		$this->assertSame( LoaderInstaller::FOREIGN, LoaderInstaller::status() );
		$result = LoaderInstaller::install();
		$this->assertWPError( $result );
		$this->assertSame( 'perfconflict_foreign_file', $result->get_error_code() );
		$this->assertSame( "<?php\n// Someone else's.\n", file_get_contents( LoaderFile::path() ) );
		$this->assertFalse( LoaderInstaller::remove() );
		$this->assertFileExists( LoaderFile::path() );
	}

	/**
	 * A regular file where the folder should be: no folder can be made or written there, even as root (chmod does not stop root).
	 */
	public function test_unwritable_folder_returns_the_text_to_place_by_hand() {
		file_put_contents( WPMU_PLUGIN_DIR, 'not a folder' );
		$result = LoaderInstaller::install();
		$this->assertWPError( $result );
		$this->assertSame( 'perfconflict_not_writable', $result->get_error_code() );
		$this->assertSame( LoaderFile::contents(), $result->get_error_data()['contents'] );
		$this->assertSame( array(), glob( dirname( WPMU_PLUGIN_DIR ) . '/*.tmp-*' ) );
		$this->assertFalse( get_option( 'perfconflict_loader_version' ) );
	}

	public function test_read_only_folder_returns_the_text_to_place_by_hand() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Running as root: chmod does not stop writes. The regular-file test covers this branch.' );
		}
		mkdir( WPMU_PLUGIN_DIR );
		chmod( WPMU_PLUGIN_DIR, 0555 );
		$result = LoaderInstaller::install();
		$this->assertWPError( $result );
		$this->assertSame( 'perfconflict_not_writable', $result->get_error_code() );
		$this->assertSame( LoaderFile::contents(), $result->get_error_data()['contents'] );
		$this->assertSame( array(), glob( WPMU_PLUGIN_DIR . '/*' ) );
	}

	public function test_stale_file_is_updated() {
		mkdir( WPMU_PLUGIN_DIR );
		$old = str_replace( LoaderFile::version(), 'aaaaaaaaaaaa', LoaderFile::contents() );
		file_put_contents( LoaderFile::path(), $old );
		$this->assertSame( LoaderInstaller::STALE, LoaderInstaller::status() );
		$this->assertTrue( LoaderInstaller::install() );
		$this->assertSame( LoaderInstaller::CURRENT, LoaderInstaller::status() );
	}

	public function test_install_twice_keeps_the_secret() {
		LoaderInstaller::install();
		$secret = get_option( 'perfconflict_secret' );
		LoaderInstaller::install();
		$this->assertSame( $secret, get_option( 'perfconflict_secret' ) );
	}

	public function test_remove_deletes_our_file_and_the_version_option() {
		LoaderInstaller::install();
		$this->assertTrue( LoaderInstaller::remove() );
		$this->assertFileDoesNotExist( LoaderFile::path() );
		$this->assertFalse( get_option( 'perfconflict_loader_version' ) );
	}
}
