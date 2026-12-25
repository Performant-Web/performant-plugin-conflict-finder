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
use Performant\ConflictFinder\Report\Note;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * WordPress markup only, no JavaScript and no CSS file. Everything echoed is escaped late.
 * While the user's test is on the step view shows; after it, the last result and its Copy note.
 */
final class Screen {

	public const SLUG = 'performant-plugin-conflict-finder';

	/**
	 * Add the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The Copy script, on this page only.
	 *
	 * @param string $hook_suffix The admin page's hook suffix.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( 'tools_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script( 'perfconflict-copy-note', plugins_url( 'assets/js/copy-note.js', PERFCONFLICT_FILE ), array(), PERFCONFLICT_VERSION, true );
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

		$session = SessionStore::for_user( get_current_user_id() );
		if ( null !== $session ) {
			self::step_view( $session );
			echo '</div>';
			return;
		}

		self::result_view();
		self::introduction();
		self::loader_block();
		$reasons = Preflight::reasons();
		self::reasons_list( $reasons );
		self::start_form( $reasons );
		self::keep_data_form();
		echo '</div>';
	}

	/**
	 * The step view: what is off, the links to check, the answers and the steps so far.
	 *
	 * @param array<string, mixed> $session The user's session record.
	 */
	private static function step_view( array $session ): void {
		$inventory = Inventory::active();
		$off       = array_merge( $session['off'], $session['off_network'] );
		$on        = max( 0, count( $inventory ) - count( $off ) );
		/* translators: 1: step number, 2: plugins on, 3: all plugins. */
		echo '<h2>' . esc_html( sprintf( __( 'Step %1$d: %2$d of %3$d plugins on', 'performant-plugin-conflict-finder' ), (int) $session['step'], $on, count( $inventory ) ) ) . '</h2>';
		if ( array() === $off ) {
			echo '<p>' . esc_html__( 'All optional plugins are off.', 'performant-plugin-conflict-finder' ) . '</p>';
		} else {
			$names = array_map( static fn ( string $file ): string => self::plugin_label( $file, $inventory ), $off );
			echo '<p>' . esc_html__( 'Switched off in this step:', 'performant-plugin-conflict-finder' ) . ' ' . esc_html( implode( ', ', $names ) ) . '</p>';
		}
		echo '<p>' . esc_html__( 'Check whether the problem is still there:', 'performant-plugin-conflict-finder' ) . ' ';
		echo '<a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the site', 'performant-plugin-conflict-finder' ) . '</a> | ';
		echo '<a href="' . esc_url( admin_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the dashboard', 'performant-plugin-conflict-finder' ) . '</a></p>';

		foreach ( array(
			'broken' => __( 'Still broken', 'performant-plugin-conflict-finder' ),
			'fixed'  => __( 'Fixed', 'performant-plugin-conflict-finder' ),
		) as $answer => $label ) {
			self::form_open( 'answer', 'display:inline-block;margin-right:8px;' );
			echo '<input type="hidden" name="answer" value="' . esc_attr( $answer ) . '"><input type="hidden" name="step_key" value="' . esc_attr( (string) $session['step_key'] ) . '">';
			submit_button( $label, 'broken' === $answer ? 'primary' : 'secondary', 'perfconflict-answer-' . $answer, false );
			echo '</form>';
		}
		self::form_open( 'end', 'display:inline-block;' );
		submit_button( __( 'End test', 'performant-plugin-conflict-finder' ), 'secondary', 'perfconflict-end', false );
		echo '</form>';
		self::steps_table( $session['history'], $inventory );
	}

