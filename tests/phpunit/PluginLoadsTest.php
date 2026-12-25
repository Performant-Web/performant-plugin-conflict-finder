<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests;

use Performant\ConflictFinder\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFCONFLICT_VERSION' ) );
		$this->assertTrue( defined( 'PERFCONFLICT_FILE' ) );
		$this->assertTrue( defined( 'PERFCONFLICT_DIR' ) );
		$this->assertFileExists( PERFCONFLICT_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFCONFLICT_FILE, false, false );
		$this->assertSame( $data['Version'], PERFCONFLICT_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFCONFLICT_VERSION . "\n", (string) file_get_contents( PERFCONFLICT_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfconflict_loaded' ) );
	}

	public function test_privacy_policy_text_mentions_the_cookie() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		set_current_screen( 'dashboard' );
		// Core's own admin_init callbacks call wordpress.org; run only ours.
		remove_all_actions( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A core hook.
		add_action( 'admin_init', array( Plugin::class, 'add_privacy_policy_content' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A core hook.
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A core hook.
		$found = '';
		foreach ( \WP_Privacy_Policy_Content::get_suggested_policy_text() as $entry ) {
			if ( 'Performant Plugin Conflict Finder' === $entry['plugin_name'] ) {
				$found = $entry['policy_text'];
			}
		}
		$this->assertStringContainsString( 'cookie', $found );
	}

	public function test_woocommerce_compatibility_callback_is_registered() {
		$this->assertNotFalse( has_action( 'before_woocommerce_init', array( Plugin::class, 'declare_woocommerce_compatibility' ) ) );
	}
}
