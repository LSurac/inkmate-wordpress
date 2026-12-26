<?php
/**
 * The plugin's settings.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

/** The key and the webhook's secret may stand in wp-config.php instead; there they win. */
final class Options {

	const KEY           = 'inkmate_partien_key';
	const SECRET        = 'inkmate_partien_webhook_secret';
	const LAST_CALL     = 'inkmate_partien_webhook_last_call';
	const CREDIT        = 'inkmate_partien_credit';
	const CLICK_TO_LOAD = 'inkmate_partien_click_to_load';

	/** Inkmate's address; INKMATE_APP_URL is for tests against another one. */
	public static function app_url(): string {
		return defined( 'INKMATE_APP_URL' ) ? untrailingslashit( INKMATE_APP_URL ) : 'https://app.inkmate.eu';
	}

	public static function key(): string {
		return self::key_is_constant() ? trim( (string) INKMATE_API_KEY ) : (string) get_option( self::KEY, '' );
	}

	public static function key_is_constant(): bool {
		return defined( 'INKMATE_API_KEY' ) && '' !== trim( (string) INKMATE_API_KEY );
	}

	public static function secret(): string {
		return self::secret_is_constant() ? trim( (string) INKMATE_WEBHOOK_SECRET ) : (string) get_option( self::SECRET, '' );
	}

	public static function secret_is_constant(): bool {
		return defined( 'INKMATE_WEBHOOK_SECRET' ) && '' !== trim( (string) INKMATE_WEBHOOK_SECRET );
	}

	/** Whether "Read with Inkmate" stands under the games: off unless the club wants it. */
	public static function shows_credit(): bool {
		return '1' === get_option( self::CREDIT, '0' );
	}

	/** Whether an embed waits for the visitor's click, unless its block says otherwise. */
	public static function click_to_load(): bool {
		return '1' === get_option( self::CLICK_TO_LOAD, '1' );
	}

	/** Never autoloaded: only the pages that need a value read it. */
	public static function save( string $name, string $value ): void {
		update_option( $name, $value, false );
	}

	public static function delete_all(): void {
		foreach ( array( self::KEY, self::SECRET, self::LAST_CALL, self::CREDIT, self::CLICK_TO_LOAD ) as $name ) {
			delete_option( $name );
		}
	}
}
