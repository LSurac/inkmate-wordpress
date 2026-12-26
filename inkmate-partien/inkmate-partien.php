<?php
/**
 * Plugin Name:       Inkmate Partien
 * Plugin URI:        https://inkmate.eu
 * Description:       Shows your chess club's season, team matches and games from Inkmate. New games appear by themselves.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Leonard Surac
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       inkmate-partien
 * Domain Path:       /languages
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

const VERSION     = '0.1.0';
const PLUGIN_FILE = __FILE__;
const CLEAN_UP    = 'inkmate_partien_clean_up';

foreach ( array( 'options', 'copies', 'read-api', 'pgn', 'views', 'embed', 'block', 'webhook', 'settings' ) as $inkmate_part ) {
	require_once __DIR__ . '/includes/class-' . $inkmate_part . '.php';
}

Block::register();
Webhook::register();
Settings::register();

add_action( 'init', __NAMESPACE__ . '\\load_texts', 1 );
add_action( 'init', __NAMESPACE__ . '\\schedule_clean_up' );
add_action( CLEAN_UP, array( Copies::class, 'delete_expired' ) );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );

/** The German texts serve every German locale (de_DE_formal, de_AT, de_CH), which WordPress would leave in English. */
function load_texts() {
	if ( 0 === strpos( determine_locale(), 'de' ) ) {
		load_textdomain( 'inkmate-partien', __DIR__ . '/languages/inkmate-partien-de_DE.mo' );
	}
}

/** Expired copies leave the database every hour, also when nobody opens a page with games. */
function schedule_clean_up() {
	if ( ! wp_next_scheduled( CLEAN_UP ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', CLEAN_UP );
	}
}

/** Without the plugin nobody deletes the copies in time, so they go with it. */
function deactivate() {
	wp_clear_scheduled_hook( CLEAN_UP );
	Copies::delete_all();
}
