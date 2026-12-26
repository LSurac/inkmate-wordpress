<?php
/**
 * The settings page.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

/** Every form posts to admin-post.php with one action per button and comes back with a message. */
final class Settings {

	const PAGE       = 'inkmate-partien';
	const CAPABILITY = 'manage_options';
	const ACTIONS    = array( 'save_key', 'remove_key', 'save_secret', 'remove_secret', 'save_display', 'refresh' );

	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'suggest_privacy_text' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'add_style' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_inkmate_partien_' . $action, array( __CLASS__, 'handle' ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( __CLASS__, 'add_link' ) );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function add_page(): void {
		add_menu_page( 'Inkmate Partien', 'Inkmate Partien', self::CAPABILITY, self::PAGE, array( __CLASS__, 'show' ), 'dashicons-games', 81 );
	}

	public static function add_link( array $links ): array {
		return array_merge( array( '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'inkmate-partien' ) . '</a>' ), $links );
	}

	public static function add_style( string $page ): void {
		if ( 'toplevel_page_' . self::PAGE === $page ) {
			wp_enqueue_style( 'inkmate-partien-settings', plugins_url( 'assets/settings.css', PLUGIN_FILE ), array(), VERSION );
			wp_enqueue_script( 'inkmate-partien-settings', plugins_url( 'assets/settings.js', PLUGIN_FILE ), array(), VERSION, array( 'in_footer' => true ) );
		}
	}

	/** Text for the club's privacy policy, offered under Settings → Privacy. */
	public static function suggest_privacy_text(): void {
		wp_add_privacy_policy_content(
			'Inkmate Partien',
			'<p>' . esc_html__( 'Where this site shows chess games with a link from Inkmate, the games load from app.inkmate.eu: your IP address is sent there, by default only after you click "Load the games". Where the site has a key from Inkmate, its own server fetches the games and keeps them for 24 hours at most; your browser then has no contact with Inkmate.', 'inkmate-partien' ) . '</p>'
		);
	}

	// --- What a button does -------------------------------------------------------------------------------------------

	public static function handle(): void {
		$action = str_replace( 'admin_post_inkmate_partien_', '', current_action() );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You may not change these settings.', 'inkmate-partien' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'inkmate_partien_' . $action );
		$value   = isset( $_POST['value'] ) && is_string( $_POST['value'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : '';
		$message = 'saved';
		switch ( $action ) {
			case 'save_key':
				$message = self::save_key( $value );
				break;
			case 'remove_key':
				delete_option( Options::KEY );
				Copies::delete_all();
				break;
			case 'save_secret':
				if ( '' === $value ) {
					$message = 'empty';
					break;
				}
				Options::save( Options::SECRET, $value );
				delete_option( Options::LAST_CALL );
				break;
			case 'remove_secret':
				delete_option( Options::SECRET );
				delete_option( Options::LAST_CALL );
				break;
			case 'save_display':
				Options::save( Options::CREDIT, isset( $_POST['credit'] ) ? '1' : '0' );
				Options::save( Options::CLICK_TO_LOAD, isset( $_POST['click_to_load'] ) ? '1' : '0' );
				break;
			case 'refresh':
				Copies::delete_all();
				break;
		}
		wp_safe_redirect( add_query_arg( 'inkmate-message', $message, self::url() ) );
		exit;
	}

	/** A key Inkmate refuses is not kept; the one before stays. */
	private static function save_key( string $key ): string {
		if ( ! preg_match( '/^imk_[\w-]+$/', $key ) ) {
			return 'no-key';
		}
		$before = (string) get_option( Options::KEY, '' );
		Options::save( Options::KEY, $key );
		Copies::delete_all();
		if ( Read_Api::REFUSED !== Read_Api::get( 'teams' )['state'] ) {
			return 'saved';
		}
		Options::save( Options::KEY, $before );
		Copies::delete_all();
		return 'refused';
	}

	// --- The page -----------------------------------------------------------------------------------------------------

	public static function show(): void {
		echo '<div class="wrap inkmate-settings"><h1>Inkmate Partien</h1>';
		self::message();
		echo '<section>';
		self::connection();
		echo '</section><section>';
		self::webhook();
		echo '</section><section>';
		self::display();
		echo '</section><section>';
		self::copies();
		echo '</section></div>';
	}

	private static function message(): void {
		$messages = array(
			'saved'   => __( 'Saved.', 'inkmate-partien' ),
			'empty'   => __( 'Please paste the secret from Inkmate first.', 'inkmate-partien' ),
			'no-key'  => __( 'This is not a key from Inkmate. It starts with imk_.', 'inkmate-partien' ),
			'refused' => __( 'Inkmate refuses this key. Is it complete, and does the club have the Pro plan?', 'inkmate-partien' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses one of the texts above.
		$message = isset( $_GET['inkmate-message'] ) && is_string( $_GET['inkmate-message'] ) ? sanitize_key( $_GET['inkmate-message'] ) : '';
		if ( isset( $messages[ $message ] ) ) {
			echo '<div class="notice is-dismissible ' . ( 'saved' === $message ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $messages[ $message ] ) . '</p></div>';
		}
	}

	private static function connection(): void {
		echo '<h2>' . esc_html__( 'Connection to Inkmate', 'inkmate-partien' ) . '</h2>';
		$key = Options::key();
		if ( '' !== $key ) {
			self::connection_state();
			echo '<h3>' . esc_html__( 'Key', 'inkmate-partien' ) . '</h3>';
			echo '<p><code>' . esc_html( substr( $key, 0, 8 ) ) . '…</code></p>';
		}
		if ( Options::key_is_constant() ) {
			/* translators: %s: a file name */
			echo '<p class="description">' . esc_html( sprintf( __( 'The key stands in %s and is changed there.', 'inkmate-partien' ), 'wp-config.php' ) ) . '</p>';
			return;
		}
		if ( '' === $key ) {
			echo '<p>' . esc_html__( 'With the Pro plan the games become part of your pages, and your visitors have no contact with Inkmate. Without a key you can show the games with a link from Inkmate.', 'inkmate-partien' ) . '</p>';
			self::text_form( 'save_key', __( 'Key', 'inkmate-partien' ), __( 'Connect', 'inkmate-partien' ) );
		} else {
			echo '<div class="inkmate-row"><details><summary class="button">' . esc_html__( 'Enter another key', 'inkmate-partien' ) . '</summary>';
			self::text_form( 'save_key', __( 'New key', 'inkmate-partien' ), __( 'Connect', 'inkmate-partien' ) );
			echo '</details>';
			self::button_form( 'remove_key', __( 'Remove the key', 'inkmate-partien' ), 'button-link-delete' );
			echo '</div>';
		}
		echo '<p class="description">' . esc_html__( 'An owner or admin of the club creates the key in Inkmate: Account → "Access for your website and software". Choose only "Read games". It stays on your server.', 'inkmate-partien' ) . '</p>';
	}

	private static function connection_state(): void {
		$answer = Read_Api::get( 'teams' );
		if ( Read_Api::OK === $answer['state'] ) {
			$count = count( $answer['data'] );
			/* translators: %d: a number of teams */
			$title = sprintf( _n( 'Connected: %d team found', 'Connected: %d teams found', $count, 'inkmate-partien' ), $count );
			/* translators: %s: a span of time such as "4 minutes" */
			$text = sprintf( __( 'Last checked %s ago. Without the webhook new games are on your site after 15 minutes at the latest.', 'inkmate-partien' ), human_time_diff( $answer['fetched'] ) );
			self::state( true, $title, $text );
		} elseif ( Read_Api::REFUSED === $answer['state'] ) {
			self::state( false, __( 'Inkmate refuses the key', 'inkmate-partien' ), __( 'It was revoked, or the Pro plan has ended. The games are gone from your pages.', 'inkmate-partien' ) );
		} else {
			self::state( false, __( 'Inkmate cannot be reached right now', 'inkmate-partien' ), __( 'Your pages show the last games for up to 24 hours. The plugin tries again every 5 minutes.', 'inkmate-partien' ) );
		}
	}

	private static function webhook(): void {
		echo '<h2>' . esc_html__( 'Show changes at once (optional)', 'inkmate-partien' ) . '</h2>';
		echo '<p>' . esc_html__( 'With the webhook Inkmate reports every change, and it is on your site a few seconds later.', 'inkmate-partien' ) . '</p>';
		$url = Webhook::url();
		if ( 0 !== strpos( $url, 'https://' ) ) {
			self::state( false, __( 'Your site needs https for this', 'inkmate-partien' ), __( 'Inkmate only calls encrypted addresses.', 'inkmate-partien' ) );
			return;
		}
		echo '<h3><label for="inkmate-webhook-url">' . esc_html__( '1. Enter this address as the webhook in Inkmate', 'inkmate-partien' ) . '</label></h3>';
		echo '<p class="inkmate-row"><input type="text" id="inkmate-webhook-url" class="regular-text code" readonly value="' . esc_attr( $url ) . '"> ';
		echo '<button type="button" class="button" data-inkmate-copy="inkmate-webhook-url" data-done="' . esc_attr__( 'Copied', 'inkmate-partien' ) . '">' . esc_html__( 'Copy the address', 'inkmate-partien' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'A club has one webhook address. If another system already uses it, leave this out.', 'inkmate-partien' ) . '</p>';

		if ( Options::secret_is_constant() ) {
			/* translators: %s: a file name */
			echo '<p class="description">' . esc_html( sprintf( __( 'The secret stands in %s and is changed there.', 'inkmate-partien' ), 'wp-config.php' ) ) . '</p>';
		} else {
			self::text_form( 'save_secret', __( '2. Paste the secret from Inkmate here', 'inkmate-partien' ), __( 'Save the secret', 'inkmate-partien' ) );
			echo '<p class="description">' . esc_html__( 'Inkmate shows it only once, right after you enter the address.', 'inkmate-partien' ) . '</p>';
		}
		if ( '' === Options::secret() ) {
			return;
		}
		$last_call = (int) get_option( Options::LAST_CALL, 0 );
		if ( $last_call ) {
			/* translators: %s: a span of time such as "4 minutes" */
			self::state( true, __( 'The webhook works', 'inkmate-partien' ), sprintf( __( 'Last call from Inkmate: %s ago.', 'inkmate-partien' ), human_time_diff( $last_call ) ) );
		} else {
			self::state( false, __( 'No call from Inkmate yet', 'inkmate-partien' ), __( 'Send a test call in Inkmate. If none arrives, a security plugin may block the REST API.', 'inkmate-partien' ) );
		}
		if ( ! Options::secret_is_constant() ) {
			self::button_form( 'remove_secret', __( 'Remove the secret', 'inkmate-partien' ), 'button-link-delete' );
		}
	}

	private static function display(): void {
		echo '<h2>' . esc_html__( 'Display', 'inkmate-partien' ) . '</h2>';
		self::open_form( 'save_display' );
		self::checkbox( 'credit', Options::shows_credit(), __( 'Show "Read with Inkmate" under the games', 'inkmate-partien' ), __( 'Optional. Links to inkmate.eu.', 'inkmate-partien' ) );
		self::checkbox( 'click_to_load', Options::click_to_load(), __( 'Load embeds only after a click', 'inkmate-partien' ), __( 'For blocks with a link instead of the key.', 'inkmate-partien' ) );
		echo '<button class="button button-primary">' . esc_html__( 'Save the display', 'inkmate-partien' ) . '</button></form>';
	}

	private static function copies(): void {
		echo '<h2>' . esc_html__( 'Copies on your server', 'inkmate-partien' ) . '</h2>';
		echo '<p>' . esc_html__( 'Games stay on your server for 24 hours at most. When a player takes back a game or the name, both disappear here by themselves.', 'inkmate-partien' ) . '</p>';
		echo '<p>' . esc_html__( 'If you use a cache plugin, it leaves out the pages with games from the key, so that nothing old stays there.', 'inkmate-partien' ) . '</p>';
		self::button_form( 'refresh', __( 'Fetch everything again now', 'inkmate-partien' ) );
	}

	// --- Parts --------------------------------------------------------------------------------------------------------

	private static function state( bool $is_good, string $title, string $text ): void {
		echo '<div class="inkmate-state ' . ( $is_good ? 'is-good' : 'is-bad' ) . '"><span class="dashicons ' . ( $is_good ? 'dashicons-yes' : 'dashicons-warning' ) . '" aria-hidden="true"></span><div><strong>' . esc_html( $title ) . '</strong><br>' . esc_html( $text ) . '</div></div>';
	}

	private static function open_form( string $action ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( 'inkmate_partien_' . $action ) . '">';
		wp_nonce_field( 'inkmate_partien_' . $action );
	}

	/** A password field: neither the key nor the secret stands on the screen or in the browser's form history. */
	private static function text_form( string $action, string $label, string $button ): void {
		self::open_form( $action );
		$id = 'inkmate-' . $action;
		echo '<h3><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></h3><p class="inkmate-row"><input type="password" id="' . esc_attr( $id ) . '" name="value" class="regular-text code" autocomplete="off" required> ';
		echo '<button class="button button-primary">' . esc_html( $button ) . '</button></p></form>';
	}

	private static function button_form( string $action, string $button, string $css_class = '' ): void {
		self::open_form( $action );
		echo '<button class="button ' . esc_attr( $css_class ) . '">' . esc_html( $button ) . '</button></form>';
	}

	private static function checkbox( string $name, bool $is_checked, string $label, string $help ): void {
		echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $is_checked, true, false ) . '> <strong>' . esc_html( $label ) . '</strong></label><br><span class="description">' . esc_html( $help ) . '</span></p>';
	}
}
