<?php
/**
 * The Tools → Conflict Finder page, first part: status, loader, safety reasons, keep-on list and Start.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Admin;

use Performant\ConflictFinder\Checks\Preflight;
use Performant\ConflictFinder\Loader\LoaderFile;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Plugins\Dependencies;
use Performant\ConflictFinder\Plugins\Inventory;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * WordPress markup only, no JavaScript and no CSS file. Everything echoed is escaped late.
 * While the user's test is on, only the header and "End test" show; the step view is the next part.
 */
final class Screen {

	public const SLUG = 'performant-plugin-conflict-finder';

	/**
	 * Add the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
	}

	/**
	 * Add the Tools submenu: for a super administrator when network-active on multisite, else for activate_plugins.
	 */
	public static function add_menu(): void {
		if ( is_multisite() && ! ( is_super_admin() && is_plugin_active_for_network( plugin_basename( PERFCONFLICT_FILE ) ) ) ) {
			return;
		}
		$hook = add_management_page(
			__( 'Conflict Finder', 'performant-plugin-conflict-finder' ),
			__( 'Conflict Finder', 'performant-plugin-conflict-finder' ),
			'activate_plugins',
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'on_load' ) );
		}
	}

	/**
	 * Tidy up before the page shows: expired records, and tests the loader no longer matches.
	 */
	public static function on_load(): void {
		SessionStore::purge_expired();
		Preflight::end_tests_if_stale();
	}

	/**
	 * Print the page.
	 */
	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Conflict Finder', 'performant-plugin-conflict-finder' ) . '</h1>';
		echo '<p><strong>' . esc_html( Preflight::header( get_current_user_id() ) ) . '</strong></p>';
		self::notice();

		if ( null !== SessionStore::for_user( get_current_user_id() ) ) {
			self::form_open( 'end' );
			submit_button( __( 'End test', 'performant-plugin-conflict-finder' ), 'secondary' );
			echo '</form></div>';
			return;
		}

		self::introduction();
		self::loader_block();
		$reasons = Preflight::reasons();
		self::reasons_list( $reasons );
		self::start_form( $reasons );
		self::keep_data_form();
		echo '</div>';
	}

	/**
	 * The notice for the perfconflict_notice code. Unknown codes show nothing.
	 */
	private static function notice(): void {
		$code = isset( $_GET['perfconflict_notice'] ) ? sanitize_key( wp_unslash( $_GET['perfconflict_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks a fixed message; nothing is changed.
		$path = LoaderFile::path();
		$text = array(
			/* translators: %s: file path. */
			'installed'       => sprintf( __( 'The loader is installed at %s.', 'performant-plugin-conflict-finder' ), $path ),
			'foreign'         => __( 'A file with the loader\'s name is already in the must-use folder, and it is not ours. It was left as it is.', 'performant-plugin-conflict-finder' ),
			'not_writable'    => __( 'The must-use folder can\'t be written to.', 'performant-plugin-conflict-finder' ),
			'not_safe'        => __( 'The test was not started: it is not safe to test yet.', 'performant-plugin-conflict-finder' ),
			'ended'           => __( 'The test has ended. Nothing on the site was changed.', 'performant-plugin-conflict-finder' ),
			'old_answer'      => __( 'That answer was for an earlier step, so it was not used.', 'performant-plugin-conflict-finder' ),
			'keep_data_saved' => __( 'Saved.', 'performant-plugin-conflict-finder' ),
		);
		if ( ! isset( $text[ $code ] ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html( $text[ $code ] ) . '</p>';
		if ( 'not_writable' === $code ) {
			echo '<p><textarea readonly rows="8" class="large-text code">' . esc_textarea( LoaderFile::contents() ) . '</textarea></p>';
			/* translators: %s: file path. */
			echo '<p>' . esc_html( sprintf( __( 'Save this as %s to install it by hand.', 'performant-plugin-conflict-finder' ), $path ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * What the plugin does and what to know first.
	 */
	private static function introduction(): void {
		/* translators: %s: file path. */
		$file = __( 'To do this, the plugin places one small file in the must-use plugins folder (%s). It is written only when you press the button below and removed when you deactivate this plugin.', 'performant-plugin-conflict-finder' );
		echo '<p>' . esc_html__( 'Find which plugin causes a problem by switching plugins off in halves, for your own session only. Visitors and other users see the normal site, and nothing is saved.', 'performant-plugin-conflict-finder' ) . '</p>';
		echo '<p>' . esc_html( sprintf( $file, LoaderFile::path() ) ) . '</p>';
		echo '<p>' . esc_html__( 'Some security plugins report a new file in that folder; this one is ours.', 'performant-plugin-conflict-finder' ) . '</p>';
		echo '<p>' . esc_html__( 'A CDN that ignores \'no-store\' may still serve you a cached page during a test.', 'performant-plugin-conflict-finder' ) . '</p>';
	}

	/**
	 * The loader's path and the button to install or update it.
	 */
	private static function loader_block(): void {
		$status = LoaderInstaller::status();
		echo '<h2>' . esc_html__( 'The loader', 'performant-plugin-conflict-finder' ) . '</h2>';
		echo '<p><code>' . esc_html( LoaderFile::path() ) . '</code></p>';
		if ( LoaderInstaller::FOREIGN === $status ) {
			echo '<p>' . esc_html__( 'A file with the loader\'s name is already in the must-use folder, and it is not ours. It was left as it is.', 'performant-plugin-conflict-finder' ) . '</p>';
		}
		if ( LoaderInstaller::MISSING === $status || LoaderInstaller::STALE === $status ) {
			self::form_open( 'install' );
			if ( LoaderInstaller::STALE === $status ) {
				echo '<p>' . esc_html__( 'The loader is out of date.', 'performant-plugin-conflict-finder' ) . '</p>';
			}
			$label = LoaderInstaller::STALE === $status ? __( 'Update the loader', 'performant-plugin-conflict-finder' ) : __( 'Install the loader', 'performant-plugin-conflict-finder' );
			submit_button( $label, 'secondary' );
			echo '</form>';
		}
	}

	/**
	 * The reasons a test may not start, each with its link.
	 *
	 * @param list<array{code: string, message: string, link: ?string}> $reasons Preflight::reasons().
	 */
	private static function reasons_list( array $reasons ): void {
		if ( array() === $reasons ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Before you start', 'performant-plugin-conflict-finder' ) . '</h2><ul class="ul-disc">';
		foreach ( $reasons as $reason ) {
			echo '<li>' . esc_html( $reason['message'] );
			if ( $reason['link'] ) {
				echo ' <a href="' . esc_url( $reason['link'] ) . '">' . esc_html__( 'Go to Updates', 'performant-plugin-conflict-finder' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The keep-on checkboxes and the Start button, in one form.
	 *
	 * @param list<array{code: string, message: string, link: ?string}> $reasons Preflight::reasons().
	 */
	private static function start_form( array $reasons ): void {
		$inventory = Inventory::active();
		$units     = Dependencies::plan( $inventory, array() )['units'];

		self::form_open( 'start' );
		echo '<h2>' . esc_html__( 'Keep on during the test', 'performant-plugin-conflict-finder' ) . '</h2>';
		foreach ( $units as $unit ) {
			echo '<p>';
			if ( count( $unit ) > 1 ) {
				echo '<em>' . esc_html__( 'These move together:', 'performant-plugin-conflict-finder' ) . '</em><br>';
			}
			foreach ( $unit as $file ) {
				$plugin = $inventory[ $file ];
				$label  = trim( $plugin['name'] . ' ' . $plugin['version'] ) . ( $plugin['network'] ? ' ' . __( '(network)', 'performant-plugin-conflict-finder' ) : '' );
				echo '<label><input type="checkbox" name="keep_on[]" value="' . esc_attr( $file ) . '"> ' . esc_html( $label ) . '</label><br>';
			}
			echo '</p>';
		}
		echo '<h2>' . esc_html__( 'Start the test', 'performant-plugin-conflict-finder' ) . '</h2>';
		submit_button( __( 'Start the test', 'performant-plugin-conflict-finder' ), 'primary', 'submit', false, array() === $reasons ? array() : array( 'disabled' => 'disabled' ) );
		if ( array() !== $reasons ) {
			echo ' <span>' . esc_html( $reasons[0]['message'] ) . '</span>';
		}
		echo '</form>';
	}

	/**
	 * The keep-the-last-result checkbox.
	 */
	private static function keep_data_form(): void {
		self::form_open( 'keep_data' );
		echo '<p><label><input type="checkbox" name="keep_data" value="1"' . checked( (bool) get_option( 'perfconflict_keep_data' ), true, false ) . '> ' . esc_html__( 'Keep the last result when the plugin is deleted', 'performant-plugin-conflict-finder' ) . '</label></p>';
		submit_button( __( 'Save', 'performant-plugin-conflict-finder' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Open a form that posts one of our admin-post actions, with its nonce.
	 *
	 * @param string $action The action name without the prefix.
	 */
	private static function form_open( string $action ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'perfconflict_' . $action ) . '">';
		wp_nonce_field( 'perfconflict_' . $action );
	}
}
