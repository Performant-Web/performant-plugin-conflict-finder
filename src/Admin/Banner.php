<?php
/**
 * The test banner on every admin page and the admin-bar exit on the front end.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Admin;

/**
 * Shown only during the tester's own test. It reads the globals the loader already set, so it makes no query (SPEC §10).
 */
final class Banner {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_action( 'in_admin_header', array( self::class, 'render' ) );
		add_action( 'admin_bar_menu', array( self::class, 'add_exit' ), 100 );
	}

	/**
	 * The session of the current user's own test, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function session(): ?array {
		$session = $GLOBALS['perfconflict_loader_session'] ?? null;
		if ( ! is_array( $session ) || ! isset( $session['user_id'] ) || get_current_user_id() !== (int) $session['user_id'] ) {
			return null;
		}
		return $session;
	}

	/**
	 * Count a saved list: a plain list or a set keyed by plugin file.
	 *
	 * @param mixed $value The saved value.
	 */
	private static function count_of( $value ): int {
		return is_array( $value ) ? count( $value ) : 0;
	}

	/**
	 * Print the banner.
	 */
	public static function render(): void {
		$session = self::session();
		if ( null === $session ) {
			return;
		}

		$saved = is_array( $GLOBALS['perfconflict_saved'] ?? null ) ? $GLOBALS['perfconflict_saved'] : array();
		$total = self::count_of( $saved['active_plugins'] ?? null ) + self::count_of( $saved['active_sitewide_plugins'] ?? null );
		$on    = max( 0, $total - self::count_of( $session['off'] ?? null ) - self::count_of( $session['off_network'] ?? null ) );
		$step  = (int) ( $session['step'] ?? 0 );
		$key   = (string) ( $session['step_key'] ?? '' );
		$url   = admin_url( 'admin-post.php' );

		$broken = array(
			'answer'   => 'broken',
			'step_key' => $key,
		);
		$fixed  = array(
			'answer'   => 'fixed',
			'step_key' => $key,
		);
		?>
		<div class="notice notice-warning inline perfconflict-banner" role="region" aria-label="<?php esc_attr_e( 'Conflict test', 'performant-plugin-conflict-finder' ); ?>">
			<p>
				<strong>
					<?php
					/* translators: 1: plugins switched on, 2: all plugins, 3: step number. */
					echo esc_html( sprintf( __( 'Testing: %1$d of %2$d plugins on (step %3$d)', 'performant-plugin-conflict-finder' ), $on, $total, $step ) );
					?>
				</strong>
			</p>
			<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
				<?php
				self::form( $url, 'perfconflict_answer', __( 'Still broken', 'performant-plugin-conflict-finder' ), 'button-primary', $broken, 'perfconflict_answer' );
				self::form( $url, 'perfconflict_answer', __( 'Fixed', 'performant-plugin-conflict-finder' ), 'button-primary', $fixed, 'perfconflict_answer' );
				self::form( $url, 'perfconflict_end', __( 'End test', 'performant-plugin-conflict-finder' ), 'button-secondary', array(), 'perfconflict_end' );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Print one small form with a nonce and one button.
	 *
	 * @param string               $url    The admin-post URL.
	 * @param string               $action The admin-post action.
	 * @param string               $label  Button text.
	 * @param string               $css  Button class.
	 * @param array<string,string> $fields Hidden fields.
	 * @param string               $nonce  The nonce action.
	 */
	private static function form( string $url, string $action, string $label, string $css, array $fields, string $nonce ): void {
		?>
		<form method="post" action="<?php echo esc_url( $url ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php foreach ( $fields as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( $nonce ); ?>
			<button type="submit" class="button <?php echo esc_attr( $css ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Add the exit item to the front end's admin bar.
	 *
	 * @param \WP_Admin_Bar $bar The admin bar.
	 */
	public static function add_exit( \WP_Admin_Bar $bar ): void {
		if ( is_admin() || null === self::session() ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'perfconflict-end',
				'title' => esc_html__( 'Testing: end', 'performant-plugin-conflict-finder' ),
				'href'  => home_url( '/?perfconflict_end=1' ),
			)
		);
	}
}
