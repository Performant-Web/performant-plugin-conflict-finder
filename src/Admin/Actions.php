<?php
/**
 * The admin-post handlers: install the loader, start a test, take an answer, end a test, save the keep-data choice.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Admin;

use Performant\ConflictFinder\Checks\Preflight;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Plugins\Dependencies;
use Performant\ConflictFinder\Plugins\Inventory;
use Performant\ConflictFinder\Report\Note;
use Performant\ConflictFinder\Search\Bisect;
use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * Each handler checks who may act, then the nonce, then does its one job and redirects with a notice code.
 * The plugin list is never taken from the browser: only a choice among the plugins the server lists (SPEC §6.5).
 * Nothing here writes the saved list of active plugins (SPEC §6.1).
 */
final class Actions {

	private const ACTIONS = array( 'install', 'start', 'answer', 'end', 'keep_data' );

	/**
	 * Add the handlers. Never the nopriv hooks: a logged-out request gets nothing.
	 */
	public static function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_perfconflict_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	/**
	 * Whether the current user may run a test: a super administrator on multisite, else activate_plugins.
	 */
	public static function can_test(): bool {
		return is_multisite() ? is_super_admin() : current_user_can( 'activate_plugins' );
	}

	/**
	 * Install or update the loader.
	 */
	public static function handle_install(): void {
		self::authorize( 'install' );
		$result = LoaderInstaller::install();
		$code   = 'installed';
		if ( is_wp_error( $result ) ) {
			$code = 'perfconflict_foreign_file' === $result->get_error_code() ? 'foreign' : 'not_writable';
		}
		self::finish( $code );
	}

	/**
	 * Start a test: the baseline step with every plugin the tester did not keep on switched off.
	 */
	public static function handle_start(): void {
		self::authorize( 'start' );
		Preflight::end_tests_if_stale();
		if ( array() !== Preflight::reasons() ) {
			self::finish( 'not_safe' );
		}

		$inventory = Inventory::active();
		$plan      = Dependencies::plan( $inventory, self::keep_on( $inventory ) );
		$result    = Bisect::next( $plan['units'], array() );

		delete_option( 'perfconflict_last_result' ); // Kept only until the next test starts (SPEC F5).
		if ( 'step' !== $result['type'] ) {
			self::store_result( $result, $inventory );
			self::finish( 'result' );
		}

		// The loader file is network-wide but the secret is per site: a site the loader was not installed from has none yet (SPEC §11).
		add_option( 'perfconflict_secret', bin2hex( random_bytes( 32 ) ), '', false );

		$user_id = get_current_user_id();
		$blog_id = get_current_blog_id();
		$token   = SessionStore::create(
			array_merge(
				array(
					'user_id' => $user_id,
					'blog_id' => $blog_id,
					'kept'    => $plan['kept'],
					'units'   => $plan['units'],
					'answers' => array(),
					'step'    => 0,
					'history' => array(),
				),
				self::off_fields( $result['off'], $inventory )
			)
		);
		$session = SessionStore::get( $token );
		$expires = (int) ( $session['expires'] ?? time() + HOUR_IN_SECONDS );
		Cookie::set( Cookie::issue( $token, $user_id, $blog_id, $expires ), $expires );
		self::finish( 'started' );
	}

