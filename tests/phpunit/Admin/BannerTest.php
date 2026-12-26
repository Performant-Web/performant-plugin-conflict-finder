<?php
/**
 * Covers the test banner and the admin-bar exit.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The test fires WordPress's own hooks.

namespace Performant\ConflictFinder\Tests\Admin;

use WP_UnitTestCase;

/**
 * The banner shows only for the tester's own test.
 */
class BannerTest extends WP_UnitTestCase {

	/**
	 * The administrator running the test.
	 *
	 * @var int
	 */
	private int $admin;

	public function set_up() {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		$GLOBALS['perfconflict_saved'] = array(
			'active_plugins'          => array( 'a/a.php', 'b/b.php', 'c/c.php', 'd/d.php', 'e/e.php' ),
			'active_sitewide_plugins' => array(),
		);
	}

	public function tear_down() {
		unset( $GLOBALS['perfconflict_loader_session'], $GLOBALS['perfconflict_saved'] );
		set_current_screen( 'dashboard' );
		parent::tear_down();
	}

	private function session( int $user_id ): void {
		$GLOBALS['perfconflict_loader_session'] = array(
			'user_id'     => $user_id,
			'off'         => array( 'a/a.php', 'b/b.php' ),
			'off_network' => array(),
			'step'        => 2,
			'step_key'    => 'abc123',
		);
	}

	private function new_bar(): \WP_Admin_Bar {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		return new \WP_Admin_Bar();
	}

	private function banner(): string {
		ob_start();
		do_action( 'in_admin_header' );
		return (string) ob_get_clean();
	}

	public function test_banner_shows_counts_buttons_and_nonce(): void {
		$this->session( $this->admin );
		$out = $this->banner();
		$this->assertStringContainsString( 'Testing: 3 of 5 plugins on', $out );
		$this->assertStringContainsString( 'Still broken', $out );
		$this->assertStringContainsString( 'Fixed', $out );
		$this->assertStringContainsString( 'End test', $out );
		$this->assertStringContainsString( 'abc123', $out );
		$this->assertStringContainsString( 'name="_wpnonce"', $out );
		$this->assertStringContainsString( 'value="perfconflict_end"', $out );
	}

	public function test_no_banner_for_another_user(): void {
		$this->session( $this->admin );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->banner() );
	}

	public function test_no_banner_and_no_queries_without_session(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertSame( '', $this->banner() );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_multisite_count_includes_network_plugins(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network-active plugins exist only on multisite; the WP_MULTISITE=1 run covers this case.' );
		}
		$GLOBALS['perfconflict_saved'] = array(
			'active_plugins'          => array( 'a/a.php', 'b/b.php', 'c/c.php' ),
			'active_sitewide_plugins' => array(
				'f/f.php' => 1,
				'g/g.php' => 1,
			),
		);

		$GLOBALS['perfconflict_loader_session'] = array(
			'user_id'     => $this->admin,
			'off'         => array( 'a/a.php' ),
			'off_network' => array( 'f/f.php' ),
			'step'        => 2,
			'step_key'    => 'abc123',
		);
		$this->assertStringContainsString( 'Testing: 3 of 5 plugins on', $this->banner() );
	}

	public function test_exit_node_on_front_end_only(): void {
		$this->session( $this->admin );

		set_current_screen( 'front' );
		$bar = $this->new_bar();
		do_action_ref_array( 'admin_bar_menu', array( &$bar ) );
		$node = $bar->get_node( 'perfconflict-end' );
		$this->assertNotNull( $node );
		$this->assertStringEndsWith( '?perfconflict_end=1', $node->href );

		set_current_screen( 'dashboard' );
		$bar = $this->new_bar();
		do_action_ref_array( 'admin_bar_menu', array( &$bar ) );
		$this->assertNull( $bar->get_node( 'perfconflict-end' ) );
	}
}
