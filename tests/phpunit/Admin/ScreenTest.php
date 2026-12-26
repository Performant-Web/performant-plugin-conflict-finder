<?php
/**
 * Covers the Tools → Conflict Finder page, first part.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Real files in a temporary folder; WordPress globals.

namespace Performant\ConflictFinder\Tests\Admin;

use Performant\ConflictFinder\Admin\Screen;
use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Plugins\Inventory;
use Performant\ConflictFinder\Report\Note;
use Performant\ConflictFinder\Session\SessionStore;
use Performant\ConflictFinder\Tests\Lab\PluginFixtures;
use WP_UnitTestCase;

/**
 * The page's output is captured and checked.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->wipe();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		delete_site_transient( 'update_plugins' );
	}

	public function tear_down() {
		unset( $_GET['perfconflict_notice'] );
		delete_option( 'perfconflict_last_result' );
		delete_option( 'perfconflict_sessions' );
		wp_dequeue_script( 'perfconflict-copy-note' );
		PluginFixtures::remove_all();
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

	private function page(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function install_loader(): void {
		mkdir( WPMU_PLUGIN_DIR );
		LoaderInstaller::install();
	}

	private function has_menu(): bool {
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Screen::add_menu();
		foreach ( $submenu['tools.php'] ?? array() as $item ) {
			if ( Screen::SLUG === $item[2] ) {
				return true;
			}
		}
		return false;
	}

	public function test_administrator_has_the_menu_and_editor_does_not(): void {
		if ( is_multisite() ) {
			$this->assertFalse( $this->has_menu(), 'not network-active' );
			$site_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
			wp_set_current_user( $site_admin );
			$this->assertFalse( $this->has_menu(), 'not a super administrator' );
			return;
		}
		$this->assertTrue( $this->has_menu() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $this->has_menu() );
	}

	public function test_no_loader_offers_install_and_disables_start(): void {
		$out = $this->page();
		$this->assertStringContainsString( 'Install the loader', $out );
		$this->assertStringContainsString( LoaderFile::path(), $out );
		$this->assertMatchesRegularExpression( '/<input[^>]*value="Start the test"[^>]*disabled|<input[^>]*disabled[^>]*value="Start the test"/', $out );
		$this->assertStringContainsString( 'The loader is not installed.', $out );
	}

	public function test_stale_loader_offers_update(): void {
		mkdir( WPMU_PLUGIN_DIR );
		file_put_contents( LoaderFile::path(), "<?php\n" . LoaderFile::marker() . "\n// version: old\n" );
		$this->assertSame( LoaderInstaller::STALE, LoaderInstaller::status() );
		$this->assertStringContainsString( 'Update the loader', $this->page() );
	}

	public function test_foreign_file_shows_message_and_no_install_button(): void {
		mkdir( WPMU_PLUGIN_DIR );
		file_put_contents( LoaderFile::path(), "<?php\n// not ours\n" );
		$out = $this->page();
		$this->assertStringContainsString( 'it is not ours', $out );
		$this->assertStringNotContainsString( 'perfconflict_install', $out );
	}

	public function test_not_writable_notice_shows_the_file_text(): void {
		$_GET['perfconflict_notice'] = 'not_writable';
		$out                         = $this->page();
		$this->assertMatchesRegularExpression( '#<textarea[^>]*>(.*?)</textarea>#s', $out );
		preg_match( '#<textarea[^>]*>(.*?)</textarea>#s', $out, $m );
		$this->assertSame( LoaderFile::contents(), html_entity_decode( $m[1] ) );
	}

	public function test_unknown_notice_shows_nothing(): void {
		$_GET['perfconflict_notice'] = '<b>x</b>';
		$this->assertStringNotContainsString( 'notice-info', $this->page() );
	}

	public function test_pending_update_gives_reason_with_link_and_disables_start(): void {
		$this->install_loader();
		set_site_transient( 'update_plugins', (object) array( 'response' => array( 'x/x.php' => (object) array() ) ) );
		$out = $this->page();
		$this->assertStringContainsString( 'update-core.php', $out );
		$this->assertStringContainsString( 'A plugin update is waiting', $out );
		$this->assertMatchesRegularExpression( '/<input[^>]*disabled[^>]*>/', $out );
	}

	public function test_keep_on_groups_units_and_leaves_us_out(): void {
		$this->install_loader();
		PluginFixtures::install( 'perfconflict-fixture-base', 'perfconflict-fixture-addon' );
		PluginFixtures::activate(
			'perfconflict-fixture-base/perfconflict-fixture-base.php',
			'perfconflict-fixture-addon/perfconflict-fixture-addon.php',
			plugin_basename( PERFCONFLICT_FILE )
		);
		$out = $this->page();
		$this->assertSame( 1, substr_count( $out, 'These move together:' ) );
		$this->assertSame( 2, substr_count( $out, 'name="keep_on[]"' ) );
		$this->assertStringNotContainsString( 'value="' . plugin_basename( PERFCONFLICT_FILE ) . '"', $out );
	}

	public function test_each_form_has_its_action_and_nonce(): void {
		$this->install_loader();
		$out = $this->page();
		foreach ( array( 'perfconflict_start', 'perfconflict_keep_data' ) as $action ) {
			$this->assertStringContainsString( 'name="action" value="' . $action . '"', $out );
		}
		$this->assertSame( 2, substr_count( $out, 'name="_wpnonce"' ) );
	}

	public function test_page_stays_within_the_query_budget(): void {
		global $wpdb;
		$this->install_loader();
		PluginFixtures::activate( ...PluginFixtures::generate( 200 ) );
		$before = $wpdb->num_queries;
		$this->page();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}

	private function active_fixtures(): array {
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base' );
		$files = array(
			'perfconflict-fixture-marker/perfconflict-fixture-marker.php',
			'perfconflict-fixture-base/perfconflict-fixture-base.php',
		);
		PluginFixtures::activate( ...$files );
		return $files;
	}

	public function test_step_view_shows_the_step_the_names_the_forms_and_the_table(): void {
		$files = $this->active_fixtures();
		$token = SessionStore::create(
			array(
				'user_id' => get_current_user_id(),
				'blog_id' => get_current_blog_id(),
				'off'     => $files,
				'step'    => 1,
				'history' => array(
					array(
						'step'   => 0,
						'off'    => $files,
						'answer' => 'broken',
					),
				),
			)
		);
		$out   = $this->page();
		$this->assertStringContainsString( 'Step 1: 0 of 2 plugins on', $out );
		$this->assertStringContainsString( 'Fixture: marker 1.0.0', $out );
		$this->assertStringContainsString( 'Fixture: base', $out );
		$key = SessionStore::get( $token )['step_key'];
		$this->assertSame( 2, substr_count( $out, 'name="step_key" value="' . $key . '"' ) );
		$this->assertSame( 1, substr_count( $out, 'name="answer" value="fixed"' ) );
		$this->assertSame( 3, substr_count( $out, 'name="_wpnonce"' ) );
		$this->assertSame( 2, substr_count( $out, '<tr>' ), 'header row and one step' );
		$this->assertStringContainsString( 'Open the site', $out );
	}

	public function test_result_view_shows_summary_link_and_the_copy_textarea(): void {
		$files     = $this->active_fixtures();
		$inventory = Inventory::active();
		$record    = Note::record(
			array(
				'type'    => 'culprit',
				'plugin'  => $files[0],
				'history' => array(
					array(
						'step'   => 0,
						'off'    => $files,
						'answer' => 'fixed',
					),
				),
			),
			$inventory
		);
		update_option( 'perfconflict_last_result', $record, false );
		$out = $this->page();
		$this->assertStringContainsString( 'Found it: Fixture: marker 1.0.0.', $out );
		$this->assertStringContainsString( 'Nothing on the site was changed.', $out );
		$this->assertStringContainsString( 'plugins.php', $out );
		$this->assertMatchesRegularExpression( '#<textarea[^>]*id="perfconflict-note"[^>]*>(.*?)</textarea>#s', $out );
		preg_match( '#<textarea[^>]*id="perfconflict-note"[^>]*>(.*?)</textarea>#s', $out, $m );
		$this->assertSame( Note::text( $record, Note::environment() ), html_entity_decode( $m[1] ) );
		$this->assertMatchesRegularExpression( '/<button[^>]*hidden[^>]*>Copy/', $out );
		$this->assertStringContainsString( 'perfconflict_start', $out, 'a new test can start from the same page' );
	}

	public function test_fatal_result_names_the_relative_file_and_folder_without_a_path(): void {
		update_option(
			'perfconflict_last_result',
			array(
				'type'    => 'fatal',
				'file'    => 'plugins/perfconflict-fixture-fatal/perfconflict-fixture-fatal.php',
				'plugin'  => 'perfconflict-fixture-fatal',
				'names'   => array(),
				'plugins' => array(),
				'history' => array(),
				'time'    => time(),
			),
			false
		);
		$out = $this->page();
		$this->assertStringContainsString( 'A fatal error ended the test.', $out );
		$this->assertStringContainsString( 'plugins/perfconflict-fixture-fatal/perfconflict-fixture-fatal.php', $out );
		$this->assertStringNotContainsString( ABSPATH, $out );
	}

	public function test_copy_script_is_enqueued_on_this_page_only(): void {
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfconflict-copy-note', 'enqueued' ) );
		Screen::enqueue( 'tools_page_' . Screen::SLUG );
		$this->assertTrue( wp_script_is( 'perfconflict-copy-note', 'enqueued' ) );
	}

	public function test_plugin_site_link_is_not_shown_for_a_javascript_plugin_uri(): void {
		$file = $this->plugin_with_uri( 'javascript:alert(1)' );
		$this->found_result( $file );
		$out = $this->page();
		$this->assertStringContainsString( 'Found it: Fixture: uri 1.0.0.', $out );
		$this->assertStringNotContainsString( 'Plugin&#039;s site', $out );
		$this->assertStringNotContainsString( 'javascript:', $out );
	}

	public function test_plugin_site_link_is_shown_for_an_https_plugin_uri(): void {
		$file = $this->plugin_with_uri( 'https://example.org/' );
		$this->found_result( $file );
		$out = $this->page();
		$this->assertStringContainsString( 'Plugin&#039;s site', $out );
		$this->assertStringContainsString( 'href="https://example.org/"', $out );
	}

	/**
	 * Writes an active fixture plugin whose Plugin URI header is $uri. Removed by PluginFixtures::remove_all().
	 *
	 * @param string $uri The Plugin URI header value.
	 */
	private function plugin_with_uri( string $uri ): string {
		$slug = 'perfconflict-fixture-uri';
		$dir  = WP_PLUGIN_DIR . '/' . $slug;
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/' . $slug . '.php', "<?php\n/**\n * Plugin Name: Fixture: uri\n * Version: 1.0.0\n * Plugin URI: $uri\n */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary fixture.
		wp_clean_plugins_cache();
		$file = $slug . '/' . $slug . '.php';
		PluginFixtures::activate( $file );
		return $file;
	}

	/**
	 * Stores a last result that names $file as the culprit, as the test flow does.
	 *
	 * @param string $file Plugin file.
	 */
	private function found_result( string $file ): void {
		$record = Note::record(
			array(
				'type'    => 'culprit',
				'plugin'  => $file,
				'history' => array(
					array(
						'step'   => 0,
						'off'    => array( $file ),
						'answer' => 'fixed',
					),
				),
			),
			Inventory::active()
		);
		update_option( 'perfconflict_last_result', $record, false );
	}
}
