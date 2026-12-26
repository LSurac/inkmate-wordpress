<?php
/**
 * The block, its shortcodes and the lists its editor chooses from.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

final class Block {

	const NAME       = 'inkmate/partien';
	const SHORTCODES = array( 'inkmate-saison', 'inkmate-kampf', 'inkmate-partie', 'inkmate-embed' );

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'add' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'add_routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'keep_out_of_browser_caches' ) );
	}

	public static function add(): void {
		$assets = plugins_url( 'assets/', PLUGIN_FILE );
		wp_register_style( 'inkmate-partien', $assets . 'partien.css', array(), VERSION );
		wp_register_script( 'inkmate-partien-embed', $assets . 'embed.js', array(), VERSION, array( 'in_footer' => true ) );
		wp_register_script_module( 'inkmate-partien-viewer', $assets . 'viewer.js', array(), VERSION );
		wp_register_script(
			'inkmate-partien-editor',
			plugins_url( 'block/editor.js', PLUGIN_FILE ),
			array( 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-server-side-render' ),
			VERSION,
			array( 'in_footer' => true )
		);
		if ( is_admin() ) {
			wp_add_inline_script( 'inkmate-partien-editor', 'window.inkmatePartien = ' . wp_json_encode( self::editor_data() ) . ';', 'before' );
		}
		register_block_type( dirname( __DIR__ ) . '/block', array( 'render_callback' => array( __CLASS__, 'render' ) ) );

		add_shortcode( 'inkmate-saison', array( __CLASS__, 'season_shortcode' ) );
		add_shortcode( 'inkmate-kampf', array( __CLASS__, 'match_shortcode' ) );
		add_shortcode( 'inkmate-partie', array( __CLASS__, 'game_shortcode' ) );
		add_shortcode( 'inkmate-embed', array( __CLASS__, 'embed_shortcode' ) );
	}

	public static function render( array $attributes ): string {
		$html = self::content( $attributes );
		return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
	}

	/** [inkmate-saison mannschaft="3" saison="12"] */
	public static function season_shortcode( $given ): string {
		$given = shortcode_atts( array( 'mannschaft' => 0, 'saison' => 0 ), $given );
		return self::shortcode( array( 'view' => 'season', 'team' => absint( $given['mannschaft'] ), 'season' => absint( $given['saison'] ) ) );
	}

	/** [inkmate-kampf id="4711"] or the latest one of [inkmate-kampf mannschaft="3"] */
	public static function match_shortcode( $given ): string {
		$given = shortcode_atts( array( 'id' => 0, 'mannschaft' => 0 ), $given );
		return self::shortcode( array( 'view' => 'match', 'team' => absint( $given['mannschaft'] ), 'match' => absint( $given['id'] ) ) );
	}

	/** [inkmate-partie id="…"] */
	public static function game_shortcode( $given ): string {
		$given = shortcode_atts( array( 'id' => '' ), $given );
		return self::shortcode( array( 'view' => 'game', 'game' => (string) $given['id'] ) );
	}

	/** [inkmate-embed url="https://app.inkmate.eu/de/embed/…"] */
	public static function embed_shortcode( $given ): string {
		$given = shortcode_atts( array( 'url' => '', 'titel' => '' ), $given );
		return self::shortcode( array( 'url' => $given['url'] ? $given['url'] : '-', 'title' => $given['titel'] ) );
	}

	private static function shortcode( array $attributes ): string {
		wp_enqueue_style( 'inkmate-partien' );
		return self::content( $attributes );
	}

	private static function content( array $attributes ): string {
		$chosen = $attributes + array( 'view' => 'season', 'team' => 0, 'season' => 0, 'match' => 0, 'game' => '', 'url' => '', 'title' => '', 'clickToLoad' => null );
		if ( '' !== $chosen['url'] ) {
			return Embed::render( $chosen['url'], $chosen['title'], $chosen['clickToLoad'] );
		}
		self::keep_out_of_page_caches();
		switch ( $chosen['view'] ) {
			case 'match':
				return Views::match( (int) $chosen['match'], (int) $chosen['team'] );
			case 'game':
				return Views::game( $chosen['game'] );
			default:
				return Views::season( (int) $chosen['team'], (int) $chosen['season'] );
		}
	}

	// --- Caches of whole pages ----------------------------------------------------------------------------------------

	/**
	 * A stored page would keep a game or a name its player took back. So a page with games from the copies is made anew each time,
	 * which costs little, as the copies are on this server. The constant is what most page cache plugins agreed on; LiteSpeed
	 * Cache has an action, and WP Fastest Cache heeds only a call of its own function.
	 */
	private static function keep_out_of_page_caches(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_control_set_nocache', 'Inkmate Partien' );
		if ( function_exists( 'wpfc_exclude_current_page' ) ) {
			wpfc_exclude_current_page();
		}
	}

	/** The same for browsers and the web host's own cache, which only read headers: before the page is made. */
	public static function keep_out_of_browser_caches(): void {
		$post = is_singular() ? get_queried_object() : null;
		if ( ! $post instanceof \WP_Post || '' === Options::key() || headers_sent() ) {
			return;
		}
		foreach ( self::SHORTCODES as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				header( 'Cache-Control: private, no-cache' );
				return;
			}
		}
		if ( has_block( self::NAME, $post ) ) {
			header( 'Cache-Control: private, no-cache' );
		}
	}

	// --- The editor ---------------------------------------------------------------------------------------------------

	/** The lists of teams, matches and games, from the same copies the pages use; the key never reaches the browser. */
	public static function add_routes(): void {
		$routes = array(
			'/teams'                                      => 'teams',
			'/teams/(?P<team>\d+)/seasons/(?P<season>\d+)' => 'matches',
			'/matches/(?P<match>\d+)'                     => 'games',
		);
		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				Webhook::ROUTE,
				$route,
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, $callback ),
					'permission_callback' => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	public static function teams() {
		return self::list_of(
			Read_Api::get( 'teams' ),
			static function ( $teams ) {
				return $teams;
			}
		);
	}

	public static function matches( \WP_REST_Request $request ) {
		return self::list_of(
			Read_Api::get( Views::season_path( (int) $request['team'], (int) $request['season'] ) ),
			static function ( $season ) {
				$matches = array();
				foreach ( $season['fixtures'] as $fixture ) {
					if ( $fixture['gamesOnline'] > 0 ) {
						$matches[] = array(
							'id'   => $fixture['id'],
							'name' => Views::short_date( $fixture['date'] ) . ' · ' . $fixture['opponent'],
						);
					}
				}
				return $matches;
			}
		);
	}

	public static function games( \WP_REST_Request $request ) {
		return self::list_of(
			Read_Api::get( 'fixtures/' . (int) $request['match'] ),
			static function ( $chosen_match ) {
				$games = array();
				foreach ( $chosen_match['games'] as $game ) {
					$games[] = array(
						'id'   => $game['gameId'],
						'name' => $game['board'] . '. ' . $game['white'] . ' – ' . $game['black'],
					);
				}
				return $games;
			}
		);
	}

	/** @return array|\WP_Error */
	private static function list_of( array $answer, callable $entries ) {
		return Read_Api::OK === $answer['state']
			? $entries( $answer['data'] )
			: new \WP_Error( 'inkmate_' . $answer['state'], wp_strip_all_tags( Views::missing( $answer['state'] ) ), array( 'status' => 502 ) );
	}

	private static function editor_data(): array {
		return array(
			'hasKey'      => '' !== Options::key(),
			'clickToLoad' => Options::click_to_load(),
			'settingsUrl' => current_user_can( 'manage_options' ) ? Settings::url() : '',
			'texts'       => array(
				'newGames'     => __( 'New games appear by themselves.', 'inkmate-partien' ),
				'what'         => __( 'What should stand here?', 'inkmate-partien' ),
				'season'       => __( 'Season', 'inkmate-partien' ),
				'match'        => __( 'Match', 'inkmate-partien' ),
				'game'         => __( 'Game', 'inkmate-partien' ),
				'team'         => __( 'Team', 'inkmate-partien' ),
				'chooseTeam'   => __( 'Choose a team', 'inkmate-partien' ),
				'newest'       => __( 'Always the current one', 'inkmate-partien' ),
				'newestHelp'   => __( 'In summer the page changes to the new season by itself.', 'inkmate-partien' ),
				'latestMatch'  => __( 'Always the latest one with games', 'inkmate-partien' ),
				'chooseMatch'  => __( 'Choose a match', 'inkmate-partien' ),
				'chooseGame'   => __( 'Choose a game', 'inkmate-partien' ),
				'opensHere'    => __( 'Matches and games open on this page. You need not create further pages.', 'inkmate-partien' ),
				'embedHelp'    => __( 'Shows a season, match or game the way Inkmate designs it.', 'inkmate-partien' ),
				'clickToLoad'  => __( 'Load only after a click', 'inkmate-partien' ),
				'clickHelp'    => __( 'Before it, no IP address of your visitors goes to Inkmate.', 'inkmate-partien' ),
				'paste'        => __( 'Paste the link or the code that Inkmate gives you under "Show on the club\'s website".', 'inkmate-partien' ),
				'pasteLabel'   => __( 'Link or code from Inkmate', 'inkmate-partien' ),
				'insert'       => __( 'Insert the games', 'inkmate-partien' ),
				'notInkmate'   => __( 'This is not a link from Inkmate.', 'inkmate-partien' ),
				'withPro'      => __( 'With the Pro plan you choose the team and season right here.', 'inkmate-partien' ),
				'enterKey'     => __( 'Enter the key', 'inkmate-partien' ),
				'useLink'      => __( 'Use a link from Inkmate instead', 'inkmate-partien' ),
				'otherLink'    => __( 'Use another link', 'inkmate-partien' ),
				'useSelection' => __( 'Choose team and season instead', 'inkmate-partien' ),
			),
		);
	}
}
