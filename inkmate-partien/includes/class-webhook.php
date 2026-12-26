<?php
/**
 * Inkmate's webhook: changes within seconds instead of 15 minutes.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

final class Webhook {

	const ROUTE = 'inkmate/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'add_route' ) );
	}

	public static function url(): string {
		return rest_url( self::ROUTE . '/webhook' );
	}

	public static function add_route(): void {
		register_rest_route(
			self::ROUTE,
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'take' ),
				'permission_callback' => array( __CLASS__, 'is_from_inkmate' ),
			)
		);
	}

	/**
	 * Only Inkmate knows the secret the unchanged body is signed with.
	 *
	 * @return true|\WP_Error
	 */
	public static function is_from_inkmate( \WP_REST_Request $request ) {
		$secret   = Options::secret();
		$expected = 'sha256=' . hash_hmac( 'sha256', $request->get_body(), $secret );
		if ( '' !== $secret && hash_equals( $expected, (string) $request->get_header( 'X-Inkmate-Signature' ) ) ) {
			return true;
		}
		return new \WP_Error( 'inkmate_signature', 'The signature does not fit.', array( 'status' => 401 ) );
	}

	/** Deletes the copies the call names; the next visitor's request fetches the new ones. Inkmate waits 5 seconds at most. */
	public static function take( \WP_REST_Request $request ): \WP_REST_Response {
		Options::save( Options::LAST_CALL, (string) time() );
		$call = json_decode( $request->get_body(), true );
		if ( is_array( $call ) && 'games.changed' === ( $call['event'] ?? '' ) && is_int( $call['fixtureId'] ?? null ) ) {
			Copies::delete_match( $call['fixtureId'] );
		}
		return new \WP_REST_Response( null, 204 );
	}
}
