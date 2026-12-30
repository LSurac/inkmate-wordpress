<?php
/**
 * The season, a match and a game as parts of the club's own page.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

/**
 * A match opens inside the season's block and a game inside the match's, by the page's address (?inkmate-kampf=…,
 * ?inkmate-partie=…). Only what the block's own season or match lists is opened, so nobody can make this site ask Inkmate for
 * made-up ids.
 */
final class Views {

	const MATCH_PARAMETER = 'inkmate-kampf';
	const GAME_PARAMETER  = 'inkmate-partie';

	/** The matches of a team's season; $season 0 is always the newest one. */
	public static function season( int $team, int $season ): string {
		$chosen = self::chosen_season( $team, $season );
		if ( isset( $chosen['note'] ) ) {
			return $chosen['note'];
		}
		$answer = Read_Api::get( self::season_path( $chosen['team'], $chosen['season'] ) );
		if ( Read_Api::OK !== $answer['state'] ) {
			return self::missing( $answer['state'] );
		}

		$block  = 'inkmate-saison-' . $chosen['team'];
		$season = $answer['data'];
		$opened = self::requested_match();
		if ( in_array( $opened, array_map( 'intval', array_column( $season['fixtures'], 'id' ) ), true ) ) {
			/* translators: %s: the team's name */
			$back  = self::link( array(), $block, '← ' . sprintf( __( 'Back to the season of %s', 'inkmate-partien' ), $season['team']['name'] ) );
			$match = Read_Api::get( 'fixtures/' . $opened );
			if ( Read_Api::OK === $match['state'] ) {
				return self::section( $block, self::match_or_game( $match['data'], $block, $back ) );
			}
		}
		return self::section( $block, self::season_table( $season, $block ) );
	}

	/** One match; $fixture 0 is the team's latest match with games. */
	public static function match( int $fixture, int $team ): string {
		if ( ! $fixture ) {
			$latest = self::latest_match( $team );
			if ( isset( $latest['note'] ) ) {
				return $latest['note'];
			}
			$fixture = $latest['fixture'];
		}
		$answer = Read_Api::get( 'fixtures/' . $fixture );
		if ( Read_Api::OK !== $answer['state'] ) {
			return self::missing( $answer['state'] );
		}
		$block = 'inkmate-kampf-' . $fixture;
		return self::section( $block, self::match_or_game( $answer['data'], $block, '' ) );
	}

	public static function game( string $game ): string {
		if ( ! preg_match( '/^[\w-]{1,64}$/', $game ) ) {
			return self::editors_note( __( 'Choose a game for this block.', 'inkmate-partien' ) );
		}
		$answer = Read_Api::get( 'games/' . $game );
		if ( Read_Api::OK !== $answer['state'] ) {
			return self::missing( $answer['state'] );
		}
		return self::section( 'inkmate-partie-' . $game, self::game_view( $answer['data'], '' ) );
	}

	/** What stands in place of the games: visitors read only what helps them, editors why. */
	public static function missing( string $state ): string {
		switch ( $state ) {
			case Read_Api::UNREACHABLE:
				return self::box( __( 'The games cannot be reached right now.', 'inkmate-partien' ), __( 'Please come back a little later.', 'inkmate-partien' ) );
			case Read_Api::REFUSED:
				return self::editors_note(
					__( 'The key is no longer valid, or the Pro plan has ended. Visitors see nothing here. With a link from Inkmate you can go on showing the games.', 'inkmate-partien' ),
					__( 'Check the key', 'inkmate-partien' )
				);
			case Read_Api::NO_KEY:
				return self::editors_note( __( 'This block needs the key from Inkmate. Visitors see nothing here.', 'inkmate-partien' ), __( 'Enter the key', 'inkmate-partien' ) );
			default:
				return self::editors_note( __( 'Inkmate no longer has what this block shows. Visitors see nothing here. Choose something else or remove the block.', 'inkmate-partien' ) );
		}
	}

