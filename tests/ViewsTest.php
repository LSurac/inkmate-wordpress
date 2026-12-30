<?php

use Inkmate\Partien\Options;
use Inkmate\Partien\Pgn;
use Inkmate\Partien\Views;

final class ViewsTest extends PluginTestCase {

	private function text( string $html ): string {
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ) ) ) );
	}

	public function test_season_lists_the_matches_from_the_first_round_on(): void {
		$html = Views::season( 3, 0 );
		$this->assertStringContainsString( 'Landesliga · Saison 2026/27', $html );
		$this->assertLessThan( strpos( $html, '08.11.2026' ), strpos( $html, '11.10.2026' ) );
		$this->assertStringContainsString( 'inkmate-kampf=4711#inkmate-saison-3', $html );
	}

	/** @dataProvider fixtures */
	public function test_season_says_what_a_match_has( array $changes, string $expected ): void {
		$this->inkmate['teams/3/seasons/12'][1] = self::season( array( self::fixture( 4711, '2026-10-11' ), self::fixture( 1, '2026-11-08', $changes ) ) );
		$this->assertStringContainsString( $expected, $this->text( Views::season( 3, 0 ) ) );
	}

	public static function fixtures(): array {
		return array(
			array( array( 'gamesOnline' => 7, 'forfeits' => 1 ), '7 Partien, 1 kampflos' ),
			array( array( 'gamesOnline' => 6, 'result' => null ), '6 von 8 Partien' ),
			array( array( 'gamesOnline' => 1, 'boardCount' => 1 ), ' 1 Partie' ),
			array( array( 'gamesOnline' => 0, 'forfeits' => 8, 'updatedAt' => null ), ': 3 kampflos' ),
			array( array( 'gamesOnline' => 0, 'forfeits' => 1 ), ': 3 keine öffentlichen Partien' ),
			array( array( 'gamesOnline' => 0, 'result' => null ), '– keine öffentlichen Partien' ),
			array( array( 'gamesOnline' => 0, 'result' => null, 'updatedAt' => null, 'date' => '2099-01-01' ), 'noch nicht gespielt' ),
			array( array( 'gamesOnline' => 0, 'result' => null, 'updatedAt' => null, 'date' => '2026-01-01' ), 'noch keine Partien' ),
			array( array( 'isHome' => false ), 'SF Beispielheim 1 – SC Musterstadt 1' ),
		);
	}

	public function test_season_before_its_first_match_day_names_the_day(): void {
		$this->inkmate['teams/3/seasons/12'][1] = self::season( array( self::fixture( 1, '2099-10-11', array( 'gamesOnline' => 0, 'result' => null, 'updatedAt' => null ) ) ) );
		$this->assertStringContainsString( 'nach dem ersten Spieltag am 11.10.2099', Views::season( 3, 0 ) );
	}

	public function test_season_opens_its_match_and_the_matchs_game(): void {
		$_GET = array( 'inkmate-kampf' => '4711' );
		$html = Views::season( 3, 0 );
		$this->assertStringContainsString( 'Zur Saison von SC Musterstadt 1', $html );
		$this->assertStringContainsString( 'SC Musterstadt 1 – SF Beispielheim 1', $html );

		$_GET['inkmate-partie'] = self::GAME;
		$html                   = Views::season( 3, 0 );
		$this->assertStringContainsString( 'Zum Kampf gegen SF Beispielheim 1', $html );
		$this->assertStringContainsString( 'Philidor-Verteidigung (C41)', $html );
	}

	public function test_season_never_asks_for_a_match_it_does_not_list(): void {
		$_GET = array( 'inkmate-kampf' => '99999' );
		$this->assertStringContainsString( 'Landesliga · Saison 2026/27', Views::season( 3, 0 ) );
		$this->assertNotContains( 'fixtures/99999', $this->paths() );
	}

	public function test_match_lists_games_withdrawn_ones_and_forfeits_by_board(): void {
		$text = $this->text( Views::match( 4711, 0 ) );
		$this->assertStringContainsString( '1 Partie nicht öffentlich 2 Jonas Muster Spieler von SF Beispielheim 1 ½ : ½ Nachspielen 3 Uwe Beispielsen kein Spieler + : − kampflos', $text );
	}

	public function test_match_of_a_team_is_the_latest_with_games(): void {
		$this->inkmate['fixtures/4712'] = array( 200, self::match( array( 'id' => 4712 ) ) );
		Views::match( 0, 3 );
		$this->assertContains( 'fixtures/4712', $this->paths() );
	}

	public function test_match_marks_a_report_from_an_ai_draft(): void {
		$report                            = array( 'title' => 'Auftakt', 'text' => "Eins.\nZwei.", 'gameOfTheDay' => null, 'fromAiDraft' => true );
		$this->inkmate['fixtures/4711'][1] = self::match( array( 'report' => $report ) );
		$html                              = Views::match( 4711, 0 );
		$this->assertStringContainsString( '<p>Eins.</p><p>Zwei.</p>', $html );
		$this->assertStringContainsString( 'Mit KI-Unterstützung erstellt.', $html );
		$this->assertStringContainsString( 'data-ai-generated="true"', $html );

		$this->inkmate['fixtures/4711'][1]['report']['fromAiDraft'] = false;
		Inkmate\Partien\Copies::delete_all();
		$this->assertStringNotContainsString( 'KI-Unterstützung', Views::match( 4711, 0 ) );
	}

	public function test_game_shows_german_moves_signs_and_marked_comments(): void {
		$html = Views::game( self::GAME );
		$this->assertStringContainsString( '>Sf3!</span>', $html );
		$this->assertStringContainsString( '2… f6 · Fehler', $html );
		$this->assertStringContainsString( 'KI-Kommentar', $html );
		$this->assertStringContainsString( '[&quot;e4&quot;,&quot;e5&quot;,&quot;Nf3&quot;,&quot;f6&quot;]', $html );
		$this->assertStringNotContainsString( '%tactic', $html );
	}

	public function test_game_with_an_unreadable_rest_keeps_the_last_moves_comment_and_marks_the_rest_as_no_comment(): void {
		$pgn = str_replace( ' 1/2-1/2', ' {Rest unleserlich} 1/2-1/2', self::match_game()['pgn'] );
		$this->inkmate[ 'games/' . self::GAME ][1]['pgn'] = $pgn;
		$html = Views::game( self::GAME );
		$this->assertStringContainsString( '2… f6 · Fehler', $html );
		$this->assertStringContainsString( 'Schwächt den König.', $html );
		$this->assertStringContainsString( '</ol><p class="inkmate-soft inkmate-rest">Rest unleserlich</p>', $html );
	}

	public function test_game_with_an_unreadable_rest_before_its_analysis_has_no_ai_comment(): void {
		$this->inkmate[ 'games/' . self::GAME ][1]['pgn'] = "[Event \"Landesliga\"]\n\n1. e4 e5 {Rest unleserlich} *\n";
		$html = Views::game( self::GAME );
		$this->assertStringContainsString( 'inkmate-rest', $html );
		$this->assertStringNotContainsString( 'KI-Kommentar', $html );
	}

	public function test_game_read_to_its_end_says_nothing_about_a_rest(): void {
		$this->assertStringNotContainsString( 'inkmate-rest', Views::game( self::GAME ) );
	}

	public function test_views_escape_what_inkmate_sends(): void {
		$bad                               = '<script>alert(1)</script>';
		$this->inkmate['fixtures/4711'][1] = self::match( array( 'homeTeam' => $bad, 'league' => $bad, 'games' => array( self::match_game( array( 'white' => $bad ) ) ), 'report' => array( 'title' => $bad, 'text' => $bad, 'gameOfTheDay' => null, 'fromAiDraft' => false ) ) );
		$this->assertStringNotContainsString( '<script', Views::match( 4711, 0 ) );
		$this->assertStringContainsString( 'Greift &lt;b&gt;e5&lt;/b&gt; an.', Views::game( self::GAME ) );
	}

	/** @dataProvider troubles */
	public function test_visitors_read_nothing_about_the_clubs_troubles( $answer, bool $visitors_read_something ): void {
		$this->inkmate = array( '*' => $answer );
		$this->assertSame( $visitors_read_something, '' !== Views::season( 3, 0 ) );
		$this->as_editor();
		$this->assertStringContainsString( 'inkmate-box', Views::season( 3, 0 ) );
	}

	public static function troubles(): array {
		return array(
			'refused' => array( array( 403, null ), false ),
			'gone'    => array( array( 404, null ), false ),
			'down'    => array( array( 500, null ), true ),
		);
	}

	public function test_credit_shows_only_when_the_club_wants_it(): void {
		$this->assertStringNotContainsString( 'Mit Inkmate gelesen', Views::season( 3, 0 ) );
		Options::save( Options::CREDIT, '1' );
		$this->assertStringContainsString( 'Mit Inkmate gelesen', Views::season( 3, 0 ) );
	}

	public function test_pgn_reads_castling_promotion_and_a_game_without_comments(): void {
		$game = Pgn::parse( "[White \"A \\\"B\\\" C\"]\n\n1. O-O e8=Q+ 2. O-O-O# Nbxd7 1-0\n" );
		$this->assertSame( array( 'O-O', 'e8=Q+', 'O-O-O#', 'Nbxd7' ), array_column( $game['moves'], 'san' ) );
		$this->assertSame( 'A "B" C', $game['tags']['White'] );
		$this->assertSame( 'e8=D+', Pgn::in_site_notation( 'e8=Q+' ) );
		$this->assertSame( array(), Pgn::parse( '' )['moves'] );
	}
}
