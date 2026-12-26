/**
 * Stands in for Inkmate's read API v1 (https://app.inkmate.eu/en/developers) with a made-up club.
 * GET /control?state=ok|down|refused|withdrawn changes what it answers; GET /log lists the requests since the last look.
 */
import { createHash } from 'node:crypto';
import { createServer } from 'node:http';

const KEY = 'imk_local-test-key';
const MOVES = ( 'e4 book|e5 book|Nf3 book|d6 book Die Philidor-Verteidigung: solide, aber etwas passiv.|d4 best|Bg4 inaccuracy Der Läufer verlässt die Deckung von b7 zu früh.|' +
	'dxe5 best|Bxf3 good|Qxf3 best|dxe5 good|Bc4 best|Nf6 mistake Schwarz übersieht den Doppelangriff auf f7 und b7.|Qb3 great Die Dame greift f7 und b7 zugleich an.|Qe7 good|Nc3 excellent|c6 good|' +
	'Bg5 excellent|b5 blunder Der Bauernzug öffnet Linien gegen den eigenen König.|Nxb5 great|cxb5 good|Bxb5+ best|Nbd7 best|O-O-O best|Rd8 good|Rxd7 brilliant|Rxd7 best|Rd1 best|Qe6 good|Bxd7+ best|Nxd7 good|' +
	'Qb8+ brilliant Das Damenopfer entscheidet: Schwarz muss auf b8 schlagen, dann setzt der Turm auf d8 matt. Der Läufer auf g5 deckt das Feld.|Nxb8 best|Rd8# best' )
	.split( '|' ).map( ( move ) => {
		const [ san, quality, ...text ] = move.split( ' ' );
		return { san, quality, text: text.join( ' ' ) };
	} );

const names = [
	[ 'Daniel Probst', 'Anna Beispiel', '0-1' ],
	[ 'Jonas Muster', 'Spieler von SF Beispielheim 1', '1-0' ],
	[ 'Karin Vorlage', 'Peter Musterfrau', '1/2-1/2' ],
	[ 'Eva Exempel', 'Spieler von SF Beispielheim 1', '1-0' ],
	[ 'Rolf Testmann', 'Spieler von SC Musterstadt 1', '1-0' ],
	null,
	null,
	[ 'Lena Probe', 'Spieler von SF Beispielheim 1', '1-0' ],
];

let state = 'ok';
let requests = [];

function pgnOf( board, white, black, result ) {
	const text = MOVES.map( ( { san, quality, text: comment }, index ) =>
		( index % 2 ? '' : `${ index / 2 + 1 }. ` ) + `${ san } {[%eval 0.30] [%class ${ quality }] [%cpl 0] [%best Nc6]${ comment ? ' ' + comment : '' }}` ).join( ' ' );
	return `[Event "Landesliga"]\n[Site "?"]\n[Date "2026.10.11"]\n[Round "1"]\n[White "${ white }"]\n[Black "${ black }"]\n[Result "${ result }"]\n[Board "${ board }"]\n` +
		`[ECO "C41"]\n[Opening "Philidor-Verteidigung"]\n[Annotator "Inkmate (KI-Kommentare)"]\n\n${ text } ${ result }\n`;
}

function match() {
	const games = names.flatMap( ( each, index ) => each ? [ {
		board: index + 1, gameId: 'Game' + ( index + 1 ) + 'AAAAAAAAAAAAAAAAA', white: each[ 0 ], black: each[ 1 ], result: each[ 2 ], version: 1,
		publishedAt: '2026-10-12T18:00:00+00:00', pgn: pgnOf( index + 1, ...each ), aiComments: true,
	} ] : [] ).filter( ( game ) => state !== 'withdrawn' || game.board !== 2 );
	return {
		id: 4711, date: '2026-10-11', round: 1, league: 'Landesliga', season: '2026/27', homeTeam: 'SC Musterstadt 1', awayTeam: 'SF Beispielheim 1', isHome: true, result: '5 : 3', games,
		report: { title: 'Starker Auftakt: 5 : 3 gegen Beispielheim', text: 'Nach drei Stunden stand es schon 3½ : ½. Anna Beispiel gewann an Brett 1 mit Schwarz, Jonas Muster setzte an Brett 2 mit einem Damenopfer matt.\nBeispielheim kam an den hinteren Brettern noch einmal heran. Lena Probe machte an Brett 8 den Sieg perfekt.', gameOfTheDay: 2, fromAiDraft: true },
		withdrawn: [ ...( state === 'withdrawn' ? [ { board: 2, gameId: 'Game2AAAAAAAAAAAAAAAAA' } ] : [] ), { board: 6, gameId: 'Game6AAAAAAAAAAAAAAAAA' } ],
		forfeits: [ { board: 7, white: 'Uwe Beispielsen', black: null, result: '+:-' } ],
	};
}

