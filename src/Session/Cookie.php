<?php
/**
 * Builds, signs, verifies, sets and clears the one-hour test cookie.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Session;

/**
 * The cookie holds a signed token and nothing else (SPEC §6.5). The loader verifies the same format
 * without these classes, so the format here is the contract: <token>.<user id>.<blog id>.<expires>.<mac>.
 */
final class Cookie {

	private const SECRET_OPTION = 'perfconflict_secret';
	private const TOKEN_PATTERN = '/^[0-9a-f]{32}$/';
	// Canonical only: "07" is refused, so the loader (which checks the same format) and this class agree on every string.
	private const INT_PATTERN = '/^(0|[1-9][0-9]*)$/';

	/**
	 * Where set() and clear() send the header. Null means setcookie(); tests replace it to read what would be sent.
	 *
	 * @var callable|null
	 */
	private static $sender = null;

	/**
	 * Replace the function that sends the cookie. Tests only: it is how the headers are checked without xdebug.
	 *
	 * @internal
	 * @param callable|null $sender Called with the name, value and options; null restores setcookie().
	 */
	public static function use_sender( ?callable $sender ): void {
		self::$sender = $sender;
	}

	/**
	 * The cookie name. COOKIEHASH makes it unique per site, and on multisite one network shares it.
	 *
	 * @return string
	 */
	public static function name(): string {
		return 'perfconflict_' . COOKIEHASH;
	}

	/**
	 * Sign a token for a user on a site, valid until $expires.
	 *
	 * @param string $token   32 lowercase hexadecimal characters.
	 * @param int    $user_id The tester's user id.
	 * @param int    $blog_id The site the test runs on (the cookie name is shared across a multisite network).
	 * @param int    $expires Unix time after which the value is refused.
	 * @return string The cookie value.
	 */
	public static function issue( string $token, int $user_id, int $blog_id, int $expires ): string {
		$payload = self::payload( $token, $user_id, $blog_id, $expires );
		return $payload . '.' . self::mac( $payload );
	}

	/**
	 * Check a cookie value's format, signature and expiry.
	 *
	 * @param string $value The raw cookie value.
	 * @return array{token: string, user_id: int, blog_id: int, expires: int}|null Null when refused.
	 */
	public static function verify( string $value ): ?array {
		$parts = explode( '.', $value );
		if ( 5 !== count( $parts ) ) {
			return null;
		}
		list( $token, $user_id, $blog_id, $expires, $mac ) = $parts;

		if ( ! preg_match( self::TOKEN_PATTERN, $token ) ) {
			return null;
		}
		if ( ! preg_match( self::INT_PATTERN, $user_id ) || ! preg_match( self::INT_PATTERN, $blog_id ) || ! preg_match( self::INT_PATTERN, $expires ) ) {
			return null;
		}

		$expected = self::mac( self::payload( $token, (int) $user_id, (int) $blog_id, (int) $expires ) );
		if ( '' === $expected || ! hash_equals( $expected, $mac ) ) {
			return null;
		}
		if ( (int) $expires <= time() ) {
			return null;
		}

		return array(
			'token'   => $token,
			'user_id' => (int) $user_id,
			'blog_id' => (int) $blog_id,
			'expires' => (int) $expires,
		);
	}

	/**
	 * Send the cookie for this site's home path, for the tester's browser only.
	 *
	 * @param string $value   The signed value from issue().
	 * @param int    $expires Unix time the browser should drop it.
	 */
	public static function set( string $value, int $expires ): void {
		self::send( self::name(), $value, self::attributes( $expires ) );
	}

	/**
	 * Expire the cookie in the browser and forget it for the rest of this request.
	 */
	public static function clear(): void {
		self::send( self::name(), '', self::attributes( time() - YEAR_IN_SECONDS ) );
		unset( $_COOKIE[ self::name() ] );
	}

	/**
	 * The one place a Set-Cookie header is sent, so tests can replace it (see use_sender()).
	 *
	 * @param string               $name    The cookie name.
	 * @param string               $value   The cookie value.
	 * @param array<string, mixed> $options The attributes from attributes().
	 */
	private static function send( string $name, string $value, array $options ): void {
		if ( null !== self::$sender ) {
			( self::$sender )( $name, $value, $options );
			return;
		}
		setcookie( $name, $value, $options );
	}

	/**
	 * The attributes SPEC F1 asks for: HttpOnly, SameSite=Lax, Secure on HTTPS only.
	 * Public so the attributes can be checked without reading headers.
	 *
	 * @param int $expires Unix time.
	 * @return array<string, mixed>
	 */
	public static function attributes( int $expires ): array {
		return array(
			'expires'  => $expires,
			'path'     => self::home_path(),
			'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/**
	 * The path of the home URL, so the front end and wp-admin both receive the cookie.
	 *
	 * @return string
	 */
	private static function home_path(): string {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return is_string( $path ) && '' !== $path ? $path : '/';
	}

	/**
	 * The signed fields joined with dots; the mac covers exactly this string.
	 *
	 * @param string $token   The token.
	 * @param int    $user_id The user id.
	 * @param int    $blog_id The blog id.
	 * @param int    $expires Unix time.
	 * @return string
	 */
	private static function payload( string $token, int $user_id, int $blog_id, int $expires ): string {
		return implode( '.', array( $token, $user_id, $blog_id, $expires ) );
	}

	/**
	 * HMAC-SHA256 with the site secret. An empty string when there is no secret, which verify() refuses.
	 *
	 * @param string $payload The signed fields, as payload() joins them.
	 * @return string
	 */
	private static function mac( string $payload ): string {
		$secret = get_option( self::SECRET_OPTION );
		if ( ! is_string( $secret ) || '' === $secret ) {
			return '';
		}
		return hash_hmac( 'sha256', $payload, $secret );
	}
}
