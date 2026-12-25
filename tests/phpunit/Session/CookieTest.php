<?php
/**
 * Covers the signed test cookie: its format, what verify() refuses, and the headers set() sends.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Tests read the Set-Cookie headers directly.

namespace Performant\ConflictFinder\Tests\Session;

use Performant\ConflictFinder\Session\Cookie;
use WP_UnitTestCase;

/**
 * The secret is set per test; the cookie is only ever read or written inside the test's own request.
 */
class CookieTest extends WP_UnitTestCase {

	private const SESSION_ID = 'abababababababababababababababab';

	public function set_up() {
		parent::set_up();
		update_option( 'perfconflict_secret', str_repeat( 'k', 64 ), false );
		unset( $_COOKIE[ Cookie::name() ] );
	}

	public function tear_down() {
		delete_option( 'perfconflict_secret' );
		unset( $_COOKIE[ Cookie::name() ] );
		parent::tear_down();
	}

	private function fresh(): int {
		return time() + HOUR_IN_SECONDS;
	}

	public function test_name_is_prefixed_and_hashed_by_cookiehash() {
		$this->assertSame( 'perfconflict_' . COOKIEHASH, Cookie::name() );
	}

	public function test_verify_returns_the_four_fields_of_an_issued_value() {
		$expires = $this->fresh();
		$value   = Cookie::issue( self::SESSION_ID, 7, 3, $expires );

		$this->assertSame(
			array(
				'token'   => self::SESSION_ID,
				'user_id' => 7,
				'blog_id' => 3,
				'expires' => $expires,
			),
			Cookie::verify( $value )
		);
	}

	public function test_value_has_five_dot_separated_parts() {
		$value = Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() );

		$this->assertCount( 5, explode( '.', $value ) );
	}

	/**
	 * Every single-character change to any signed part, or to the mac, must be refused.
	 */
	public function test_one_changed_character_in_any_part_is_refused() {
		$value = Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() );
		$parts = explode( '.', $value );

		foreach ( array( 0, 1, 2, 3, 4 ) as $index ) {
			$tampered           = $parts;
			$tampered[ $index ] = $this->flip_first_character( $parts[ $index ] );
			$this->assertNull( Cookie::verify( implode( '.', $tampered ) ), "Part {$index} changed." );
		}
	}

	private function flip_first_character( string $text ): string {
		return ( '9' === $text[0] ? '8' : '9' ) . substr( $text, 1 );
	}

	public function test_a_changed_user_id_or_blog_id_is_refused() {
		$value = Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() );

		$this->assertNull( Cookie::verify( str_replace( '.7.', '.8.', $value ) ) );
		$this->assertNull( Cookie::verify( str_replace( '.3.', '.4.', $value ) ) );
	}

	public function test_an_expiry_in_the_past_is_refused() {
		$expires = time() - 1;
		$value   = Cookie::issue( self::SESSION_ID, 7, 3, $expires );

		$this->assertNull( Cookie::verify( $value ) );
	}

	public function test_a_value_with_four_or_six_parts_is_refused() {
		$value = Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() );
		$parts = explode( '.', $value );

		$this->assertNull( Cookie::verify( implode( '.', array_slice( $parts, 0, 4 ) ) ) );
		$this->assertNull( Cookie::verify( $value . '.extra' ) );
	}

	public function test_a_malformed_token_is_refused() {
		$expires = $this->fresh();
		$value   = Cookie::issue( strtoupper( self::SESSION_ID ), 7, 3, $expires );

		$this->assertNull( Cookie::verify( $value ) );
	}

	public function test_no_secret_means_nothing_verifies() {
		$value = Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() );
		delete_option( 'perfconflict_secret' );

		$this->assertNull( Cookie::verify( $value ) );
	}

	public function test_a_different_secret_is_refused() {
		$value = Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() );
		update_option( 'perfconflict_secret', str_repeat( 'z', 64 ), false );

		$this->assertNull( Cookie::verify( $value ) );
	}

	public function test_attributes_are_httponly_samesite_lax_and_the_home_path() {
		$attributes = Cookie::attributes( $this->fresh() );

		$this->assertTrue( $attributes['httponly'] );
		$this->assertSame( 'Lax', $attributes['samesite'] );
		$this->assertFalse( $attributes['secure'] ); // Not HTTPS in the test run.
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$this->assertSame( is_string( $home_path ) && '' !== $home_path ? $home_path : '/', $attributes['path'] );
	}

	/**
	 * Headers come from xdebug_get_headers(), which this environment may not load; the test says so rather than passing.
	 */
	public function test_set_sends_httponly_samesite_lax_and_the_home_path() {
		if ( ! function_exists( 'xdebug_get_headers' ) ) {
			$this->markTestSkipped( 'xdebug_get_headers() is not available; Set-Cookie headers cannot be read in this run.' );
		}
		if ( headers_sent() ) {
			$this->markTestSkipped( 'Headers were already sent in this test run.' );
		}

		Cookie::set( Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() ), $this->fresh() );

		$cookie = array_values(
			array_filter(
				xdebug_get_headers(),
				static function ( $header ) {
					return 0 === stripos( $header, 'Set-Cookie: ' . Cookie::name() . '=' );
				}
			)
		);
		$this->assertCount( 1, $cookie );
		$this->assertStringContainsStringIgnoringCase( 'HttpOnly', $cookie[0] );
		$this->assertStringContainsStringIgnoringCase( 'SameSite=Lax', $cookie[0] );
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$this->assertStringContainsString( 'path=' . ( is_string( $home_path ) && '' !== $home_path ? $home_path : '/' ), $cookie[0] );
	}

	/**
	 * Needs headers still unsent, because clear() sends a header; the run's own output usually starts them.
	 */
	public function test_clear_unsets_the_cookie_for_this_request() {
		if ( headers_sent() ) {
			$this->markTestSkipped( 'Headers were already sent in this test run, so clear() cannot send its Set-Cookie.' );
		}
		$_COOKIE[ Cookie::name() ] = 'anything';

		Cookie::clear();

		$this->assertArrayNotHasKey( Cookie::name(), $_COOKIE );
	}
}