	/** Seen only by who may edit pages. */
	public static function editors_note( string $text, string $settings_link = '' ): string {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		$link = $settings_link && current_user_can( 'manage_options' )
			? '<p><a href="' . esc_url( Settings::url() ) . '">' . esc_html( $settings_link ) . '</a></p>'
			: '';
		return '<div class="inkmate inkmate-box is-warning"><p class="inkmate-box-title">' . esc_html__( 'There are no games here right now.', 'inkmate-partien' ) . '</p><p>' . esc_html( $text ) . '</p>' . $link . '</div>';
	}

	public static function season_path( int $team, int $season ): string {
		return 'teams/' . $team . '/seasons/' . $season;
	}

	/** "2026-10-11" as this site's language writes a short date. */
	public static function short_date( string $date ): string {
		$day = date_create_immutable( $date, wp_timezone() );
		/* translators: a short date, see https://www.php.net/manual/datetime.format.php */
		return $day ? wp_date( __( 'Y-m-d', 'inkmate-partien' ), $day->getTimestamp() ) : '';
	}

	// --- What to show -------------------------------------------------------------------------------------------------

	/** The ids of the team and its season, or a note why there are none. */
	private static function chosen_season( int $team, int $season ): array {
		$answer = Read_Api::get( 'teams' );
		if ( Read_Api::OK !== $answer['state'] ) {
			return array( 'note' => self::missing( $answer['state'] ) );
		}
		$teams = $answer['data'];
		if ( ! $team && 1 === count( $teams ) ) {
			$team = (int) $teams[0]['id'];
		}
		if ( ! $team ) {
			return array( 'note' => self::editors_note( __( 'Choose a team for this block.', 'inkmate-partien' ) ) );
		}
		foreach ( $teams as $each ) {
			if ( $team !== (int) $each['id'] ) {
				continue;
			}
			// Inkmate lists the newest season first.
			$ids = array_map( 'intval', array_column( $each['seasons'], 'id' ) );
			if ( ! $season && ! $ids ) {
				return array( 'note' => self::box( $each['name'], __( 'The first game appears here after the first match day.', 'inkmate-partien' ) ) );
			}
			return array(
				'team'   => $team,
				'season' => $season ? $season : $ids[0],
			);
		}
		return array( 'note' => self::missing( Read_Api::GONE ) );
	}

	/** The team's latest match with games in its newest season, or a note. */
	private static function latest_match( int $team ): array {
		$chosen = self::chosen_season( $team, 0 );
		if ( isset( $chosen['note'] ) ) {
			return $chosen;
		}
		$answer = Read_Api::get( self::season_path( $chosen['team'], $chosen['season'] ) );
		if ( Read_Api::OK !== $answer['state'] ) {
			return array( 'note' => self::missing( $answer['state'] ) );
		}
		$latest = null;
		foreach ( $answer['data']['fixtures'] as $fixture ) {
			if ( $fixture['gamesOnline'] > 0 && ( ! $latest || $fixture['date'] > $latest['date'] ) ) {
				$latest = $fixture;
			}
		}
		return $latest
			? array( 'fixture' => (int) $latest['id'] )
			: array( 'note' => self::section( 'inkmate-saison-' . $chosen['team'], self::season_without_games( $answer['data'] ) ) );
	}

	/** The game the address asks for if this match has it, else the match. */
	private static function match_or_game( array $match, string $block, string $back ): string {
		$opened = self::requested_game();
		foreach ( $match['games'] as $game ) {
			if ( $opened === $game['gameId'] ) {
				$opponent = $match['isHome'] ? $match['awayTeam'] : $match['homeTeam'];
				/* translators: %s: the opponent's team */
				$label = '← ' . sprintf( __( 'Back to the match against %s', 'inkmate-partien' ), $opponent );
				return self::game_view( $game, self::link( $back ? array( self::MATCH_PARAMETER => $match['id'] ) : array(), $block, $label ) );
			}
		}
		return self::match_view( $match, $block, $back );
	}

	// The two parameters only choose what a public page shows, so they carry no nonce.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended

	private static function requested_match(): int {
		return isset( $_GET[ self::MATCH_PARAMETER ] ) && is_string( $_GET[ self::MATCH_PARAMETER ] ) ? absint( $_GET[ self::MATCH_PARAMETER ] ) : 0;
	}

