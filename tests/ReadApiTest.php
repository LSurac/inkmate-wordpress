<?php

use Inkmate\Partien\Copies;
use Inkmate\Partien\Options;
use Inkmate\Partien\Read_Api;

final class ReadApiTest extends PluginTestCase {

	public function test_get_sends_the_key_but_not_the_sites_address(): void {
		Read_Api::get( 'teams' );
		$args = $this->requests[0]['args'];
		$this->assertSame( 'imk_test', $args['headers']['X-Api-Key'] );
		$this->assertStringStartsWith( 'inkmate-wordpress/', $args['user-agent'] );
		$this->assertStringNotContainsString( 'localhost', $args['user-agent'] );
		$this->assertSame( 0, $args['redirection'] );
	}

	public function test_get_without_key_asks_nobody(): void {
		delete_option( Options::KEY );
		$this->assertSame( Read_Api::NO_KEY, Read_Api::get( 'teams' )['state'] );
		$this->assertSame( array(), $this->requests );
	}

	public function test_get_within_15_minutes_uses_the_copy(): void {
		Read_Api::get( 'teams' );
		$this->pass( 14 * MINUTE_IN_SECONDS );
		$this->assertSame( Read_Api::OK, Read_Api::get( 'teams' )['state'] );
		$this->assertCount( 1, $this->requests );
	}

	public function test_get_after_15_minutes_asks_with_the_etag_and_keeps_an_unchanged_copy(): void {
		Read_Api::get( 'teams' );
		$this->pass( 16 * MINUTE_IN_SECONDS );
		$answer = Read_Api::get( 'teams' );
		$this->assertNotEmpty( $this->requests[1]['args']['headers']['If-None-Match'] );
		$this->assertSame( 'SC Musterstadt 1', $answer['data'][0]['name'] );
		$this->assertEqualsWithDelta( time(), $answer['fetched'], 2 );
	}

	public function test_get_while_inkmate_is_down_shows_the_copy_for_24_hours_only(): void {
		Read_Api::get( 'teams' );
		$this->inkmate = array( '*' => new WP_Error( 'http_request_failed', 'timeout' ) );
		$this->pass( 23 * HOUR_IN_SECONDS );
		$this->assertSame( Read_Api::OK, Read_Api::get( 'teams' )['state'] );
		$this->pass( 2 * HOUR_IN_SECONDS );
		$this->assertSame( Read_Api::UNREACHABLE, Read_Api::get( 'teams' )['state'] );
	}

	public function test_get_after_a_failure_waits_before_asking_again(): void {
		$this->inkmate = array( '*' => array( 503, null ) );
		Read_Api::get( 'teams' );
		Read_Api::get( 'teams' );
		Read_Api::get( 'fixtures/4711' );
		$this->assertCount( 1, $this->requests );
	}

	/** @dataProvider refusals */
	public function test_get_refused_deletes_every_copy( int $status ): void {
		Read_Api::get( 'teams' );
		Read_Api::get( 'fixtures/4711' );
		$this->inkmate = array( '*' => array( $status, null ) );
		$this->pass( HOUR_IN_SECONDS );
		$this->assertSame( Read_Api::REFUSED, Read_Api::get( 'teams' )['state'] );
		$this->assertSame( 0, $this->copies() );
	}

	public static function refusals(): array {
		return array( array( 401 ), array( 403 ) );
	}

	/** @dataProvider goodbyes */
	public function test_get_gone_deletes_what_was_there_and_does_not_ask_at_every_visit( int $status ): void {
		Read_Api::get( 'fixtures/4711' );
		$this->inkmate['fixtures/4711'] = array( $status, null );
		$this->pass( HOUR_IN_SECONDS );
		$this->assertSame( Read_Api::GONE, Read_Api::get( 'fixtures/4711' )['state'] );
		$this->assertSame( Read_Api::GONE, Read_Api::get( 'fixtures/4711' )['state'] );
		$this->assertCount( 2, $this->requests );
		$this->assertNull( Copies::find( 'fixtures/4711' )['data'] );
	}

	public static function goodbyes(): array {
		return array( array( 404 ), array( 410 ) );
	}

	public function test_get_with_another_key_never_shows_the_club_before(): void {
		Read_Api::get( 'teams' );
		Options::save( Options::KEY, 'imk_other' );
		$this->inkmate['teams'] = array( 200, array() );
		$this->assertSame( array(), Read_Api::get( 'teams' )['data'] );
	}

	public function test_get_a_game_leaves_the_engines_data_out_of_the_copy(): void {
		Read_Api::get( 'games/' . self::GAME );
		$this->assertArrayNotHasKey( 'analysis', Copies::find( 'games/' . self::GAME )['data'] );
	}

	public function test_get_a_broken_answer_counts_as_unreachable(): void {
		$this->inkmate['teams'] = array( 200, 'no list' );
		$this->assertSame( Read_Api::UNREACHABLE, Read_Api::get( 'teams' )['state'] );
	}

	public function test_delete_expired_leaves_younger_copies(): void {
		Read_Api::get( 'teams' );
		$this->pass( 25 * HOUR_IN_SECONDS );
		Read_Api::get( 'fixtures/4711' );
		do_action( Inkmate\Partien\CLEAN_UP );
		$this->assertSame( 1, $this->copies() );
	}

	public function test_deactivate_deletes_the_copies_and_the_event(): void {
		Read_Api::get( 'teams' );
		Inkmate\Partien\deactivate();
		$this->assertSame( 0, $this->copies() );
		$this->assertFalse( wp_next_scheduled( Inkmate\Partien\CLEAN_UP ) );
		Inkmate\Partien\schedule_clean_up();
	}
}
