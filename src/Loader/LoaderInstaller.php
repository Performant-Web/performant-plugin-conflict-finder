<?php
/**
 * Writes the must-use loader whole, removes it, and says whether it is ours and current.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Loader;

use WP_Error;

/**
 * Plain PHP file functions, not WP_Filesystem: that can ask for FTP credentials in a form, and SPEC F1
 * already says what happens when PHP can't write (the text is shown to place by hand).
 * Nothing here reads the request; the caller checks the capability and the nonce.
 */
final class LoaderInstaller {

	public const MISSING = 'missing';
	public const CURRENT = 'current';
	public const STALE   = 'stale';
	public const FOREIGN = 'foreign';

	/**
	 * Whether the loader is missing, current, stale (ours, another version) or foreign (not ours). Writes nothing.
	 *
	 * @return string One of the class constants.
	 */
	public static function status(): string {
		$text = self::read();
		if ( null === $text ) {
			return self::MISSING;
		}
		if ( ! LoaderFile::is_ours( $text ) ) {
			return self::FOREIGN;
		}
		return LoaderFile::version() === LoaderFile::version_in( $text ) ? self::CURRENT : self::STALE;
	}

	/**
	 * Write the loader whole: to a temporary file, then renamed over the path. Used for install and for update.
	 *
	 * @return true|WP_Error perfconflict_foreign_file, or perfconflict_not_writable with path and contents in the data.
	 */
	public static function install() {
		$path = LoaderFile::path();
		$dir  = dirname( $path );

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( self::FOREIGN === self::status() ) {
			return new WP_Error( 'perfconflict_foreign_file', __( 'A file with the loader\'s name is already in the must-use folder, and it is not ours. It was left as it is.', 'performant-plugin-conflict-finder' ), array( 'path' => $path ) );
		}

		$contents = LoaderFile::contents();
		if ( ! wp_is_writable( $dir ) || ! self::write_whole( $path, $contents ) ) {
			return new WP_Error(
				'perfconflict_not_writable',
				__( 'The must-use folder can\'t be written to.', 'performant-plugin-conflict-finder' ),
				array(
					'path'     => $path,
					'contents' => $contents,
				)
			);
		}

		update_option( 'perfconflict_loader_version', LoaderFile::version(), false );
		// Never replaced, so a reinstall keeps running tests valid.
		add_option( 'perfconflict_secret', bin2hex( random_bytes( 32 ) ), '', false );
		return true;
	}

	/**
	 * Delete the loader when it is ours (current or stale). A foreign file is left alone.
	 *
	 * @return bool Whether our file was deleted.
	 */
	public static function remove(): bool {
		$status = self::status();
		if ( self::CURRENT !== $status && self::STALE !== $status ) {
			return false;
		}
		$deleted = wp_delete_file_from_directory( LoaderFile::path(), dirname( LoaderFile::path() ) );
		if ( ! $deleted && file_exists( LoaderFile::path() ) ) {
			return false;
		}
		delete_option( 'perfconflict_loader_version' );
		return true;
	}

	/**
	 * The loader file's text, or null when there is no file.
	 *
	 * @return string|null
	 */
	private static function read(): ?string {
		$path = LoaderFile::path();
		if ( ! is_file( $path ) ) {
			return null;
		}
		$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- WP_Filesystem can ask for FTP credentials; see the class comment.
		return false === $text ? null : $text;
	}

	/**
	 * Write to a temporary file, check the bytes, rename over the path. A failed attempt leaves no temporary file.
	 *
	 * @param string $path     The final path.
	 * @param string $contents The text.
	 * @return bool
	 */
	private static function write_whole( string $path, string $contents ): bool {
		$tmp = $path . '.tmp-' . substr( bin2hex( random_bytes( 4 ) ), 0, 8 );

		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- See the class comment; a failure is reported as an error value.
		$written = @file_put_contents( $tmp, $contents, LOCK_EX );
		if ( strlen( $contents ) === $written && @rename( $tmp, $path ) ) {
			return true;
		}
		if ( file_exists( $tmp ) ) {
			@unlink( $tmp );
		}
		// phpcs:enable
		return false;
	}
}