	private static function requested_game(): string {
		return isset( $_GET[ self::GAME_PARAMETER ] ) && is_string( $_GET[ self::GAME_PARAMETER ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::GAME_PARAMETER ] ) ) : '';
	}

	// phpcs:enable

	// --- The season ---------------------------------------------------------------------------------------------------

	private static function season_table( array $season, string $block ): string {
		$fixtures = $season['fixtures'];
		if ( ! array_filter( $fixtures, array( __CLASS__, 'has_something_to_show' ) ) ) {
			return self::season_without_games( $season );
		}
		usort(
			$fixtures,
			static function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);
		$rows = '';
		foreach ( $fixtures as $fixture ) {
			$own   = '<strong>' . esc_html( $season['team']['name'] ) . '</strong>';
			$other = esc_html( $fixture['opponent'] );
			$rows .= '<tr role="row">'
				. self::cell( 'round', null === $fixture['round'] ? '' : '<span class="inkmate-only-narrow">' . esc_html__( 'Round', 'inkmate-partien' ) . ' </span>' . esc_html( $fixture['round'] ) )
				. self::cell( 'date', esc_html( self::short_date( $fixture['date'] ) ) )
				. self::cell( 'teams', $fixture['isHome'] ? "$own – $other" : "$other – $own" )
				. self::cell( 'result', esc_html( null === $fixture['result'] ? '–' : $fixture['result'] ) )
				. self::cell( 'games', self::games_of( $fixture, $block ) )
				. '</tr>';
		}
		return '<h2 class="inkmate-title">' . esc_html( self::season_title( $season ) ) . '</h2>'
			. self::table(
				'inkmate-season',
				array(
					'round'  => __( 'Round', 'inkmate-partien' ),
					'date'   => __( 'Date', 'inkmate-partien' ),
					'teams'  => __( 'Fixture', 'inkmate-partien' ),
					'result' => __( 'Result', 'inkmate-partien' ),
					'games'  => __( 'Games', 'inkmate-partien' ),
				),
				$rows
			);
	}

	private static function has_something_to_show( array $fixture ): bool {
		return $fixture['gamesOnline'] > 0 || null !== $fixture['result'] || null !== $fixture['updatedAt'];
	}

	private static function season_without_games( array $season ): string {
		$dates = array_filter(
			array_column( $season['fixtures'], 'date' ),
			static function ( $date ) {
				return $date >= wp_date( 'Y-m-d' );
			}
		);
		$text  = $dates && count( $dates ) === count( $season['fixtures'] )
			/* translators: %s: a date */
			? sprintf( __( 'The first game appears here after the first match day on %s.', 'inkmate-partien' ), self::short_date( min( $dates ) ) )
			: __( 'No games have been published yet.', 'inkmate-partien' );
		return '<div class="inkmate-box"><p class="inkmate-box-title">' . esc_html( self::season_title( $season ) ) . '</p><p>' . esc_html( $text ) . '</p></div>';
	}

	private static function season_title( array $season ): string {
		/* translators: %s: a season such as 2026/27 */
		$name = sprintf( __( 'Season %s', 'inkmate-partien' ), $season['season']['name'] );
		return $season['league'] ? $season['league'] . ' · ' . $name : $name;
	}

	/** "7 games, 1 forfeit", linked to the match; or why there are none. */
	private static function games_of( array $fixture, string $block ): string {
		$online   = (int) $fixture['gamesOnline'];
		$forfeits = (int) $fixture['forfeits'];
		$played   = (int) $fixture['boardCount'] - $forfeits;
		// A match without a public game may still have published ones: a minor's, for example.
		if ( ! $online && null === $fixture['result'] && null === $fixture['updatedAt'] ) {
			return '<span class="inkmate-soft">' . ( $fixture['date'] >= wp_date( 'Y-m-d' ) ? esc_html__( 'not played yet', 'inkmate-partien' ) : esc_html__( 'no games yet', 'inkmate-partien' ) ) . '</span>';
		}
		if ( ! $online ) {
			return self::link( array( self::MATCH_PARAMETER => $fixture['id'] ), $block, $played <= 0 ? __( 'forfeited', 'inkmate-partien' ) : __( 'no public games', 'inkmate-partien' ) );
		}
		$text = $online < $played
			/* translators: 1: the published games, 2: all games of the match */
			? sprintf( __( '%1$d of %2$d games', 'inkmate-partien' ), $online, $played )
			/* translators: %d: a number of games */
			: sprintf( _n( '%d game', '%d games', $online, 'inkmate-partien' ), $online );
		if ( $forfeits ) {
			/* translators: %d: a number of boards decided without a game */
			$text .= ', ' . sprintf( _n( '%d forfeit', '%d forfeits', $forfeits, 'inkmate-partien' ), $forfeits );
		}
		return self::link( array( self::MATCH_PARAMETER => $fixture['id'] ), $block, $text );
	}

	// --- The match ----------------------------------------------------------------------------------------------------

	private static function match_view( array $match, string $block, string $back ): string {
		$about = array_filter( array( $match['league'], self::round_text( $match['round'] ), self::short_date( $match['date'] ) ) );
		$html  = ( $back ? '<p class="inkmate-back">' . $back . '</p>' : '' )
			. '<p class="inkmate-about">' . esc_html( implode( ' · ', $about ) ) . '</p>'
			. '<h2 class="inkmate-title">' . esc_html( $match['homeTeam'] . ' – ' . $match['awayTeam'] ) . '</h2>'
			. ( null === $match['result'] ? '' : '<p class="inkmate-score">' . esc_html( $match['result'] ) . '</p>' );

		if ( $match['report'] ) {
			$html .= self::report( $match['report'] );
		}
		return $html . '<h3 class="inkmate-subtitle">' . esc_html__( 'Boards', 'inkmate-partien' ) . '</h3>' . self::boards( $match, $block, '' !== $back );
	}

	private static function report( array $report ): string {
		$html = '<h3 class="inkmate-subtitle">' . esc_html( $report['title'] ) . '</h3>';
		foreach ( preg_split( '/\R+/', trim( $report['text'] ) ) as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		$is_ai = $report['fromAiDraft'];
		return '<div class="inkmate-report"' . ( $is_ai ? ' data-ai-generated="true"' : '' ) . '>' . $html
			. ( $is_ai ? '<p class="inkmate-soft">' . esc_html__( 'Written with AI assistance.', 'inkmate-partien' ) . '</p>' : '' )
			. '</div>';
	}

	/** The published games, the ones out of public and the forfeits, by board. */
	private static function boards( array $match, string $block, bool $in_season ): string {
		$rows = array();
		foreach ( $match['games'] as $game ) {
			$target                 = array( self::GAME_PARAMETER => $game['gameId'] );
			$target                 = $in_season ? array( self::MATCH_PARAMETER => $match['id'] ) + $target : $target;
			$rows[ $game['board'] ] = self::cell( 'white', esc_html( $game['white'] ) )
				. self::cell( 'black', esc_html( $game['black'] ) )
				. self::cell( 'result', esc_html( self::result_text( $game['result'] ) ) )
				/* translators: %d: a board number */
				. self::cell( 'games', self::link( $target, $block, __( 'Replay', 'inkmate-partien' ), sprintf( __( 'Replay the game on board %d', 'inkmate-partien' ), $game['board'] ) ) );
		}
		foreach ( $match['withdrawn'] as $game ) {
			$rows[ $game['board'] ] = '<td role="cell" class="inkmate-white inkmate-soft" colspan="4">' . esc_html__( 'Game not public', 'inkmate-partien' ) . '</td>';
		}
		foreach ( $match['forfeits'] as $forfeit ) {
			$nobody                    = __( 'no player', 'inkmate-partien' );
			$rows[ $forfeit['board'] ] = self::cell( 'white', esc_html( $forfeit['white'] ?? $nobody ) )
				. self::cell( 'black', esc_html( $forfeit['black'] ?? $nobody ) )
				. self::cell( 'result', esc_html( self::result_text( $forfeit['result'] ) ) )
				. self::cell( 'games', '<span class="inkmate-soft">' . esc_html__( 'forfeited', 'inkmate-partien' ) . '</span>' );
		}
		ksort( $rows );
		$body = '';
		foreach ( $rows as $board => $cells ) {
			$body .= '<tr role="row">' . self::cell( 'board', (string) (int) $board ) . $cells . '</tr>';
		}
		return self::table(
			'inkmate-boards',
			array(
				'board'  => __( 'Board', 'inkmate-partien' ),
				'white'  => __( 'White', 'inkmate-partien' ),
				'black'  => __( 'Black', 'inkmate-partien' ),
				'result' => __( 'Result', 'inkmate-partien' ),
				'games'  => __( 'Game', 'inkmate-partien' ),
			),
			$body
		);
	}

	// --- The game -----------------------------------------------------------------------------------------------------

	private static function game_view( array $game, string $back ): string {
		wp_enqueue_script_module( 'inkmate-partien-viewer' );
		$pgn     = Pgn::parse( $game['pgn'] );
		$tags    = $pgn['tags'] + array_fill_keys( array( 'Date', 'Round', 'Opening', 'ECO' ), '' );
		$date    = preg_match( '/^\d{4}\.\d\d\.\d\d$/', $tags['Date'] ) ? self::short_date( str_replace( '.', '-', $tags['Date'] ) ) : '';
		$about   = array_filter( array( __( 'Board', 'inkmate-partien' ) . ' ' . (int) $game['board'], self::round_text( ctype_digit( $tags['Round'] ) ? $tags['Round'] : null ), $date ) );
		$opening = $tags['Opening'] ? ' · ' . $tags['Opening'] . ( $tags['ECO'] ? ' (' . $tags['ECO'] . ')' : '' ) : '';

		return ( $back ? '<p class="inkmate-back">' . $back . '</p>' : '' )
			. '<p class="inkmate-about">' . esc_html( implode( ' · ', $about ) ) . '</p>'
			. '<h2 class="inkmate-title">' . esc_html( $game['white'] . ' – ' . $game['black'] ) . '</h2>'
			. '<p class="inkmate-opening"><strong>' . esc_html( self::result_text( $game['result'] ) ) . '</strong>' . esc_html( $opening ) . '</p>'
			. self::viewer( $pgn, (bool) $game['aiComments'] );
	}

	/** The moves and comments as text; the script adds the board and shows one comment at a time. */
	private static function viewer( array $pgn, bool $ai_comments ): string {
		$moves = $pgn['moves'];
		$list  = '';
		$notes = '';
		foreach ( $moves as $index => $move ) {
			$look   = self::look( $move['class'] );
			$san    = Pgn::in_site_notation( $move['san'] );
			$number = intdiv( $index, 2 ) + 1;
			$ply    = $index + 1;
			$list  .= 0 === $index % 2 ? '<li><span class="inkmate-number">' . $number . '.</span>' : '';
			$list  .= '<span class="inkmate-move" data-ply="' . $ply . '">' . esc_html( $san . $look['sign'] ) . '</span>';
			$list  .= 1 === $index % 2 || count( $moves ) === $ply ? '</li>' : '';

			$title  = $number . ( 0 === $index % 2 ? '. ' : '… ' ) . $san . ( $look['label'] ? ' · ' . $look['label'] : '' );
			$notes .= '<div class="inkmate-note' . ( $move['text'] ? '' : ' is-plain' ) . '" data-ply="' . $ply . '"' . ( $ai_comments && $move['text'] ? ' data-ai-generated="true"' : '' ) . '><p class="inkmate-note-title">' . esc_html( $title ) . '</p>'
				. ( $move['text'] ? '<p>' . esc_html( $move['text'] ) . '</p>' : '' )
				. ( $move['text'] && $ai_comments ? '<p class="inkmate-soft">' . esc_html__( 'AI comment', 'inkmate-partien' ) . '</p>' : '' )
				. '</div>';
		}
		$rest  = $pgn['rest_unreadable'] ? '<p class="inkmate-soft inkmate-rest">' . esc_html__( 'The rest is unreadable', 'inkmate-partien' ) . '</p>' : '';
		$texts = array(
			'board'    => __( 'Chess board, use the arrow keys to replay the game', 'inkmate-partien' ),
			'first'    => __( 'To the start', 'inkmate-partien' ),
			'previous' => __( 'One move back', 'inkmate-partien' ),
			'next'     => __( 'One move forward', 'inkmate-partien' ),
			'last'     => __( 'To the end', 'inkmate-partien' ),
			'flip'     => __( 'Turn the board', 'inkmate-partien' ),
		);
		return '<div class="inkmate-viewer" data-moves="' . esc_attr( wp_json_encode( array_column( $moves, 'san' ) ) ) . '" data-texts="' . esc_attr( wp_json_encode( $texts ) ) . '">'
			. '<div class="inkmate-stage"></div>'
			. '<div class="inkmate-side"><div class="inkmate-notes" aria-live="polite">' . $notes . '</div><ol class="inkmate-moves">' . $list . '</ol>' . $rest . '</div>'
			. '</div>';
	}

	/** The usual sign and the name of the engine's class of a move, as in Inkmate. */
	private static function look( string $move_class ): array {
		$looks = array(
			'book'       => array( '', __( 'Theory', 'inkmate-partien' ) ),
			'brilliant'  => array( '!!', __( 'Brilliant', 'inkmate-partien' ) ),
			'great'      => array( '!', __( 'Great', 'inkmate-partien' ) ),
			'best'       => array( '', __( 'Best move', 'inkmate-partien' ) ),
			'excellent'  => array( '', __( 'Excellent', 'inkmate-partien' ) ),
			'good'       => array( '', __( 'Good', 'inkmate-partien' ) ),
			'inaccuracy' => array( '?!', __( 'Inaccuracy', 'inkmate-partien' ) ),
			'miss'       => array( '✕', __( 'Missed chance', 'inkmate-partien' ) ),
			'mistake'    => array( '?', __( 'Mistake', 'inkmate-partien' ) ),
			'blunder'    => array( '??', __( 'Blunder', 'inkmate-partien' ) ),
		);
		$look  = $looks[ $move_class ] ?? array( '', '' );
		return array(
			'sign'  => $look[0],
			'label' => $look[1],
		);
	}

	// --- Parts --------------------------------------------------------------------------------------------------------

	private static function section( string $id, string $content ): string {
		$credit = Options::shows_credit()
			? '<p class="inkmate-credit"><a href="https://inkmate.eu/">' . esc_html__( 'Read with Inkmate', 'inkmate-partien' ) . '</a></p>'
			: '';
		return '<div class="inkmate" id="' . esc_attr( $id ) . '">' . $content . $credit . '</div>';
	}

	private static function box( string $title, string $text ): string {
		return '<div class="inkmate inkmate-box"><p class="inkmate-box-title">' . esc_html( $title ) . '</p><p>' . esc_html( $text ) . '</p></div>';
	}

	/** The roles keep it a table for screen readers where the narrow layout turns the rows into grids. */
	private static function table( string $css_class, array $columns, string $rows ): string {
		$head = '';
		foreach ( $columns as $name => $title ) {
			$head .= '<th role="columnheader" scope="col" class="inkmate-' . esc_attr( $name ) . '">' . esc_html( $title ) . '</th>';
		}
		return '<table role="table" class="' . esc_attr( $css_class ) . '"><thead role="rowgroup"><tr role="row">' . $head . '</tr></thead><tbody role="rowgroup">' . $rows . '</tbody></table>';
	}

	/** $html is escaped by the caller. */
	private static function cell( string $name, string $html ): string {
		return '<td role="cell" class="inkmate-' . esc_attr( $name ) . '">' . $html . '</td>';
	}

	/** A link to this page with the given parameters, down to the block. */
	private static function link( array $parameters, string $block, string $text, string $label = '' ): string {
		$page = remove_query_arg( array( self::MATCH_PARAMETER, self::GAME_PARAMETER ) );
		return '<a href="' . esc_url( add_query_arg( $parameters, $page ) . '#' . $block ) . '"' . ( $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '>' . esc_html( $text ) . '</a>';
	}

	private static function round_text( $round ): string {
		/* translators: %s: the number of a league round */
		return null === $round ? '' : sprintf( __( 'Round %s', 'inkmate-partien' ), $round );
	}

	/** "1/2-1/2" as "½ : ½", "+:-" as "+ : −". */
	private static function result_text( ?string $result ): string {
		if ( null === $result || '*' === $result ) {
			return '–';
		}
		$sides = false === strpos( $result, ':' ) ? explode( '-', $result, 2 ) : explode( ':', $result, 2 );
		return str_replace( array( '1/2', '-' ), array( '½', '−' ), implode( ' : ', $sides ) );
	}
}
