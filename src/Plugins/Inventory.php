<?php
/**
 * Lists the saved set of active plugins with their headers, in a fixed order.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Plugins;

/**
 * Reads only. It reads the saved set, never the filtered one a test request sees (SPEC §6.1, §6.3): while a
 * test is on, the loader sets $GLOBALS['perfconflict_saved'] before it filters, and that is used instead.
 */
final class Inventory {

	/**
	 * The saved set of active plugins, with headers, keyed by plugin file and sorted by plugin file (strcmp).
	 *
	 * @return array<string, array{name: string, version: string, requires: string[], network: bool, self: bool}>
	 */
	public static function active(): array {
		$saved   = self::saved_set();
		$network = array_keys( $saved['active_sitewide_plugins'] );
		$files   = array_unique( array_merge( array_keys( $saved['active_plugins'] ), $network ) );
		sort( $files, SORT_STRING );

		$plugins = self::all_plugins();
		$ours    = plugin_basename( PERFCONFLICT_FILE );
		$active  = array();
		foreach ( $files as $file ) {
			if ( ! isset( $plugins[ $file ] ) ) {
				continue; // Active in the database but gone from disk.
			}
			$header          = $plugins[ $file ];
			$active[ $file ] = array(
				'name'     => (string) $header['Name'],
				'version'  => (string) $header['Version'],
				'requires' => self::requires( (string) ( $header['RequiresPlugins'] ?? '' ) ),
				'network'  => in_array( $file, $network, true ),
				'self'     => $ours === $file,
			);
		}
		return $active;
	}

	/**
	 * The slug WordPress uses for a plugin file: its folder, or its file name without .php when it is one file.
	 *
	 * @param string $plugin_file E.g. woocommerce/woocommerce.php or hello.php.
	 * @return string
	 */
	public static function slug_of( string $plugin_file ): string {
		$folder = dirname( $plugin_file );
		if ( '.' === $folder ) {
			return basename( $plugin_file, '.php' );
		}
		return $folder;
	}

	/**
	 * The saved set: the loader's copy while a test is on, otherwise the options.
	 *
	 * @return array{active_plugins: array<string, mixed>, active_sitewide_plugins: array<string, mixed>}
	 */
	private static function saved_set(): array {
		$copy = $GLOBALS['perfconflict_saved'] ?? null;
		if ( is_array( $copy ) && array_key_exists( 'active_plugins', $copy ) ) {
			// The loader copies a list when its filter first runs, and on a single site the network list is never read.
			$network = array_key_exists( 'active_sitewide_plugins', $copy ) ? $copy['active_sitewide_plugins'] : ( is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array() );
			return array(
				'active_plugins'          => self::as_set( $copy['active_plugins'] ),
				'active_sitewide_plugins' => self::as_set( $network ),
			);
		}
		return array(
			'active_plugins'          => self::as_set( get_option( 'active_plugins', array() ) ),
			'active_sitewide_plugins' => is_multisite() ? self::as_set( get_site_option( 'active_sitewide_plugins', array() ) ) : array(),
		);
	}

	/**
	 * Turns a stored list (plugin file => value, or a plain list of files) into plugin file => value.
	 *
	 * @param mixed $stored The option value.
	 * @return array<string, mixed>
	 */
	private static function as_set( $stored ): array {
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$set = array();
		foreach ( $stored as $key => $value ) {
			if ( is_int( $key ) ) {
				$set[ (string) $value ] = true; // A plain list, as active_plugins is stored.
			} else {
				$set[ (string) $key ] = $value;
			}
		}
		return $set;
	}

	/**
	 * Every installed plugin's headers, keyed by plugin file.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function all_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return get_plugins();
	}

	/**
	 * The RequiresPlugins header as slugs.
	 *
	 * @param string $header The header's text, e.g. "woocommerce, jetpack".
	 * @return string[]
	 */
	private static function requires( string $header ): array {
		$slugs = array_map( 'trim', explode( ',', $header ) );
		return array_values( array_filter( $slugs, static fn ( string $slug ): bool => '' !== $slug ) );
	}
}
