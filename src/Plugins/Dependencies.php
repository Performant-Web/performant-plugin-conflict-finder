<?php
/**
 * Turns the inventory and the kept-on list into the kept set and the units a search moves.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Plugins;

/**
 * A pure function of its input (plus the keep-on filter). A plugin and the plugins it requires move together,
 * so no step switches off a required plugin while its dependent stays on (SPEC F3).
 */
final class Dependencies {

	/**
	 * The kept plugins and the units the search moves.
	 *
	 * @param array<string, array{requires: string[], self: bool}> $inventory Shape of Inventory::active().
	 * @param string[]                                             $keep_on   Plugin files the tester keeps on.
	 * @return array{kept: string[], units: list<list<string>>}
	 */
	public static function plan( array $inventory, array $keep_on ): array {
		$keep_on = apply_filters( 'perfconflict_keep_on', $keep_on );
		$keep_on = is_array( $keep_on ) ? $keep_on : array();

		$by_slug = array();
		foreach ( array_keys( $inventory ) as $file ) {
			$by_slug[ Inventory::slug_of( (string) $file ) ][] = (string) $file;
		}

		$kept  = array();
		$queue = array();
		foreach ( $inventory as $file => $plugin ) {
			if ( ! empty( $plugin['self'] ) || in_array( $file, $keep_on, true ) ) {
				$kept[ $file ] = true;
				$queue[]       = (string) $file;
			}
		}
		while ( $queue ) {
			$file = array_pop( $queue );
			foreach ( self::required_files( $inventory[ $file ], $by_slug ) as $required ) {
				if ( ! isset( $kept[ $required ] ) ) {
					$kept[ $required ] = true;
					$queue[]           = $required;
				}
			}
		}

		$kept_files = array_map( 'strval', array_keys( $kept ) );
		sort( $kept_files, SORT_STRING );

		return array(
			'kept'  => $kept_files,
			'units' => self::units( $inventory, $kept, $by_slug ),
		);
	}

	/**
	 * Connected components of the suspects, joined by requires edges taken as undirected.
	 *
	 * @param array<string, array{requires: string[]}> $inventory The inventory.
	 * @param array<string, true>                      $kept      Kept files as keys.
	 * @param array<string, string[]>                  $by_slug   Plugin files by slug.
	 * @return list<list<string>>
	 */
	private static function units( array $inventory, array $kept, array $by_slug ): array {
		$neighbours = array();
		foreach ( $inventory as $file => $plugin ) {
			$file = (string) $file;
			if ( isset( $kept[ $file ] ) ) {
				continue;
			}
			$neighbours[ $file ] = $neighbours[ $file ] ?? array();
			foreach ( self::required_files( $plugin, $by_slug ) as $required ) {
				if ( isset( $kept[ $required ] ) ) {
					continue;
				}
				$neighbours[ $file ][]     = $required;
				$neighbours[ $required ][] = $file;
			}
		}

		$units = array();
		$seen  = array();
		foreach ( array_keys( $neighbours ) as $start ) {
			$start = (string) $start;
			if ( isset( $seen[ $start ] ) ) {
				continue;
			}
			$seen[ $start ] = true;
			$unit           = array();
			$stack          = array( $start );
			while ( $stack ) {
				$file   = array_pop( $stack );
				$unit[] = $file;
				foreach ( $neighbours[ $file ] as $next ) {
					if ( ! isset( $seen[ $next ] ) ) {
						$seen[ $next ] = true;
						$stack[]       = $next;
					}
				}
			}
			sort( $unit, SORT_STRING );
			$units[] = $unit;
		}
		usort( $units, static fn ( array $a, array $b ): int => strcmp( $a[0], $b[0] ) );
		return $units;
	}

	/**
	 * Plugin files in the inventory that a plugin requires; slugs not installed and active are skipped.
	 *
	 * @param array{requires?: string[]} $plugin  One inventory entry.
	 * @param array<string, string[]>    $by_slug Plugin files by slug.
	 * @return string[]
	 */
	private static function required_files( array $plugin, array $by_slug ): array {
		$files = array();
		foreach ( $plugin['requires'] ?? array() as $slug ) {
			$files = array_merge( $files, $by_slug[ $slug ] ?? array() );
		}
		return $files;
	}
}
