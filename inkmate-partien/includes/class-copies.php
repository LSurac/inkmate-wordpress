<?php
/**
 * The copies of Inkmate's answers on this server.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

/**
 * Inkmate allows a copy for 24 hours at most: players take games and names back. Options rather than transients, because an
 * object cache hides transients from the database, and then nobody could delete all of them.
 */
final class Copies {

	const KEEP   = DAY_IN_SECONDS;
	const PREFIX = 'inkmate_partien_copy_';

	/** The copy of an answer: path, etag, fetched, data (null for "Inkmate does not have this"). Null when none may be shown. */
	public static function find( string $path ): ?array {
		$copy = get_option( self::name( $path ), null );
		return is_array( $copy ) && $copy['fetched'] > time() - self::KEEP && self::owner() === $copy['owner'] ? $copy : null;
	}

	public static function save( string $path, string $etag, ?array $data ): void {
		$copy = array(
			'path'    => $path,
			'owner'   => self::owner(),
			'etag'    => $etag,
			'fetched' => time(),
			'data'    => $data,
		);
		update_option( self::name( $path ), $copy, false );
	}

	public static function delete( string $path ): void {
		delete_option( self::name( $path ) );
	}

	/** What Inkmate's webhook named as changed: the match, its games, and every list, as the season shows the match's result. */
	public static function delete_match( int $fixture ): void {
		foreach ( self::names() as $name ) {
			$copy    = get_option( $name );
			$is_game = is_array( $copy ) && 0 === strpos( $copy['path'], 'games/' );
			if ( $is_game && isset( $copy['data']['fixtureId'] ) && $fixture !== (int) $copy['data']['fixtureId'] ) {
				continue;
			}
			$is_other_match = is_array( $copy ) && 0 === strpos( $copy['path'], 'fixtures/' ) && 'fixtures/' . $fixture !== $copy['path'];
			if ( ! $is_other_match ) {
				delete_option( $name );
			}
		}
	}

	public static function delete_expired(): void {
		foreach ( self::names() as $name ) {
			$copy = get_option( $name );
			if ( ! is_array( $copy ) || $copy['fetched'] <= time() - self::KEEP ) {
				delete_option( $name );
			}
		}
	}

	public static function delete_all(): void {
		array_map( 'delete_option', self::names() );
		delete_transient( Read_Api::PAUSE );
	}

	/** Whose copy it is: with another key the copies of the club before no longer count. */
	private static function owner(): string {
		return substr( hash( 'sha256', Options::app_url() . '|' . Options::key() ), 0, 16 );
	}

	private static function name( string $path ): string {
		return self::PREFIX . md5( $path );
	}

	/** @return string[] */
	private static function names(): array {
		global $wpdb;
		// WordPress has no function that lists options by the start of their name.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
	}
}
