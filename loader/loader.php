<?php
/**
 * Performant Plugin Conflict Finder: loader (a must-use file).
 *
 * This file was written by the Performant Plugin Conflict Finder plugin so that it can switch plugins off for one
 * person's test, before any other plugin loads. Visitors never see the change. It is removed when the plugin is
 * deactivated, when the test is run from the plugin's own screen, or when the plugin's folder is gone (below).
 * Nothing in this file is used by the plugin's other code, and the plugin does not need this file to run.
 *
 * @package Performant\ConflictFinder
 */

// Performant Plugin Conflict Finder loader. Remove it only with the plugin's own button or by deactivating the plugin.

defined( 'ABSPATH' ) || exit;

// The plugin was deleted but this file stayed behind. Remove the file and do nothing else.
if ( ! file_exists( WP_PLUGIN_DIR . '/' . '__PERFCONFLICT_PLUGIN_FILE__' ) ) {
	// Silenced: a failed delete must not add a notice to every page. The file is left for the next request to try again.
	@unlink( __FILE__ ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
	return;
}

define( 'PERFCONFLICT_LOADER_VERSION', '__PERFCONFLICT_LOADER_VERSION__' );

// Everything below is plain functions: nothing from the plugin's own classes is used (SPEC §9, component 3).

if ( ! function_exists( 'perfconflict_loader_cookie_name' ) ) {
	/**
	 * The test cookie's name; the same as Cookie::name() in the plugin.
	 *
	 * @return string
	 */
	function perfconflict_loader_cookie_name() {
		// WordPress defines the cookie constants after must-use plugins load; define them now, the same way (each is guarded).
		if ( ! defined( 'COOKIEHASH' ) || ! defined( 'LOGGED_IN_COOKIE' ) ) {
			if ( is_multisite() && function_exists( 'ms_cookie_constants' ) ) {
				ms_cookie_constants();
			}
			wp_cookie_constants();
		}
		return 'perfconflict_' . COOKIEHASH;
	}
}

if ( ! function_exists( 'perfconflict_loader_clear_cookie' ) ) {
	/**
	 * Expire the test cookie in the browser and forget it for the rest of this request.
	 */
	function perfconflict_loader_clear_cookie() {
		if ( ! headers_sent() ) {
			$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			setcookie(
				perfconflict_loader_cookie_name(),
				'',
				array(
					'expires'  => time() - YEAR_IN_SECONDS,
					'path'     => is_string( $path ) && '' !== $path ? $path : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		unset( $_COOKIE[ perfconflict_loader_cookie_name() ] );
	}
}

if ( ! function_exists( 'perfconflict_loader_parse' ) ) {
	/**
	 * Split the cookie into its fields: <token>.<user id>.<blog id>.<expires>.<mac>. Same format as Cookie::verify().
	 *
	 * @param mixed $value The raw cookie value.
	 * @return array|null Null when the format is wrong.
	 */
	function perfconflict_loader_parse( $value ) {
		$parts = is_string( $value ) ? explode( '.', $value ) : array();
		if ( 5 !== count( $parts ) || ! preg_match( '/^[0-9a-f]{32}$/', $parts[0] ) ) {
			return null;
		}
		// Canonical only, the same as Cookie::verify(): "07" is refused by both, so the two never disagree.
		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/', $parts[1] ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $parts[2] ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $parts[3] ) ) {
			return null;
		}
		return array(
			'token'   => $parts[0],
			'user_id' => (int) $parts[1],
			'blog_id' => (int) $parts[2],
			'expires' => (int) $parts[3],
			'mac'     => $parts[4],
		);
	}
}

if ( ! function_exists( 'perfconflict_loader_read' ) ) {
	/**
	 * The one query of a test request: the secret and the session records, read from the table itself so a stale
	 * object cache can't hand back a test that has ended (SPEC §10).
	 *
	 * @return array{0: string, 1: array} The secret and the records.
	 */
	function perfconflict_loader_read() {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ( %s, %s )", 'perfconflict_secret', 'perfconflict_sessions' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			OBJECT_K
		);
		$secret   = isset( $rows['perfconflict_secret'] ) ? maybe_unserialize( $rows['perfconflict_secret']->option_value ) : '';
		$sessions = isset( $rows['perfconflict_sessions'] ) ? maybe_unserialize( $rows['perfconflict_sessions']->option_value ) : array();
		return array( is_string( $secret ) ? $secret : '', is_array( $sessions ) ? $sessions : array() );
	}
}

if ( ! function_exists( 'perfconflict_loader_end' ) ) {
	/**
	 * End this person's test: drop the record and the cookie. The one write the loader makes (SPEC §6.2).
	 */
	function perfconflict_loader_end() {
		$session = isset( $GLOBALS['perfconflict_loader_session'] ) ? $GLOBALS['perfconflict_loader_session'] : null;
		if ( ! is_array( $session ) ) {
			return;
		}
		// The filters check this, so from here on the request sees the saved set.
		$GLOBALS['perfconflict_loader_session'] = null;

		$sessions = get_option( 'perfconflict_sessions', array() );
		if ( is_array( $sessions ) && isset( $sessions[ $session['token'] ] ) ) {
			unset( $sessions[ $session['token'] ] );
			update_option( 'perfconflict_sessions', $sessions, false );
		}
		perfconflict_loader_clear_cookie();
	}
}

if ( ! function_exists( 'perfconflict_loader_filter_plugins' ) ) {
	/**
	 * Drop the plugins switched off for this test from the list WordPress reads. Nothing is written.
	 *
	 * @param mixed $value The saved list.
	 * @return mixed
	 */
	function perfconflict_loader_filter_plugins( $value ) {
		$session = isset( $GLOBALS['perfconflict_loader_session'] ) ? $GLOBALS['perfconflict_loader_session'] : null;
		if ( ! is_array( $session ) || ! is_array( $value ) ) {
			return $value;
		}
		$GLOBALS['perfconflict_saved']['active_plugins'] = $value;
		return array_values( array_diff( $value, (array) $session['off'] ) );
	}
}

if ( ! function_exists( 'perfconflict_loader_filter_network' ) ) {
	/**
	 * Drop the network-active plugins switched off for this test.
	 *
	 * @param mixed $value The saved network-active plugins, keyed by plugin file.
	 * @return mixed
	 */
	function perfconflict_loader_filter_network( $value ) {
		$session = isset( $GLOBALS['perfconflict_loader_session'] ) ? $GLOBALS['perfconflict_loader_session'] : null;
		if ( ! is_array( $session ) || ! is_array( $value ) ) {
			return $value;
		}
		$GLOBALS['perfconflict_saved']['active_sitewide_plugins'] = $value;
		return array_diff_key( $value, array_flip( (array) $session['off_network'] ) );
	}
}

if ( ! function_exists( 'perfconflict_loader_keep_old' ) ) {
	/**
	 * Hand back the old value, so WordPress sees "no change" and skips the write (SPEC §6.1, §6.2).
	 *
	 * @param mixed $value     The value a plugin wants to save.
	 * @param mixed $old_value The value that is saved now.
	 * @return mixed
	 */
	function perfconflict_loader_keep_old( $value, $old_value = null ) {
		return isset( $GLOBALS['perfconflict_loader_session'] ) && is_array( $GLOBALS['perfconflict_loader_session'] ) ? $old_value : $value;
	}
}

if ( ! function_exists( 'perfconflict_loader_nocache_headers' ) ) {
	/**
	 * Add no-store to the headers WordPress sends, so no cache keeps a page of the test (SPEC F2).
	 *
	 * @param mixed $headers The headers.
	 * @return mixed
	 */
	function perfconflict_loader_nocache_headers( $headers ) {
		if ( is_array( $headers ) && isset( $GLOBALS['perfconflict_loader_session'] ) && is_array( $GLOBALS['perfconflict_loader_session'] ) ) {
			$headers['Cache-Control'] = 'no-cache, must-revalidate, max-age=0, no-store, private';
		}
		return $headers;
	}
}

if ( ! function_exists( 'perfconflict_loader_send_headers' ) ) {
	/**
	 * Front-end pages get the no-cache headers; admin pages already send them.
	 */
	function perfconflict_loader_send_headers() {
		if ( ! is_admin() && isset( $GLOBALS['perfconflict_loader_session'] ) && is_array( $GLOBALS['perfconflict_loader_session'] ) ) {
			nocache_headers();
		}
	}
}

if ( ! function_exists( 'perfconflict_loader_redirect' ) ) {
	/**
	 * Redirect and stop. When a filter on wp_redirect cancels the redirect, nothing stops (so tests can run it).
	 *
	 * @param string $url Where to go.
	 */
	function perfconflict_loader_redirect( $url ) {
		if ( wp_safe_redirect( $url ) ) {
			exit;
		}
	}
}

if ( ! function_exists( 'perfconflict_loader_check_user' ) ) {
	/**
	 * Someone other than the tester is signed in on this request: end the test and reload the page on the saved set (SPEC §13).
	 */
	function perfconflict_loader_check_user() {
		$session = isset( $GLOBALS['perfconflict_loader_session'] ) ? $GLOBALS['perfconflict_loader_session'] : null;
		if ( ! is_array( $session ) || get_current_user_id() === (int) $session['user_id'] ) {
			return;
		}
		perfconflict_loader_end();
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) && '' !== $uri ) {
			// REQUEST_URI already holds the install's subfolder, so only the scheme and host come from home_url().
			// Using home_url( $uri ) would double the subfolder (/blog/blog/page/).
			$home = wp_parse_url( home_url( '/' ) );
			if ( is_array( $home ) && isset( $home['scheme'], $home['host'] ) ) {
				$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
				perfconflict_loader_redirect( $origin . $uri );
			}
		}
	}
}

