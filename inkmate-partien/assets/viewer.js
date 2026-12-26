/** Adds the board to a game: the moves and comments are already on the page (class-views.php). */
import { Chess } from './chess-1.4.0/chess.js';

const FILES = 'abcdefgh';
const ICONS = { first: 'M6 5v14M18 5l-8 7 8 7', previous: 'M15 5l-8 7 8 7', next: 'M9 5l8 7-8 7', last: 'M18 5v14M6 5l8 7-8 7' };

/** The position after every ply, the start first: the pieces by square ("e4" to "wP") and the squares of the move. */
function positionsOf( sans ) {
	const chess = new Chess();
	const positions = [ { pieces: piecesOf( chess ), from: '', to: '' } ];
	for ( const san of sans ) {
		try {
			const { from, to } = chess.move( san );
			positions.push( { pieces: piecesOf( chess ), from, to } );
		} catch {
			break;
		}
	}
	return positions;
}

function piecesOf( chess ) {
	return new Map( chess.board().flat().filter( Boolean ).map( ( { square, color, type } ) => [ square, color + type.toUpperCase() ] ) );
}

function startViewer( viewer ) {
	const texts = JSON.parse( viewer.dataset.texts );
	const positions = positionsOf( JSON.parse( viewer.dataset.moves ) );
	const notes = Array.from( viewer.querySelectorAll( '.inkmate-note' ) );
	const list = viewer.querySelector( '.inkmate-moves' );
	const stage = viewer.querySelector( '.inkmate-stage' );
	let ply = 0;
	let isFlipped = false;

	const board = document.createElement( 'div' );
	board.className = 'inkmate-chessboard';
	board.tabIndex = 0;
	board.setAttribute( 'role', 'group' );
	board.setAttribute( 'aria-label', texts.board );

	const controls = document.createElement( 'div' );
	controls.className = 'inkmate-controls';
	const buttons = {
		first: iconButton( ICONS.first, texts.first, () => show( 0 ) ),
		previous: iconButton( ICONS.previous, texts.previous, () => show( ply - 1 ) ),
		next: iconButton( ICONS.next, texts.next, () => show( ply + 1 ) ),
		last: iconButton( ICONS.last, texts.last, () => show( positions.length - 1 ) ),
		flip: button( texts.flip, () => {
			isFlipped = ! isFlipped;
			show( ply );
		} ),
	};
	controls.append( ...Object.values( buttons ) );
	stage.append( board, controls );

	const moves = Array.from( list.querySelectorAll( '.inkmate-move' ), ( text ) => {
		const move = button( text.textContent, () => show( Number( text.dataset.ply ) ) );
		move.className = 'inkmate-move';
		move.dataset.ply = text.dataset.ply;
		text.replaceWith( move );
		return move;
	} );

	viewer.addEventListener( 'keydown', ( event ) => {
		const target = { ArrowLeft: ply - 1, ArrowRight: ply + 1, Home: 0, End: positions.length - 1 }[ event.key ];
		if ( target !== undefined && ! event.altKey && ! event.ctrlKey && ! event.metaKey ) {
			event.preventDefault();
			show( target );
		}
	} );

	function show( wanted ) {
		ply = Math.max( 0, Math.min( wanted, positions.length - 1 ) );
		drawBoard( board, positions[ ply ], isFlipped );
		notes.forEach( ( note ) => note.classList.toggle( 'is-current', Number( note.dataset.ply ) === ply ) );
		moves.forEach( ( move ) => {
			const isCurrent = Number( move.dataset.ply ) === ply;
			move.classList.toggle( 'is-current', isCurrent );
			move.toggleAttribute( 'aria-current', isCurrent );
			if ( isCurrent ) {
				keepInView( move );
			}
		} );
		if ( ply === 0 ) {
			list.scrollTop = 0;
		}
		// Not "disabled": a disabled button would lose the focus on the last move.
		buttons.first.setAttribute( 'aria-disabled', ply === 0 );
		buttons.previous.setAttribute( 'aria-disabled', ply === 0 );
		buttons.next.setAttribute( 'aria-disabled', ply === positions.length - 1 );
		buttons.last.setAttribute( 'aria-disabled', ply === positions.length - 1 );
	}

	/** Scrolls the list only, never the page. */
	function keepInView( move ) {
		const [ row, frame ] = [ move.getBoundingClientRect(), list.getBoundingClientRect() ];
		if ( row.top < frame.top ) {
			list.scrollTop -= frame.top - row.top;
		} else if ( row.bottom > frame.bottom ) {
			list.scrollTop += row.bottom - frame.bottom;
		}
	}

	viewer.classList.add( 'is-live' );
	show( 0 );
}

function button( text, onClick ) {
	const element = document.createElement( 'button' );
	element.type = 'button';
	element.textContent = text;
	element.addEventListener( 'click', onClick );
	return element;
}

function iconButton( path, label, onClick ) {
	const element = button( '', onClick );
	element.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${ path }"/></svg>`;
	element.setAttribute( 'aria-label', label );
	element.title = label;
	return element;
}

function drawBoard( board, { pieces, from, to }, isFlipped ) {
	const squares = [];
	for ( let index = 0; index < 64; index++ ) {
		const at = isFlipped ? 63 - index : index;
		const [ row, column ] = [ Math.floor( at / 8 ), at % 8 ];
		const name = FILES[ column ] + ( 8 - row );
		const square = document.createElement( 'span' );
		square.className = 'inkmate-square ' + ( ( row + column ) % 2 ? 'is-dark' : 'is-light' );
		square.classList.toggle( 'is-from', name === from );
		square.classList.toggle( 'is-to', name === to );
		if ( pieces.has( name ) ) {
			square.classList.add( 'inkmate-' + pieces.get( name ) );
		}
		if ( index % 8 === 0 ) {
			square.dataset.rank = 8 - row;
		}
		if ( index >= 56 ) {
			square.dataset.file = FILES[ column ];
		}
		squares.push( square );
	}
	board.replaceChildren( ...squares );
}

document.querySelectorAll( '.inkmate-viewer' ).forEach( startViewer );
