<?php
/**
 * Reads the PGN of Inkmate's read API.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

final class Pgn {

	/** The comment Inkmate closes a game with that ends before a move nobody could make out; it belongs to no move. */
	const REST_UNREADABLE = 'Rest unleserlich';

	/**
	 * The tags and the moves of one game without variations.
	 *
	 * @return array{tags: array<string, string>, moves: array<int, array{san: string, class: string, text: string}>, rest_unreadable: bool}
	 */
	public static function parse( string $pgn ): array {
		$tags = array();
		if ( preg_match_all( '/^\[(\w+) "((?:[^"\\\\]|\\\\.)*)"\]\s*$/m', $pgn, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$tags[ $match[1] ] = stripslashes( $match[2] );
			}
		}
		$rest_unreadable = false;

		$parts = preg_split( '/\R\s*\R/', trim( $pgn ), 2 );
		$moves = array();
		preg_match_all( '/\{[^}]*\}|[^\s{}]+/', isset( $parts[1] ) ? $parts[1] : '', $tokens );
		foreach ( $tokens[0] as $token ) {
			if ( '{' . self::REST_UNREADABLE . '}' === $token ) {
				$rest_unreadable = true;
				continue;
			}
			if ( '{' === $token[0] ) {
				if ( $moves ) {
					$moves[ count( $moves ) - 1 ] = array_merge( $moves[ count( $moves ) - 1 ], self::comment( substr( $token, 1, -1 ) ) );
				}
				continue;
			}
			$san = preg_replace( '/^\d+\.+/', '', $token );
			if ( preg_match( '/^(?:[KQRBN]?[a-h]?[1-8]?x?[a-h][1-8](?:=[QRBN])?|O-O(?:-O)?)[+#]?$/', $san ) ) {
				$moves[] = array(
					'san'   => $san,
					'class' => '',
					'text'  => '',
				);
			}
		}
		return array(
			'tags'            => $tags,
			'moves'           => $moves,
			'rest_unreadable' => $rest_unreadable,
		);
	}

	/** The move in the notation of the page's language: German letters (K D T L S) on a German page. */
	public static function in_site_notation( string $san ): string {
		return 0 === strpos( determine_locale(), 'de' ) ? strtr( $san, 'QRBN', 'DTLS' ) : $san;
	}

	/** The engine's class of the move and the sentence for the reader; the other [%…] values are for programs. */
	private static function comment( string $comment ): array {
		$class = preg_match( '/\[%class (\w+)\]/', $comment, $match ) ? $match[1] : '';
		$text  = preg_replace( '/\[%\w+ [^\]]*\]/', '', $comment );
		return array(
			'class' => $class,
			'text'  => trim( preg_replace( '/\s+/', ' ', $text ) ),
		);
	}
}