if ( ! function_exists( 'perfconflict_loader_end_redirect' ) ) {
	/**
	 * After the end-test URL: go to the plugin's screen.
	 */
	function perfconflict_loader_end_redirect() {
		perfconflict_loader_redirect( admin_url( 'tools.php?page=performant-plugin-conflict-finder' ) );
	}
}

if ( ! function_exists( 'perfconflict_loader_shutdown' ) ) {
	/**
	 * A fatal error during a test ends it and saves what happened (SPEC F4).
	 *
	 * @param array|null $error The error; defaults to error_get_last().
	 */
	function perfconflict_loader_shutdown( $error = null ) {
		$error   = null === $error ? error_get_last() : $error;
		$session = isset( $GLOBALS['perfconflict_loader_session'] ) ? $GLOBALS['perfconflict_loader_session'] : null;
		$fatal   = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );
		if ( ! is_array( $session ) || ! is_array( $error ) || ! in_array( $error['type'], $fatal, true ) ) {
			return;
		}
		perfconflict_loader_end();

		$file    = wp_normalize_path( $error['file'] );
		$content = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$plugins = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		$plugin  = null;
		if ( 0 === strpos( $file, $plugins ) ) {
			$plugin = explode( '/', substr( $file, strlen( $plugins ) ) )[0];
		}
		update_option(
			'perfconflict_last_result',
			array(
				'type'    => 'fatal',
				'file'    => 0 === strpos( $file, $content ) ? substr( $file, strlen( $content ) ) : basename( $file ),
				'plugin'  => $plugin,
				'time'    => time(),
				'history' => (array) $session['history'],
			),
			false
		);
	}
}