	/**
	 * Take the answer to the current step: the next step, or the result, which ends the test.
	 */
	public static function handle_answer(): void {
		self::authorize( 'answer' );
		Preflight::end_tests_if_stale();
		$session = SessionStore::for_user( get_current_user_id() );
		if ( null === $session ) {
			self::finish( 'ended' );
		}

		$answer   = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		$step_key = isset( $_POST['step_key'] ) ? sanitize_text_field( wp_unslash( $_POST['step_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		if ( ! in_array( $answer, array( 'broken', 'fixed' ), true ) || ! hash_equals( (string) $session['step_key'], $step_key ) ) {
			self::finish( 'old_answer' ); // Another tab already answered this step (SPEC §12).
		}

		// phpcs:ignore -- Type hint for PHPStan.
		/** @var list<'broken'|'fixed'> $answers */
		$answers   = array_merge( $session['answers'], array( $answer ) );
		$history   = array_merge(
			$session['history'],
			array(
				array(
					'step'   => (int) $session['step'],
					'off'    => array_merge( $session['off'], $session['off_network'] ),
					'answer' => $answer,
				),
			)
		);
		$inventory = Inventory::active();
		$result    = Bisect::next( $session['units'], $answers );

		if ( 'step' === $result['type'] ) {
			SessionStore::update(
				$session['token'],
				array_merge(
					array(
						'answers'  => $answers,
						'step'     => (int) $session['step'] + 1,
						'step_key' => bin2hex( random_bytes( 8 ) ),
						'history'  => $history,
					),
					self::off_fields( $result['off'], $inventory )
				)
			);
			self::finish( 'started' );
		}

		self::store_result( $result, $inventory );
		self::end_session( $session['token'] );
		self::finish( 'result' );
	}

	/**
	 * End the user's test.
	 */
	public static function handle_end(): void {
		self::authorize( 'end' );
		$session = SessionStore::for_user( get_current_user_id() );
		if ( null !== $session ) {
			SessionStore::delete( $session['token'] );
		}
		Cookie::clear();
		self::finish( 'ended' );
	}

	/**
	 * Save whether uninstall keeps the last result.
	 */
	public static function handle_keep_data(): void {
		self::authorize( 'keep_data' );
		update_option( 'perfconflict_keep_data', isset( $_POST['keep_data'] ) ? 1 : 0, false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		self::finish( 'keep_data_saved' );
	}

	/**
	 * Refuse unless the user may test and the nonce is valid.
	 *
	 * @param string $action The action name without the prefix.
	 */
	private static function authorize( string $action ): void {
		if ( ! self::can_test() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.' ), '', array( 'response' => 403 ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own string.
		}
		check_admin_referer( 'perfconflict_' . $action );
	}

	/**
	 * Redirect to our screen with a notice code, and stop.
	 *
	 * @param string $code The notice code.
	 * @return never
	 */
	private static function finish( string $code ): void {
		wp_safe_redirect( admin_url( 'tools.php?page=performant-plugin-conflict-finder&perfconflict_notice=' . $code ) );
		exit;
	}

	/**
	 * The chosen keep-on files, limited to the active plugins the server lists.
	 *
	 * @param array<string, mixed> $inventory Inventory::active().
	 * @return string[]
	 */
	private static function keep_on( array $inventory ): array {
		$posted = isset( $_POST['keep_on'] ) ? (array) wp_unslash( $_POST['keep_on'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked in authorize(); each value is compared with the server's list.
		$keep   = array();
		foreach ( $posted as $file ) {
			if ( is_string( $file ) && isset( $inventory[ sanitize_text_field( $file ) ] ) ) {
				$keep[] = sanitize_text_field( $file );
			}
		}
		return array_values( array_unique( $keep ) );
	}

	/**
	 * Split the files to switch off into the site's own and the network-active ones.
	 *
	 * @param string[]             $off       Plugin files.
	 * @param array<string, mixed> $inventory Inventory::active().
	 * @return array{off: string[], off_network: string[]}
	 */
	private static function off_fields( array $off, array $inventory ): array {
		$fields = array(
			'off'         => array(),
			'off_network' => array(),
		);
		foreach ( $off as $file ) {
			$fields[ ! empty( $inventory[ $file ]['network'] ) ? 'off_network' : 'off' ][] = $file;
		}
		return $fields;
	}

	/**
	 * Keep the result until the next test starts.
	 *
	 * @param array<string, mixed> $result    A result of Bisect::next().
	 * @param array<string, mixed> $inventory Inventory::active().
	 */
	private static function store_result( array $result, array $inventory ): void {
		update_option( 'perfconflict_last_result', Note::record( $result, $inventory ), false );
	}

	/**
	 * Delete a record and the cookie.
	 *
	 * @param string $token The record's token.
	 */
	private static function end_session( string $token ): void {
		SessionStore::delete( $token );
		Cookie::clear();
	}
}