/** Like Inkmate, gamesOnline counts public games only: a match with updatedAt and none online has games nobody may see. */
const fixture = ( id, date, round, isHome, opponent, result, gamesOnline, forfeits = 0 ) =>
	( { id, date, round, isHome, opponent, result, gamesOnline, boardCount: 8, updatedAt: date < '2099' ? '2026-12-13T18:00:00+00:00' : null, forfeits } );

function answer( path ) {
	const seasons = [ { id: 12, name: '2026/27', league: 'Landesliga' }, { id: 11, name: '2025/26', league: 'Bezirksliga' } ];
	switch ( path ) {
		case 'teams':
			return [ { id: 3, name: 'SC Musterstadt 1', seasons }, { id: 4, name: 'SC Musterstadt 2', seasons: [ { id: 12, name: '2026/27', league: null } ] }, { id: 5, name: 'SC Musterstadt 3', seasons: [] } ];
		case 'teams/3/seasons/12':
			return { team: { id: 3, name: 'SC Musterstadt 1' }, season: { id: 12, name: '2026/27' }, league: 'Landesliga', fixtures: [
				fixture( 4716, '2099-02-07', 6, false, 'SK Testhausen 1', null, 0 ), fixture( 4715, '2099-01-17', 5, true, 'SG Mustertal 1', null, 0 ),
				fixture( 4714, '2026-12-13', 4, false, 'TSV Beispielau 1', null, 6 ), fixture( 4713, '2026-11-29', 3, true, 'SK Probstadt 1', '4 : 4', 0 ),
				fixture( 4712, '2026-11-08', 2, false, 'SV Testingen 2', '4½ : 3½', 8 ), fixture( 4711, '2026-10-11', 1, true, 'SF Beispielheim 1', '5 : 3', state === 'withdrawn' ? 5 : 6, 1 ) ] };
		case 'teams/3/seasons/11':
			return { team: { id: 3, name: 'SC Musterstadt 1' }, season: { id: 11, name: '2025/26' }, league: 'Bezirksliga', fixtures: [] };
		case 'teams/4/seasons/12':
			return { team: { id: 4, name: 'SC Musterstadt 2' }, season: { id: 12, name: '2026/27' }, league: null, fixtures: [ fixture( 4801, '2099-10-11', 1, true, 'SF Beispielheim 2', null, 0 ) ] };
		case 'fixtures/4711':
			return match();
	}
	const game = match().games.find( ( { gameId } ) => path === 'games/' + gameId );
	return game && { ...game, fixtureId: 4711, analysis: { moves: [], initialScore: 20 } };
}

createServer( ( request, response ) => {
	const url = new URL( request.url, 'http://inkmate' );
	const send = ( status, body = '', headers = {} ) => response.writeHead( status, { 'Content-Type': 'application/json', ...headers } ).end( body );
	if ( url.pathname === '/control' ) {
		state = url.searchParams.get( 'state' );
		return send( 200, JSON.stringify( { state } ) );
	}
	if ( url.pathname === '/log' ) {
		send( 200, JSON.stringify( requests ) );
		requests = [];
		return;
	}
	if ( url.pathname.includes( '/embed/' ) ) {
		return send( 200, '<body style="margin:0;height:420px;background:#eef">Embed<script>parent.postMessage({type:"inkmate-embed-height",height:420},"*")</script></body>', { 'Content-Type': 'text/html' } );
	}
	requests.push( { path: url.pathname, agent: request.headers[ 'user-agent' ], etag: request.headers[ 'if-none-match' ] ?? null } );
	if ( state === 'down' ) {
		return send( 503 );
	}
	if ( state === 'refused' || request.headers[ 'x-api-key' ] !== KEY ) {
		return send( 401 );
	}
	const data = answer( url.pathname.replace( '/api/v1/', '' ) );
	if ( ! data ) {
		return send( 404 );
	}
	const body = JSON.stringify( data );
	const etag = '"' + createHash( 'sha256' ).update( body ).digest( 'hex' ).slice( 0, 16 ) + '"';
	return request.headers[ 'if-none-match' ] === etag ? send( 304, '', { ETag: etag } ) : send( 200, body, { ETag: etag } );
} ).listen( 8098 );