if ( ! function_exists( 'perfconflict_loader_find_session' ) ) {
	/**
	 * The live record of this request's cookie, or null. A bad cookie is cleared; one for another site is left alone.
	 *
	 * @return array|null
	 */
	function perfconflict_loader_find_session() {
		$cookie = perfconflict_loader_parse( $_COOKIE[ perfconflict_loader_cookie_name() ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Set by the caller's isset(); checked by format and signature below.
		if ( is_array( $cookie ) && get_current_blog_id() !== $cookie['blog_id'] ) {
			return null;
		}

		$session = null;
		if ( is_array( $cookie ) ) {
			list( $secret, $sessions ) = perfconflict_loader_read();
			$mac     = '' === $secret ? '' : hash_hmac( 'sha256', implode( '.', array( $cookie['token'], $cookie['user_id'], $cookie['blog_id'], $cookie['expires'] ) ), $secret );
			$record  = isset( $sessions[ $cookie['token'] ] ) && is_array( $sessions[ $cookie['token'] ] ) ? $sessions[ $cookie['token'] ] : null;
			$valid   = '' !== $mac && hash_equals( $mac, $cookie['mac'] ) && $cookie['expires'] > time();
			$session = $valid && $record && (int) $record['expires'] > time() && (int) $record['user_id'] === $cookie['user_id'] ? $record : null;
		}
		if ( null === $session ) {
			perfconflict_loader_clear_cookie();
		}
		return $session;
	}
}

if ( ! function_exists( 'perfconflict_loader_boot' ) ) {
	/**
	 * Without the cookie: one isset and nothing else (SPEC §10). With it: verify, then filter.
	 */
	function perfconflict_loader_boot() {
		// No test cookie, or no sign-in cookie: this request is not a test (SPEC §6.3, §15.6).
		if ( ! isset( $_COOKIE[ perfconflict_loader_cookie_name() ], $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			return;
		}
		$session = perfconflict_loader_find_session();
		if ( null === $session ) {
			return;
		}
		$GLOBALS['perfconflict_loader_session'] = $session;

		if ( isset( $_GET['perfconflict_end'] ) && '1' === $_GET['perfconflict_end'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only ends the tester's own test; nothing else changes.
			perfconflict_loader_end();
			add_action( 'init', 'perfconflict_loader_end_redirect' );
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant caching plugins read.
		}
		add_filter( 'option_active_plugins', 'perfconflict_loader_filter_plugins' );
		add_filter( 'site_option_active_sitewide_plugins', 'perfconflict_loader_filter_network' );
		foreach ( array( 'active_plugins', 'template', 'stylesheet' ) as $option ) {
			add_filter( 'pre_update_option_' . $option, 'perfconflict_loader_keep_old', 10, 2 );
		}
		add_filter( 'pre_update_site_option_active_sitewide_plugins', 'perfconflict_loader_keep_old', 10, 2 );
		add_filter( 'nocache_headers', 'perfconflict_loader_nocache_headers' );
		add_action( 'send_headers', 'perfconflict_loader_send_headers' );
		add_action( 'init', 'perfconflict_loader_check_user', PHP_INT_MIN );
		add_action( 'wp_logout', 'perfconflict_loader_end' );
		register_shutdown_function( 'perfconflict_loader_shutdown' );
	}
}

perfconflict_loader_boot();
