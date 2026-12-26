<?php

use Inkmate\Partien\Copies;
use Inkmate\Partien\Embed;
use Inkmate\Partien\Options;
use Inkmate\Partien\Read_Api;

final class BlockTest extends PluginTestCase {

	private function embed_url( string $path ): string {
		return Options::app_url() . $path;
	}

	private function call( string $body, string $signature ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/inkmate/v1/webhook' );
		$request->set_body( $body );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'X-Inkmate-Signature', $signature );
		return rest_do_request( $request );
	}

	private function signed( string $body ): string {
		return 'sha256=' . hash_hmac( 'sha256', $body, 'secret' );
	}

	public function test_block_and_shortcodes_show_the_same(): void {
		$season = do_shortcode( '[inkmate-saison mannschaft="3"]' );
		$this->assertStringContainsString( 'Landesliga', $season );
		$this->assertStringContainsString( $season, render_block( parse_blocks( '<!-- wp:inkmate/partien {"team":3} /-->' )[0] ) );
		$this->assertStringContainsString( 'SF Beispielheim 1', do_shortcode( '[inkmate-kampf id="4711"]' ) );
		$this->assertStringContainsString( 'Jonas Muster', do_shortcode( '[inkmate-partie id="' . self::GAME . '"]' ) );
	}

	public function test_a_page_with_games_stays_out_of_page_caches(): void {
		$before = did_action( 'litespeed_control_set_nocache' );
		do_shortcode( '[inkmate-saison mannschaft="3"]' );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
		$this->assertSame( $before + 1, did_action( 'litespeed_control_set_nocache' ) );
	}

	public function test_embed_reads_a_link_and_the_code_from_inkmate(): void {
		$url  = $this->embed_url( '/de/embed/team-season/Ab_-1' );
		$code = '<iframe src="' . $url . '?club=3&amp;credit=outside" title="Partien &quot;Eins&quot;" loading="lazy"></iframe><script src="x"></script>';
		$this->assertSame( array( 'url' => $url, 'title' => '' ), Embed::read( " $url " ) );
		$this->assertSame( array( 'url' => $url . '?club=3', 'title' => 'Partien "Eins"' ), Embed::read( $code ) );
	}

	/** @dataProvider foreign_links */
	public function test_embed_takes_nothing_but_inkmates_embeds( string $pasted ): void {
		$this->assertNull( Embed::read( str_replace( 'INKMATE', Options::app_url(), $pasted ) ) );
		$this->assertSame( '', Embed::render( $pasted, '', null ) );
	}

	public static function foreign_links(): array {
		return array( array( 'https://example.org/de/embed/game/a' ), array( 'INKMATE/de/account' ), array( 'INKMATE.example.org/de/embed/game/a' ), array( 'INKMATE/de/embed/game/a" onload="x' ), array( 'javascript:alert(1)' ), array( '' ) );
	}

	public function test_embed_waits_for_the_click_unless_told_otherwise(): void {
		$url = $this->embed_url( '/de/embed/game/a' );
		$this->assertStringNotContainsString( '<iframe', Embed::render( $url, '', null ) );
		$this->assertStringContainsString( '<iframe', Embed::render( $url, '', false ) );
		Options::save( Options::CLICK_TO_LOAD, '0' );
		$this->assertStringContainsString( '<iframe', Embed::render( $url, '', null ) );
	}

	public function test_embed_needs_no_key(): void {
		delete_option( Options::KEY );
		$this->assertStringContainsString( 'Partien laden', do_shortcode( '[inkmate-embed url="' . $this->embed_url( '/de/embed/game/a' ) . '"]' ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_webhook_deletes_the_match_its_games_and_the_lists(): void {
		Options::save( Options::SECRET, 'secret' );
		foreach ( array( 'teams', 'teams/3/seasons/12', 'fixtures/4711', 'games/' . self::GAME ) as $path ) {
			Read_Api::get( $path );
		}
		$this->inkmate['fixtures/4712'] = array( 200, self::match( array( 'id' => 4712 ) ) );
		Read_Api::get( 'fixtures/4712' );
		$body = '{"event":"games.changed","fixtureId":4711,"sentAt":"2026-12-02T14:05:00+00:00"}';
		$this->assertSame( 204, $this->call( $body, $this->signed( $body ) )->get_status() );
		$this->assertSame( 1, $this->copies() );
		$this->assertNotNull( Copies::find( 'fixtures/4712' ) );
		$this->assertNotEmpty( get_option( Options::LAST_CALL ) );
	}

	public function test_webhook_answers_the_test_call_without_touching_copies(): void {
		Options::save( Options::SECRET, 'secret' );
		Read_Api::get( 'teams' );
		$body = '{"event":"ping","fixtureId":null}';
		$this->assertSame( 204, $this->call( $body, $this->signed( $body ) )->get_status() );
		$this->assertSame( 1, $this->copies() );
	}

	public function test_webhook_refuses_a_wrong_signature_and_every_call_without_a_secret(): void {
		Read_Api::get( 'fixtures/4711' );
		$body = '{"event":"games.changed","fixtureId":4711}';
		$this->assertSame( 401, $this->call( $body, 'sha256=' . hash_hmac( 'sha256', $body, '' ) )->get_status() );
		Options::save( Options::SECRET, 'secret' );
		$this->assertSame( 401, $this->call( $body . ' ', $this->signed( $body ) )->get_status() );
		$this->assertSame( 401, $this->call( $body, '' )->get_status() );
		$this->assertSame( 1, $this->copies() );
		$this->assertFalse( get_option( Options::LAST_CALL ) );
	}

	public function test_lists_are_for_editors_only_and_never_hold_the_key(): void {
		$this->assertSame( 401, rest_do_request( '/inkmate/v1/teams' )->get_status() );
		$this->as_editor();
		$this->assertSame( 'SC Musterstadt 1', rest_do_request( '/inkmate/v1/teams' )->get_data()[0]['name'] );
		$this->assertSame( '08.11.2026 · SF Beispielheim 1', rest_do_request( '/inkmate/v1/teams/3/seasons/12' )->get_data()[0]['name'] );
		$this->assertSame( '2. Jonas Muster – Spieler von SF Beispielheim 1', rest_do_request( '/inkmate/v1/matches/4711' )->get_data()[0]['name'] );
		$this->assertStringNotContainsString( 'imk_', wp_json_encode( rest_do_request( '/inkmate/v1/teams' )->get_data() ) );
	}

	public function test_uninstall_leaves_nothing(): void {
		global $wpdb;
		Options::save( Options::SECRET, 'secret' );
		Read_Api::get( 'teams' );
		define( 'WP_UNINSTALL_PLUGIN', 'inkmate-partien/inkmate-partien.php' );
		require WP_PLUGIN_DIR . '/inkmate-partien/uninstall.php';
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%inkmate_partien%'" ) );
	}
}
