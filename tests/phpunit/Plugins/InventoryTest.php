<?php
/**
 * Covers the saved set of active plugins: headers, order, the saved-set override and slugs.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Plugins;

use Performant\ConflictFinder\Plugins\Inventory;
use Performant\ConflictFinder\Tests\Lab\PluginFixtures;
use WP_UnitTestCase;

/**
 * Each test activates its own fixtures; the lab removes them and the saved-set global after each test.
 */
class InventoryTest extends WP_UnitTestCase {

	private const MARKER = 'perfconflict-fixture-marker/perfconflict-fixture-marker.php';
	private const BASE   = 'perfconflict-fixture-base/perfconflict-fixture-base.php';
	private const ADDON  = 'perfconflict-fixture-addon/perfconflict-fixture-addon.php';

	public function set_up() {
		parent::set_up();
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base', 'perfconflict-fixture-addon' );
	}

	public function tear_down() {
		unset( $GLOBALS['perfconflict_saved'] );
		PluginFixtures::remove_all();
		parent::tear_down();
	}

	public function test_lists_active_plugins_sorted_by_file_with_headers_and_ours() {
		$ours = plugin_basename( PERFCONFLICT_FILE );
		PluginFixtures::activate( self::ADDON, self::BASE, self::MARKER, $ours );

		$active = Inventory::active();

		$keys = array_keys( $active );
		$this->assertSame( array( self::ADDON, self::BASE, self::MARKER, $ours ), $keys );
		$sorted = $keys;
		sort( $sorted, SORT_STRING );
		$this->assertSame( $sorted, $keys );

		$this->assertSame( 'Fixture: add-on', $active[ self::ADDON ]['name'] );
		$this->assertSame( '1.0.0', $active[ self::ADDON ]['version'] );
		$this->assertSame( array( 'perfconflict-fixture-base' ), $active[ self::ADDON ]['requires'] );
		$this->assertSame( array(), $active[ self::BASE ]['requires'] );
		$this->assertTrue( $active[ $ours ]['self'] );
		$this->assertFalse( $active[ self::ADDON ]['self'] );
	}

	public function test_uses_the_saved_set_from_the_global_when_the_loader_set_one() {
		PluginFixtures::activate( self::MARKER );
		$GLOBALS['perfconflict_saved'] = array(
			'active_plugins'          => array( self::ADDON ),
			'active_sitewide_plugins' => array(),
		);

		$this->assertSame( array( self::ADDON ), array_keys( Inventory::active() ) );
	}

	public function test_a_saved_copy_with_only_active_plugins_is_used_on_a_single_site() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site: the loader never reads the network list there.' );
		}
		PluginFixtures::activate( self::MARKER );
		$GLOBALS['perfconflict_saved'] = array( 'active_plugins' => array( self::ADDON ) );

		$this->assertSame( array( self::ADDON ), array_keys( Inventory::active() ) );
	}

	public function test_an_active_file_that_is_gone_is_left_out() {
		PluginFixtures::activate( self::MARKER, 'perfconflict-gone/perfconflict-gone.php' );

		$this->assertSame( array( self::MARKER ), array_keys( Inventory::active() ) );
	}

	public function test_slug_of_folder_plugins_and_single_file_plugins() {
		$this->assertSame( 'hello', Inventory::slug_of( 'hello.php' ) );
		$this->assertSame( 'woocommerce', Inventory::slug_of( 'woocommerce/woocommerce.php' ) );
	}

	public function test_network_active_plugin_is_listed_once_as_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run (the network-active list only exists there).' );
		}
		PluginFixtures::activate( self::MARKER );
		update_site_option( 'active_sitewide_plugins', array( self::MARKER => time() ) );

		$active = Inventory::active();

		$this->assertSame( array( self::MARKER ), array_keys( $active ) );
		$this->assertTrue( $active[ self::MARKER ]['network'] );
	}

	public function test_a_saved_copy_with_only_active_plugins_still_lists_the_network_plugins_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: the network-active list is read from the site option there.' );
		}
		PluginFixtures::activate( self::ADDON );
		update_site_option( 'active_sitewide_plugins', array( self::MARKER => time() ) );
		$GLOBALS['perfconflict_saved'] = array( 'active_plugins' => array( self::ADDON ) );

		$active = Inventory::active();

		$this->assertEqualsCanonicalizing( array( self::ADDON, self::MARKER ), array_keys( $active ) );
		$this->assertTrue( $active[ self::MARKER ]['network'] );
		$this->assertFalse( $active[ self::ADDON ]['network'] );
	}
}
