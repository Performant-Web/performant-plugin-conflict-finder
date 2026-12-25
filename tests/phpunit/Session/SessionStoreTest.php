<?php
/**
 * Covers the server-side test record: its shape, expiry, the five-record limit and the autoload setting.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Session;

use Performant\ConflictFinder\Session\SessionStore;
use WP_UnitTestCase;

/**
 * Every test starts with no records, so the option is the only state these tests depend on.
 */
class SessionStoreTest extends WP_UnitTestCase {

	private const OPTION = 'perfconflict_sessions';

	public function set_up() {
		parent::set_up();
		SessionStore::delete_all();
	}

	public function tear_down() {
		SessionStore::delete_all();
		parent::tear_down();
	}

	private function record_for( int $user_id ): array {
		return array(
			'user_id' => $user_id,
			'blog_id' => 1,
			'kept'    => array( 'a/a.php' ),
		);
	}

	private function count_records(): int {
		return count( get_option( self::OPTION, array() ) );
	}

	public function test_create_then_get_returns_every_key_of_the_shape() {
		$token  = SessionStore::create( $this->record_for( 7 ) );
		$record = SessionStore::get( $token );

		$this->assertSame(
			array( 'token', 'user_id', 'blog_id', 'expires', 'kept', 'units', 'answers', 'step', 'step_key', 'off', 'off_network', 'history' ),
			array_keys( $record )
		);
		$this->assertSame( $token, $record['token'] );
		$this->assertSame( 7, $record['user_id'] );
		$this->assertSame( 1, $record['blog_id'] );
		$this->assertSame( array( 'a/a.php' ), $record['kept'] );
		$this->assertSame( 0, $record['step'] );
		$this->assertSame( array(), $record['history'] );
	}

	public function test_token_is_32_hexadecimal_characters_and_step_key_is_16() {
		$token  = SessionStore::create( $this->record_for( 7 ) );
		$record = SessionStore::get( $token );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $token );
		$this->assertSame( 16, strlen( $record['step_key'] ) );
	}

	public function test_expires_is_one_hour_from_now() {
		$before = time();
		$token  = SessionStore::create( $this->record_for( 7 ) );
		$after  = time();

		$expires = SessionStore::get( $token )['expires'];
		$this->assertGreaterThanOrEqual( $before + HOUR_IN_SECONDS, $expires );
		$this->assertLessThanOrEqual( $after + HOUR_IN_SECONDS, $expires );
	}

	public function test_option_is_not_autoloaded() {
		SessionStore::create( $this->record_for( 7 ) );

		$this->assertArrayNotHasKey( self::OPTION, wp_load_alloptions( true ) );
	}

	public function test_get_returns_null_for_an_unknown_token() {
		$this->assertNull( SessionStore::get( str_repeat( 'a', 32 ) ) );
	}

	public function test_expired_record_is_null_and_purge_expired_removes_it() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		SessionStore::update( $token, array( 'expires' => time() - 1 ) );

		$this->assertNull( SessionStore::get( $token ) );
		$this->assertSame( 1, SessionStore::purge_expired() );
		$this->assertSame( 0, $this->count_records() );
	}

	public function test_sixth_record_drops_the_one_with_the_smallest_expires() {
		$first = SessionStore::create( $this->record_for( 1 ) );
		// The first record ends soonest, so it is the one the limit removes.
		SessionStore::update( $first, array( 'expires' => time() + 60 ) );
		for ( $user = 2; $user <= 5; $user++ ) {
			SessionStore::create( $this->record_for( $user ) );
		}
		$this->assertSame( 5, $this->count_records() );

		SessionStore::create( $this->record_for( 6 ) );

		$this->assertSame( 5, $this->count_records() );
		$this->assertNull( SessionStore::get( $first ) );
		$this->assertNotNull( SessionStore::for_user( 6 ) );
	}

	public function test_second_create_for_the_same_user_leaves_one_record_for_that_user() {
		SessionStore::create( $this->record_for( 7 ) );
		$second = SessionStore::create( $this->record_for( 7 ) );

		$this->assertSame( 1, $this->count_records() );
		$this->assertSame( $second, SessionStore::for_user( 7 )['token'] );
	}

	public function test_for_user_returns_null_when_the_user_has_no_record() {
		SessionStore::create( $this->record_for( 7 ) );

		$this->assertNull( SessionStore::for_user( 8 ) );
	}

	public function test_update_changes_only_the_given_keys() {
		$token = SessionStore::create( $this->record_for( 7 ) );

		$changes = array(
			'step'    => 2,
			'answers' => array( 'broken' ),
		);
		$this->assertTrue( SessionStore::update( $token, $changes ) );

		$record = SessionStore::get( $token );
		$this->assertSame( 2, $record['step'] );
		$this->assertSame( array( 'broken' ), $record['answers'] );
		$this->assertSame( 7, $record['user_id'] );
		$this->assertSame( array( 'a/a.php' ), $record['kept'] );
	}

	public function test_update_returns_false_for_an_unknown_token() {
		$this->assertFalse( SessionStore::update( str_repeat( 'b', 32 ), array( 'step' => 1 ) ) );
	}

	public function test_delete_removes_one_record_and_delete_all_removes_the_option() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		SessionStore::create( $this->record_for( 8 ) );

		SessionStore::delete( $token );
		$this->assertNull( SessionStore::get( $token ) );
		$this->assertSame( 1, $this->count_records() );

		SessionStore::delete_all();
		$this->assertFalse( get_option( self::OPTION ) );
	}

	public function test_get_with_the_option_loaded_runs_no_query_and_a_cold_get_runs_one() {
		global $wpdb;
		$token = SessionStore::create( $this->record_for( 7 ) );

		$before = $wpdb->num_queries;
		SessionStore::get( $token );
		$this->assertSame( 0, $wpdb->num_queries - $before );

		wp_cache_delete( self::OPTION, 'options' );
		$before = $wpdb->num_queries;
		SessionStore::get( $token );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}
}
