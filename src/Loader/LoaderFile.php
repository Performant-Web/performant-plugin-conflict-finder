<?php
/**
 * The must-use loader's text, path, marker line and version. Writes nothing to disk.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Loader;

/**
 * Builds the loader from loader/loader.php. Only constants and the plugin's own file go into the text,
 * never anything from a request, so the written file is the same for every site that runs this build.
 */
final class LoaderFile {

	/**
	 * The loader's first comment line. Finding it is how we know a file in mu-plugins is ours.
	 */
	private const MARKER = '// Performant Plugin Conflict Finder loader. Remove it only with the plugin\'s own button or by deactivating the plugin.';

	/**
	 * Where the loader template ships, relative to the plugin folder.
	 */
	private const TEMPLATE = '/loader/loader.php';

	/**
	 * The fixed path under mu-plugins. A relocated wp-content still works, because WPMU_PLUGIN_DIR is used.
	 *
	 * @return string
	 */
	public static function path(): string {
		return WPMU_PLUGIN_DIR . '/performant-plugin-conflict-finder-loader.php';
	}

	/**
	 * The line that marks a file as ours.
	 *
	 * @return string
	 */
	public static function marker(): string {
		return self::MARKER;
	}

	/**
	 * A short fingerprint of the template's text, so a release that doesn't change the loader never asks for an update.
	 *
	 * @return string Twelve lowercase hexadecimal characters.
	 */
	public static function version(): string {
		return substr( sha1( self::template() ), 0, 12 );
	}

	/**
	 * The full text of the loader file, ready to write.
	 *
	 * @return string
	 */
	public static function contents(): string {
		return str_replace(
			array( "'__PERFCONFLICT_LOADER_VERSION__'", "'__PERFCONFLICT_PLUGIN_FILE__'" ),
			array(
				self::quote( self::version() ),
				self::quote( plugin_basename( PERFCONFLICT_FILE ) ),
			),
			self::template()
		);
	}

	/**
	 * A PHP single-quoted string literal for a value, so the value can't end the literal early.
	 *
	 * @param string $value The text to quote.
	 * @return string
	 */
	private static function quote( string $value ): string {
		return "'" . addcslashes( $value, "'\\" ) . "'";
	}

	/**
	 * Whether a file's text is our loader.
	 *
	 * @param string $text The file's text.
	 * @return bool
	 */
	public static function is_ours( string $text ): bool {
		return str_contains( $text, self::MARKER );
	}

	/**
	 * The version written in a loader's text.
	 *
	 * @param string $text The file's text.
	 * @return string|null Null when the text has no version line.
	 */
	public static function version_in( string $text ): ?string {
		$found = preg_match( "/define\\( 'PERFCONFLICT_LOADER_VERSION', '([0-9a-f]{12})' \\);/", $text, $matches );
		return 1 === $found ? $matches[1] : null;
	}

	/**
	 * The template as shipped, before placeholders are replaced.
	 *
	 * @return string
	 */
	private static function template(): string {
		return (string) file_get_contents( PERFCONFLICT_DIR . self::TEMPLATE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file shipped with the plugin.
	}
}
