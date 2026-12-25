<?php
/**
 * Covers the lab's fixture plugins and helper.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Lab;

use WP_UnitTestCase;

/**
 * PluginFixtures installs, generates and removes fixture plugins.
 */
class PluginFixturesTest extends WP_UnitTestCase {

	const ALL = array(
		'perfconflict-fixture-marker',
		'perfconflict-fixture-fatal',
		'perfconflict-fixture-writer',
		'perfconflict-fixture-base',
		'perfconflict-fixture-addon',
		'perfconflict-fixture-chain-a',
		'perfconflict-fixture-chain-b',
		'perfconflict-fixture-chain-c',
		'perfconflict-fixture-diamond-top',
		'perfconflict-fixture-diamond-left',
		'perfconflict-fixture-diamond-right',
		'perfconflict-fixture-diamond-bottom',
		'perfconflict-fixture-orphan',
	);

	public function tear_down() {
		PluginFixtures::remove_all();
		parent::tear_down();
	}

	public function test_install_lists_every_fixture_with_name_and_version() {
		PluginFixtures::install( ...self::ALL );
		$plugins = get_plugins();
		foreach ( self::ALL as $slug ) {
			$key = $slug . '/' . $slug . '.php';
			$this->assertArrayHasKey( $key, $plugins );
			$this->assertNotSame( '', $plugins[ $key ]['Name'] );
			$this->assertSame( '1.0.0', $plugins[ $key ]['Version'] );
		}
	}

	public function test_addon_requires_base() {
		PluginFixtures::install( 'perfconflict-fixture-addon' );
		$plugins = get_plugins();
		$this->assertSame( 'perfconflict-fixture-base', $plugins['perfconflict-fixture-addon/perfconflict-fixture-addon.php']['RequiresPlugins'] );
	}

	public function test_install_rejects_an_unknown_fixture() {
		$this->expectException( \InvalidArgumentException::class );
		PluginFixtures::install( 'perfconflict-fixture-nope' );
	}

	public function test_generate_gives_plugin_files_in_number_order() {
		$files = PluginFixtures::generate( 200 );
		$this->assertCount( 200, $files );
		$this->assertSame( 'perfconflict-gen-001/perfconflict-gen-001.php', $files[0] );
		$this->assertSame( 'perfconflict-gen-200/perfconflict-gen-200.php', $files[199] );
		$sorted = $files;
		sort( $sorted );
		$this->assertSame( $files, $sorted );
		$this->assertArrayHasKey( $files[199], get_plugins() );
	}

	public function test_activate_sets_the_active_plugins() {
		PluginFixtures::activate( 'a/a.php', 'b/b.php' );
		$this->assertSame( array( 'a/a.php', 'b/b.php' ), get_option( 'active_plugins' ) );
	}

	public function test_remove_all_deletes_the_fixtures_and_resets_options() {
		PluginFixtures::install( ...self::ALL );
		PluginFixtures::generate( 3 );
		update_option( 'perfconflict_fixture_fatal', '1' );
		PluginFixtures::remove_all();
		$this->assertSame( array(), (array) glob( WP_PLUGIN_DIR . '/perfconflict-*' ) );
		$this->assertFalse( get_option( 'perfconflict_fixture_fatal' ) );
	}
}
