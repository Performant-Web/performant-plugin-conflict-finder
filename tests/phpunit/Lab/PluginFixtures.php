<?php
/**
 * The lab: installs, activates and removes the fixture plugins (SPEC §12).
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Lab;

/**
 * Copies fixture plugins from tests/fixtures/plugins into WP_PLUGIN_DIR and cleans up after a test.
 */
class PluginFixtures {

	const PREFIX = 'perfconflict-';

	/**
	 * Options the fixtures read; reset by remove_all().
	 */
	const OPTIONS = array( 'perfconflict_fixture_fatal', 'perfconflict_fixture_writer' );

	/**
	 * Copies each fixture into the plugins folder.
	 *
	 * @param string ...$slugs Fixture slugs, e.g. perfconflict-fixture-marker.
	 * @throws \InvalidArgumentException When a slug has no fixture.
	 */
	public static function install( string ...$slugs ): void {
		foreach ( $slugs as $slug ) {
			$source = dirname( __DIR__, 2 ) . '/fixtures/plugins/' . $slug . '/' . $slug . '.php';
			if ( ! is_readable( $source ) ) {
				throw new \InvalidArgumentException( 'Unknown fixture plugin: ' . $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			self::write( $slug, (string) file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		}
		wp_clean_plugins_cache();
	}

	/**
	 * Writes empty plugins perfconflict-gen-001 to perfconflict-gen-<count>.
	 *
	 * @param int $count How many.
	 * @return string[] Their plugin files, in number order.
	 */
	public static function generate( int $count ): array {
		$files = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$slug = sprintf( 'perfconflict-gen-%03d', $i );
			self::write( $slug, "<?php\n/**\n * Plugin Name: Generated " . sprintf( '%03d', $i ) . "\n * Version: 1.0.0\n */\n" );
			$files[] = $slug . '/' . $slug . '.php';
		}
		wp_clean_plugins_cache();
		return $files;
	}

	/**
	 * Sets the active plugins directly. For test setup only.
	 *
	 * @param string ...$plugin_files Plugin files, e.g. slug/slug.php.
	 */
	public static function activate( string ...$plugin_files ): void {
		update_option( 'active_plugins', array_values( $plugin_files ) );
	}

	/**
	 * Deletes every copied or generated fixture and resets the fixture options.
	 */
	public static function remove_all(): void {
		foreach ( (array) glob( WP_PLUGIN_DIR . '/' . self::PREFIX . '{fixture,gen}-*', GLOB_BRACE ) as $dir ) {
			if ( is_dir( $dir ) ) {
				self::delete_dir( $dir );
			}
		}
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		wp_clean_plugins_cache();
	}

	/**
	 * Writes one single-file plugin into its own folder.
	 *
	 * @param string $slug     Folder and file name.
	 * @param string $contents File text.
	 */
	private static function write( string $slug, string $contents ): void {
		$dir = WP_PLUGIN_DIR . '/' . $slug;
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0755, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test code.
		}
		file_put_contents( $dir . '/' . $slug . '.php', $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test code.
	}

	/**
	 * Deletes a fixture folder (one level of files).
	 *
	 * @param string $dir Folder.
	 */
	private static function delete_dir( string $dir ): void {
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test code.
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test code.
	}
}
