<?php
/**
 * Covers the kept set and the units that move together.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- A fixed seed keeps the property check repeatable.

namespace Performant\ConflictFinder\Tests\Plugins;

use Performant\ConflictFinder\Plugins\Dependencies;
use WP_UnitTestCase;

/**
 * Pure-function checks on arrays built in the test.
 */
class DependenciesTest extends WP_UnitTestCase {

	/**
	 * Builds an inventory from specs like "addon/addon.php>base,other" (file, then the slugs it requires).
	 *
	 * @param string ...$specs One per plugin; a "*" before the file marks ourselves.
	 * @return array<string, array<string, mixed>>
	 */
	private function inventory( string ...$specs ): array {
		$inventory = array();
		foreach ( $specs as $spec ) {
			$is_us    = str_starts_with( $spec, '*' );
			$parts    = explode( '>', ltrim( $spec, '*' ) . '>' );
			$requires = array_values( array_filter( explode( ',', $parts[1] ) ) );

			$inventory[ $parts[0] ] = array(
				'name'     => $parts[0],
				'version'  => '1',
				'requires' => $requires,
				'network'  => false,
				'self'     => $is_us,
			);
		}
		return $inventory;
	}

	public function test_add_on_and_base_form_one_sorted_unit() {
		$plan = Dependencies::plan( $this->inventory( 'base/base.php', 'addon/addon.php>base' ), array() );
		$this->assertSame( array( array( 'addon/addon.php', 'base/base.php' ) ), $plan['units'] );
		$this->assertSame( array(), $plan['kept'] );
	}

	public function test_chain_is_one_unit() {
		$plan = Dependencies::plan( $this->inventory( 'a/a.php>b', 'b/b.php>c', 'c/c.php' ), array() );
		$this->assertSame( array( array( 'a/a.php', 'b/b.php', 'c/c.php' ) ), $plan['units'] );
	}

	public function test_diamond_is_one_unit() {
		$inv  = $this->inventory( 'a/a.php>b,c', 'b/b.php>d', 'c/c.php>d', 'd/d.php' );
		$plan = Dependencies::plan( $inv, array() );
		$this->assertSame( array( array( 'a/a.php', 'b/b.php', 'c/c.php', 'd/d.php' ) ), $plan['units'] );
	}

	public function test_missing_required_slug_leaves_its_own_unit() {
		$plan = Dependencies::plan( $this->inventory( 'x/x.php>gone', 'y/y.php' ), array() );
		$this->assertSame( array( array( 'x/x.php' ), array( 'y/y.php' ) ), $plan['units'] );
	}

	public function test_keeping_the_add_on_keeps_its_base_and_ourselves() {
		$inv  = $this->inventory( 'addon/addon.php>base', 'base/base.php', '*me/me.php', 'other/other.php' );
		$plan = Dependencies::plan( $inv, array( 'addon/addon.php', 'not/installed.php' ) );
		$this->assertSame( array( 'addon/addon.php', 'base/base.php', 'me/me.php' ), $plan['kept'] );
		$this->assertSame( array( array( 'other/other.php' ) ), $plan['units'] );
	}

	public function test_filter_adds_to_kept() {
		$inv = $this->inventory( 'a/a.php', 'b/b.php' );
		add_filter( 'perfconflict_keep_on', static fn ( array $files ): array => array_merge( $files, array( 'b/b.php' ) ) );
		$plan = Dependencies::plan( $inv, array() );
		remove_all_filters( 'perfconflict_keep_on' );
		$this->assertSame( array( 'b/b.php' ), $plan['kept'] );
		$this->assertSame( array( array( 'a/a.php' ) ), $plan['units'] );
	}

	public function test_no_plugin_is_on_with_a_required_plugin_off_for_any_subset_of_units() {
		mt_srand( 1313 );
		for ( $round = 0; $round < 200; $round++ ) {
			$count = mt_rand( 1, 30 );
			$specs = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$slugs = array();
				for ( $j = 0, $n = mt_rand( 0, 3 ); $j < $n; $j++ ) {
					$slugs[] = 'p' . mt_rand( 0, $count + 2 ); // May name a missing plugin.
				}
				$specs[] = "p$i/p$i.php>" . implode( ',', $slugs );
			}
			$inv  = $this->inventory( ...$specs );
			$keep = mt_rand( 0, 1 ) ? array( 'p0/p0.php' ) : array();
			$plan = Dependencies::plan( $inv, $keep );
			$by   = array();
			foreach ( array_keys( $inv ) as $file ) {
				$by[ dirname( $file ) ] = $file;
			}

			$units = $plan['units'];
			for ( $try = 0; $try < 20; $try++ ) {
				$on = array_fill_keys( $plan['kept'], true );
				foreach ( $units as $unit ) {
					if ( mt_rand( 0, 1 ) ) {
						$on += array_fill_keys( $unit, true );
					}
				}
				foreach ( array_keys( $on ) as $file ) {
					foreach ( $inv[ $file ]['requires'] as $slug ) {
						if ( isset( $by[ $slug ] ) ) {
							$this->assertArrayHasKey( $by[ $slug ], $on, "$file on, $slug off (round $round)" );
						}
					}
				}
			}
		}
	}
}
