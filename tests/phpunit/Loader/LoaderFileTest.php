<?php
/**
 * Covers the loader file's text, path, marker and version, and the orphan guard in the template.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Loader;

use Performant\ConflictFinder\Loader\LoaderFile;
use WP_UnitTestCase;

/**
 * LoaderFile builds the must-use loader's text; the orphan test runs the built text as the file would.
 */
class LoaderFileTest extends WP_UnitTestCase {

	public function test_path_is_in_mu_plugins() {
		$path = LoaderFile::path();
		$this->assertStringStartsWith( WPMU_PLUGIN_DIR, $path );
		$this->assertStringEndsWith( '/performant-plugin-conflict-finder-loader.php', $path );
	}

	public function test_contents_carry_the_marker_and_no_placeholders() {
		$contents = LoaderFile::contents();
		$this->assertStringContainsString( LoaderFile::marker(), $contents );
		$this->assertStringNotContainsString( '__PERFCONFLICT_', $contents );
	}

	public function test_is_ours_recognises_the_marker() {
		$this->assertTrue( LoaderFile::is_ours( LoaderFile::contents() ) );
		$this->assertFalse( LoaderFile::is_ours( "<?php\n// Some other mu-plugin.\n" ) );
	}

	public function test_version_is_twelve_hex_characters_and_is_written_into_the_contents() {
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{12}$/', LoaderFile::version() );
		$this->assertSame( LoaderFile::version(), LoaderFile::version_in( LoaderFile::contents() ) );
	}

	public function test_version_in_returns_null_without_a_version() {
		$this->assertNull( LoaderFile::version_in( "<?php\n// No version here.\n" ) );
	}

	public function test_contents_parse_as_php() {
		$this->assertNotEmpty( token_get_all( LoaderFile::contents(), TOKEN_PARSE ) );
	}

	/**
	 * Run in a separate process: the built file is included, and it must not define anything there.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_orphaned_loader_removes_itself_and_defines_nothing() {
		$plugin_file = plugin_basename( PERFCONFLICT_FILE );
		// The plugin folder is gone: point the loader at a plugin that is not installed.
		$code = str_replace( $plugin_file, 'no-such-plugin/no-such-plugin.php', LoaderFile::contents() );

		$path = tempnam( sys_get_temp_dir(), 'perfconflict-loader' );
		file_put_contents( $path, $code ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file in the test.

		include $path;

		$this->assertFileDoesNotExist( $path );
		$this->assertFalse( defined( 'PERFCONFLICT_LOADER_VERSION' ) );
	}
}
