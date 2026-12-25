<?php
/**
 * Covers the signed test cookie: its format, what verify() refuses, and what set() and clear() send.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Tests read the cookie source file directly.

namespace Performant\ConflictFinder\Tests\Session;

use Performant\ConflictFinder\Session\Cookie;
use WP_UnitTestCase;

/**
 * The secret is set per test; the cookie is only ever read or written inside the test's own request.
 */
class CookieTest extends WP_UnitTestCase {

	private const SESSION_ID = 'abababababababababababababababab';

	/**
	 * The setcookie() calls that Cookie::set() and Cookie::clear() made, recorded by the test sender.
	 *
	 * @var array<int, array{name: string, value: string, options: array}>
	 */
	private array $sent = array();

	public function set_up() {
		parent::set_up();
		update_option( 'perfconflict_secret', str_repeat( 'k', 64 ), false );
		unset( $_COOKIE[ Cookie::name() ] );
	}

	public function tear_down() {
		Cookie::use_sender( null );
		unset( $_SERVER['HTTPS'] );
		delete_option( 'perfconflict_secret' );
		unset( $_COOKIE[ Cookie::name() ] );
		parent::tear_down();
	}

	private function fresh(): int {
		return time() + HOUR_IN_SECONDS;
	}

	private function home_path(): string {
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return is_string( $home_path ) && '' !== $home_path ? $home_path : '/';
	}

	/**
	 * Send Cookie::set() and Cookie::clear() through a recorder instead of setcookie(), so the test needs no headers.
	 */
	private function record_sends(): void {
		$this->sent = array();
		Cookie::use_sender(
			function ( $name, $value, $options ) {
				$this->sent[] = array(
					'name'    => $name,
					'value'   => $value,
					'options' => $options,
				);
			}
		);
	}

	/**
	 * A valid value with one part replaced. The mac is left as it was, so it still matches the canonical fields.
	 *
	 * @param int    $index       Which part to replace: 0 token, 1 user id, 2 blog id, 3 expires.
	 * @param string $replacement The new text for that part.
	 * @return string
	 */
	private function with_part( int $index, string $replacement ): string {
		$parts           = explode( '.', Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() ) );
		$parts[ $index ] = $replacement;
		return implode( '.', $parts );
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

	/**
	 * The mac is over the canonical fields, so only the spelling differs. Both verifiers must refuse it.
	 */
	public function test_a_non_canonical_integer_is_refused_even_with_a_matching_mac() {
		$this->assertNotNull( Cookie::verify( $this->with_part( 1, '7' ) ), 'The control value must verify.' );

		$this->assertNull( Cookie::verify( $this->with_part( 1, '07' ) ), 'A leading zero in the user id.' );
		$this->assertNull( Cookie::verify( $this->with_part( 2, '03' ) ), 'A leading zero in the blog id.' );
		$this->assertNull( Cookie::verify( $this->with_part( 3, '0' . ( $this->fresh() ) ) ), 'A leading zero in the expiry.' );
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

	public function test_the_mac_is_compared_with_hash_equals() {
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/src/Session/Cookie.php' );

		$this->assertStringContainsString( 'hash_equals(', $source );
	}

	public function test_attributes_are_httponly_samesite_lax_and_the_home_path() {
		$attributes = Cookie::attributes( $this->fresh() );

		$this->assertTrue( $attributes['httponly'] );
		$this->assertSame( 'Lax', $attributes['samesite'] );
		$this->assertFalse( $attributes['secure'] ); // Not HTTPS in the test run.
		$this->assertSame( $this->home_path(), $attributes['path'] );
	}

	public function test_on_https_attributes_are_secure() {
		$_SERVER['HTTPS'] = 'on';

		$this->assertTrue( Cookie::attributes( $this->fresh() )['secure'] );
	}

	public function test_set_sends_one_cookie_with_httponly_samesite_lax_and_the_home_path() {
		$this->record_sends();
		$expires = $this->fresh();
		$value   = Cookie::issue( self::SESSION_ID, 7, 3, $expires );

		Cookie::set( $value, $expires );

		$this->assertCount( 1, $this->sent );
		$this->assertSame( Cookie::name(), $this->sent[0]['name'] );
		$this->assertSame( $value, $this->sent[0]['value'] );
		$this->assertSame( $expires, $this->sent[0]['options']['expires'] );
		$this->assertTrue( $this->sent[0]['options']['httponly'] );
		$this->assertSame( 'Lax', $this->sent[0]['options']['samesite'] );
		$this->assertSame( $this->home_path(), $this->sent[0]['options']['path'] );
	}

	public function test_on_https_set_sends_the_cookie_as_secure() {
		$this->record_sends();
		$_SERVER['HTTPS'] = 'on';

		Cookie::set( Cookie::issue( self::SESSION_ID, 7, 3, $this->fresh() ), $this->fresh() );

		$this->assertCount( 1, $this->sent );
		$this->assertTrue( $this->sent[0]['options']['secure'] );
	}

	public function test_clear_sends_an_expired_empty_cookie_and_unsets_it_for_this_request() {
		$this->record_sends();
		$_COOKIE[ Cookie::name() ] = 'anything';

		Cookie::clear();

		$this->assertCount( 1, $this->sent );
		$this->assertSame( Cookie::name(), $this->sent[0]['name'] );
		$this->assertSame( '', $this->sent[0]['value'] );
		$this->assertLessThan( time(), $this->sent[0]['options']['expires'] );
		$this->assertArrayNotHasKey( Cookie::name(), $_COOKIE );
	}
}
