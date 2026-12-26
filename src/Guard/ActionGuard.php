<?php
/**
 * Refuses plugin, theme and core changes during a test (SPEC F3, §6.6).
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Guard;

/**
 * The refusing hooks are added only on the tester's own test request, so other requests pay nothing.
 * Only the automatic-update hold looks at the stored sessions, and core asks that filter only from the
 * wp_maybe_auto_update cron job, which a page view can start through WP-Cron.
 */
final class ActionGuard {

	/**
	 * The eleven capabilities refused during a test, and how WordPress reaches each one.
	 *
	 * Every capability goes through map_meta_cap(), and its `map_meta_cap` filter runs last for all of them,
	 * so the filter sees each name below whichever path core takes.
	 *
	 * Meta, mapped to a primitive inside map_meta_cap(): install_plugins, update_plugins, delete_plugins,
	 * install_themes, update_themes, delete_themes, update_core, activate_plugin, deactivate_plugin, resume_plugin.
	 * Primitive, with no case in map_meta_cap(): switch_themes. It passes through the default case unchanged.
	 *
	 * Never refused: activate_plugins, the primitive that lets a user open the plugins screen.
	 */
	private const REFUSED_CAPS = array(
		'install_plugins',
		'update_plugins',
		'delete_plugins',
		'activate_plugin',
		'deactivate_plugin',
		'resume_plugin',
		'install_themes',
		'update_themes',
		'delete_themes',
		'switch_themes',
		'update_core',
	);

	private const CHANGING_ACTIONS = array(
		'activate',
		'deactivate',
		'activate-selected',
		'deactivate-selected',
		'delete-selected',
		'update-selected',
		'resume',
		'install-plugin',
		'upload-plugin',
		'upgrade-plugin',
		'update-plugin',
		'install-theme',
		'upload-theme',
		'upgrade-theme',
		'update-theme',
		'delete',
		'do-core-upgrade',
		'do-core-reinstall',
		'do-plugin-upgrade',
		'do-theme-upgrade',
	);

	private const SCREENS = array(
		'plugins.php',
		'update.php',
		'update-core.php',
		'themes.php',
		'plugin-install.php',
		'theme-install.php',
	);

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_filter( 'automatic_updater_disabled', array( self::class, 'hold_automatic_updates' ) );

		if ( ! self::is_test_request() ) {
			return;
		}
		add_filter( 'map_meta_cap', array( self::class, 'refuse_caps' ), 10, 2 );
		add_filter( 'upgrader_pre_download', array( self::class, 'refuse_download' ) );
		foreach ( self::SCREENS as $screen ) {
			add_action( 'load-' . $screen, array( self::class, 'guard_screen' ) );
		}
	}

	/**
	 * Whether the loader marked this request as the tester's test.
	 */
	public static function is_test_request(): bool {
		return is_array( $GLOBALS['perfconflict_loader_session'] ?? null );
	}

	/**
	 * Deny the capabilities that change plugins, themes or core. Never the primitive activate_plugins.
	 *
	 * @param string[] $caps The primitive capabilities.
	 * @param string   $cap  The capability asked about.
	 * @return string[]
	 */
	public static function refuse_caps( $caps, $cap ) {
		return in_array( $cap, self::REFUSED_CAPS, true ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Stop an update or install that starts on its own.
	 *
	 * @return \WP_Error
	 */
	public static function refuse_download() {
		return new \WP_Error( 'perfconflict_test_running', self::message() );
	}

	/**
	 * Die with F3's wording when the request asks for a changing action.
	 */
	public static function guard_screen(): void {
		foreach ( array( 'action', 'action2' ) as $key ) {
			$action = isset( $_REQUEST[ $key ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Refusing, not acting.
			if ( in_array( $action, self::CHANGING_ACTIONS, true ) ) {
				$end = esc_url( home_url( '/?perfconflict_end=1' ) );
				wp_die(
					'<p>' . esc_html( self::message() ) . '</p><p><a href="' . $end . '">' . esc_html__( 'End the test', 'performant-plugin-conflict-finder' ) . '</a></p>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
					'',
					array( 'response' => 403 )
				);
			}
		}
	}

	/**
	 * Hold back background updates while any test is live (SPEC §6.6).
	 *
	 * @param mixed $disabled Whether updates are already disabled.
	 * @return mixed
	 */
	public static function hold_automatic_updates( $disabled ) {
		if ( $disabled ) {
			return $disabled;
		}
		$sessions = get_option( 'perfconflict_sessions', array() );
		foreach ( is_array( $sessions ) ? $sessions : array() as $session ) {
			if ( is_array( $session ) && (int) ( $session['expires'] ?? 0 ) > time() ) {
				return true;
			}
		}
		return $disabled;
	}

	/**
	 * The refusal text, F3's wording.
	 */
	private static function message(): string {
		return __( 'End the test first.', 'performant-plugin-conflict-finder' );
	}
}
