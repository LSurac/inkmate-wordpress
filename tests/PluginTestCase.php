<?php

use Inkmate\Partien\Copies;
use Inkmate\Partien\Options;
use PHPUnit\Framework\TestCase;

/** Inkmate's answers by path; every request to it is recorded. */
abstract class PluginTestCase extends TestCase {

	const GAME = 'Game2AAAAAAAAAAAAAAAAA';

	/** @var array<string, array> path => [ status, body, etag ]; '*' answers every path. */
	protected array $inkmate = array();
	protected array $requests = array();

	protected function setUp(): void {
		Options::delete_all();
		Copies::delete_all();
		Options::save( Options::KEY, 'imk_test' );
		$_GET = array();
		wp_set_current_user( 0 );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		$this->inkmate = array(
			'teams'              => array( 200, array( array( 'id' => 3, 'name' => 'SC Musterstadt 1', 'seasons' => array( array( 'id' => 12, 'name' => '2026/27', 'league' => 'Landesliga' ), array( 'id' => 11, 'name' => '2025/26', 'league' => null ) ) ) ) ),
			'teams/3/seasons/12' => array( 200, self::season( array( self::fixture( 4712, '2026-11-08' ), self::fixture( 4711, '2026-10-11' ) ) ) ),
			'fixtures/4711'      => array( 200, self::match() ),
			'games/' . self::GAME => array( 200, self::match_game() + array( 'fixtureId' => 4711, 'analysis' => array( 'moves' => array() ) ) ),
		);
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ) );
		Copies::delete_all();
		Options::delete_all();
	}

	public function answer( $unused, array $args, string $url ) {
		$path             = str_replace( Options::app_url() . '/api/v1/', '', $url );
		$this->requests[] = array( 'path' => $path, 'args' => $args );
		$answer           = $this->inkmate[ $path ] ?? $this->inkmate['*'] ?? array( 404, null );
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}
		$etag   = $answer[2] ?? '"' . md5( wp_json_encode( $answer[1] ) ) . '"';
		$status = ( $args['headers']['If-None-Match'] ?? '' ) === $etag && 200 === $answer[0] ? 304 : $answer[0];
		return array( 'headers' => array( 'etag' => $etag ), 'body' => 200 === $status ? wp_json_encode( $answer[1] ) : '', 'response' => array( 'code' => $status, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	}

	/** Lets the copies grow older, as if the time had passed. */
	protected function pass( int $seconds ): void {
		global $wpdb;
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'inkmate_partien_copy_%'" ) as $name ) {
			$copy             = get_option( $name );
			$copy['fetched'] -= $seconds;
			update_option( $name, $copy, false );
		}
	}

	protected function copies(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'inkmate_partien_copy_%'" );
	}

	protected function paths(): array {
		return array_column( $this->requests, 'path' );
	}

	protected function as_editor(): void {
		wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
	}

	protected static function season( array $fixtures ): array {
		return array( 'team' => array( 'id' => 3, 'name' => 'SC Musterstadt 1' ), 'season' => array( 'id' => 12, 'name' => '2026/27' ), 'league' => 'Landesliga', 'fixtures' => $fixtures );
	}

	protected static function fixture( int $id, string $date, array $changes = array() ): array {
		return $changes + array( 'id' => $id, 'date' => $date, 'round' => 1, 'isHome' => true, 'opponent' => 'SF Beispielheim 1', 'result' => '5 : 3', 'gamesOnline' => 8, 'boardCount' => 8, 'updatedAt' => '2026-10-12T18:00:00+00:00', 'forfeits' => 0 );
	}

	protected static function match( array $changes = array() ): array {
		return $changes + array(
			'id' => 4711, 'date' => '2026-10-11', 'round' => 1, 'league' => 'Landesliga', 'season' => '2026/27', 'homeTeam' => 'SC Musterstadt 1', 'awayTeam' => 'SF Beispielheim 1', 'isHome' => true, 'result' => '5 : 3',
			'games' => array( self::match_game() ), 'report' => null, 'withdrawn' => array( array( 'board' => 1, 'gameId' => 'Game1' ) ),
			'forfeits' => array( array( 'board' => 3, 'white' => 'Uwe Beispielsen', 'black' => null, 'result' => '+:-' ) ),
		);
	}

	protected static function match_game( array $changes = array() ): array {
		return $changes + array(
			'board' => 2, 'gameId' => self::GAME, 'white' => 'Jonas Muster', 'black' => 'Spieler von SF Beispielheim 1', 'result' => '1/2-1/2', 'version' => 1, 'publishedAt' => '2026-10-12T18:00:00+00:00', 'aiComments' => true,
			'pgn' => "[Event \"Landesliga\"]\n[Date \"2026.10.11\"]\n[Round \"1\"]\n[ECO \"C41\"]\n[Opening \"Philidor-Verteidigung\"]\n\n1. e4 {[%eval 0.30] [%class book]} e5 {[%class book]} 2. Nf3 {[%class great] [%best Nf3] Greift <b>e5</b> an.} f6 {[%class mistake] [%tactic Nach Sxe5 folgt Dh5+.] Schwächt den König.} 1/2-1/2\n",
		);
	}
}