	/**
	 * The last result, when there is one.
	 */
	private static function result_view(): void {
		$record = get_option( 'perfconflict_last_result' );
		if ( ! is_array( $record ) || ! isset( $record['type'] ) ) {
			return;
		}
		$names = is_array( $record['names'] ?? null ) ? $record['names'] : array();
		echo '<h2>' . esc_html__( 'Last result', 'performant-plugin-conflict-finder' ) . '</h2>';
		echo '<p><strong>' . esc_html( Note::summary( $record ) ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Nothing on the site was changed.', 'performant-plugin-conflict-finder' ) . '</p>';

		if ( 'fatal' === $record['type'] ) {
			/* translators: 1: file relative to wp-content, 2: plugin folder. */
			echo '<p>' . esc_html( sprintf( __( 'A fatal error ended the test. File: %1$s. Plugin: %2$s.', 'performant-plugin-conflict-finder' ), (string) ( $record['file'] ?? '' ), (string) ( $record['plugin'] ?? '' ) ) ) . '</p>';
		}
		if ( 'culprit' === $record['type'] && ! empty( $record['plugins'][0]['file'] ) ) {
			echo '<p><a href="' . esc_url( self_admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'performant-plugin-conflict-finder' ) . '</a>';
			$uri = self::plugin_uri( (string) $record['plugins'][0]['file'] );
			if ( '' !== $uri ) {
				echo ' | <a href="' . esc_url( $uri ) . '" target="_blank" rel="noopener">' . esc_html__( 'Plugin\'s site', 'performant-plugin-conflict-finder' ) . '</a>';
			}
			echo '</p>';
		}
		self::steps_table( is_array( $record['history'] ?? null ) ? $record['history'] : array(), array(), $names );

		echo '<p><label for="perfconflict-note"><strong>' . esc_html__( 'Plain-text note for a support request', 'performant-plugin-conflict-finder' ) . '</strong></label><br>';
		echo '<textarea id="perfconflict-note" readonly rows="10" class="large-text code">' . esc_textarea( Note::text( $record, Note::environment() ) ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfconflict-copy" data-target="perfconflict-note" hidden>' . esc_html__( 'Copy', 'performant-plugin-conflict-finder' ) . '</button> ';
		echo '<span id="perfconflict-copied" aria-live="polite"></span></p>';
	}

	/**
	 * The steps so far, ascending by step.
	 *
	 * @param array<int, array<string, mixed>>    $history   History entries.
	 * @param array<string, mixed>                $inventory Inventory::active(), for names.
	 * @param array<string, array<string, mixed>> $names     A record's names, when there is no inventory.
	 */
	private static function steps_table( array $history, array $inventory, array $names = array() ): void {
		if ( array() === $history ) {
			return;
		}
		usort( $history, static fn ( array $a, array $b ): int => $a['step'] <=> $b['step'] );
		echo '<table class="widefat striped" style="max-width:800px;margin:1em 0;"><thead><tr><th>' . esc_html__( 'Step', 'performant-plugin-conflict-finder' ) . '</th><th>' . esc_html__( 'Switched off', 'performant-plugin-conflict-finder' ) . '</th><th>' . esc_html__( 'Answer', 'performant-plugin-conflict-finder' ) . '</th></tr></thead><tbody>';
		foreach ( $history as $entry ) {
			$labels = array_map(
				static fn ( string $file ): string => isset( $names[ $file ] ) ? trim( $names[ $file ]['name'] . ' ' . $names[ $file ]['version'] ) : self::plugin_label( $file, $inventory ),
				$entry['off']
			);
			$answer = 'fixed' === $entry['answer'] ? __( 'Fixed', 'performant-plugin-conflict-finder' ) : __( 'Still broken', 'performant-plugin-conflict-finder' );
			echo '<tr><td>' . (int) $entry['step'] . '</td><td>' . esc_html( implode( ', ', $labels ) ) . '</td><td>' . esc_html( $answer ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * "Name version" for an active plugin; the folder name when the plugin is gone.
	 *
	 * @param string               $file      Plugin file.
	 * @param array<string, mixed> $inventory Inventory::active().
	 */
	private static function plugin_label( string $file, array $inventory ): string {
		return isset( $inventory[ $file ] ) ? trim( $inventory[ $file ]['name'] . ' ' . $inventory[ $file ]['version'] ) : Inventory::slug_of( $file );
	}

	/**
	 * The plugin's Plugin URI header when it is an http or https URL, else an empty string.
	 *
	 * @param string $file Plugin file.
	 */
	private static function plugin_uri( string $file ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$uri = (string) ( get_plugins()[ $file ]['PluginURI'] ?? '' );
		return in_array( wp_parse_url( $uri, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ? $uri : '';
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
	 * @param string $style  Optional inline style for the form.
	 */
	private static function form_open( string $action, string $style = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'perfconflict_' . $action ) . '">';
		wp_nonce_field( 'perfconflict_' . $action, '_wpnonce', false );
	}
}
