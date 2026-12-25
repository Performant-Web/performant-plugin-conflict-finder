<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder;

use Performant\ConflictFinder\Admin\Actions;
use Performant\ConflictFinder\Admin\Banner;
use Performant\ConflictFinder\Admin\Screen;
use Performant\ConflictFinder\Guard\ActionGuard;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		ActionGuard::register();
		Actions::register();
		Banner::register();
		Screen::register();

		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfconflict_loaded' );
	}

	/**
	 * Suggest privacy-policy text for the site's policy page (SPEC §13).
	 */
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'When an administrator runs a plugin conflict test, this site stores a cookie in that administrator\'s browser and a record holding their user ID. Both are removed when the test ends, and after one hour at the latest. Visitors are not affected. Nothing is sent to any other site.', 'performant-plugin-conflict-finder' );
		wp_add_privacy_policy_content( 'Performant Plugin Conflict Finder', wp_kses_post( wpautop( $text ) ) );
	}

	/**
	 * Declare WooCommerce compatibility: order tables (HPOS) and block checkout (SPEC §11).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFCONFLICT_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFCONFLICT_FILE, true );
	}
}
