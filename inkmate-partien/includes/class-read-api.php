<?php
/**
 * Inkmate's read API v1, through the copies on this server.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

/** The key stays on this server: the visitor's browser never talks to Inkmate. */
final class Read_Api {

	const FRESH   = 15 * MINUTE_IN_SECONDS;
	const TIMEOUT = 3;
	/** The transient that says why Inkmate is not asked for the moment: UNREACHABLE or REFUSED. */
	const PAUSE = 'inkmate_partien_pause';

	const OK          = 'ok';
	const GONE        = 'gone';
	const UNREACHABLE = 'unreachable';
	const REFUSED     = 'refused';
	const NO_KEY      = 'no-key';

	/**
	 * The answer to a path below /api/v1/, from a copy younger than 15 minutes or from Inkmate.
	 *
	 * @return array{state: string, data: array|null, fetched: int} data only with the state OK.
	 */
	public static function get( string $path ): array {
		if ( '' === Options::key() ) {
			return self::answer( self::NO_KEY );
		}
		$copy = Copies::find( $path );
		if ( $copy && $copy['fetched'] > time() - self::FRESH ) {
			return self::from_copy( $copy );
		}
		$pause = get_transient( self::PAUSE );
		if ( $pause ) {
			return $copy ? self::from_copy( $copy ) : self::answer( $pause );
		}
		return self::ask( $path, $copy );
	}

	private static function ask( string $path, ?array $copy ): array {
		$headers = array(
			'X-Api-Key' => Options::key(),
			'Accept'    => 'application/json',
		);
		if ( $copy && $copy['etag'] ) {
			$headers['If-None-Match'] = $copy['etag'];
		}
		$response = wp_remote_get(
			Options::app_url() . '/api/v1/' . $path,
			array(
				'headers'     => $headers,
				'timeout'     => self::TIMEOUT,
				// The key goes to Inkmate only, never on to where a redirect points.
				'redirection' => 0,
				// WordPress would name this site's address.
				'user-agent'  => 'inkmate-wordpress/' . VERSION,
			)
		);

		switch ( (int) wp_remote_retrieve_response_code( $response ) ) {
			case 200:
				$data = json_decode( wp_remote_retrieve_body( $response ), true );
				return is_array( $data ) ? self::keep( $path, (string) wp_remote_retrieve_header( $response, 'etag' ), $data ) : self::pause( self::UNREACHABLE, $copy );
			case 304:
				return $copy ? self::keep( $path, $copy['etag'], $copy['data'] ) : self::pause( self::UNREACHABLE, null );
			case 401:
			case 403:
				Copies::delete_all();
				return self::pause( self::REFUSED, null );
			case 404:
			case 410:
				return self::keep( $path, '', null );
			default:
				return self::pause( self::UNREACHABLE, $copy );
		}
	}

	private static function keep( string $path, string $etag, ?array $data ): array {
		// The engine's data per move is large and not shown.
		unset( $data['analysis'] );
		Copies::save( $path, $etag, $data );
		return null === $data ? self::answer( self::GONE ) : self::answer( self::OK, $data, time() );
	}

	private static function pause( string $why, ?array $copy ): array {
		set_transient( self::PAUSE, $why, 5 * MINUTE_IN_SECONDS );
		return $copy ? self::from_copy( $copy ) : self::answer( $why );
	}

	private static function from_copy( array $copy ): array {
		return null === $copy['data'] ? self::answer( self::GONE ) : self::answer( self::OK, $copy['data'], $copy['fetched'] );
	}

	private static function answer( string $state, ?array $data = null, int $fetched = 0 ): array {
		return array(
			'state'   => $state,
			'data'    => $data,
			'fetched' => $fetched,
		);
	}
}
