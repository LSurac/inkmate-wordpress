<?php
/**
 * Inkmate's own embed in a frame, for every booked plan.
 *
 * @package Inkmate\Partien
 */

namespace Inkmate\Partien;

defined( 'ABSPATH' ) || exit;

final class Embed {

	/**
	 * The address and title in what an editor pasted: an embed's address or the whole code from Inkmate.
	 *
	 * @return array{url: string, title: string}|null Null for anything that is not an embed of Inkmate.
	 */
	public static function read( string $pasted ): ?array {
		$url   = trim( $pasted );
		$title = '';
		if ( false !== stripos( $url, '<iframe' ) ) {
			$title = preg_match( '/\stitle="([^"]*)"/i', $url, $match ) ? html_entity_decode( $match[1], ENT_QUOTES ) : '';
			$url   = preg_match( '/\ssrc="([^"]*)"/i', $url, $match ) ? html_entity_decode( $match[1], ENT_QUOTES ) : '';
		}
		$allowed = preg_quote( Options::app_url(), '#' );
		if ( ! preg_match( '#^' . $allowed . '/((?:de|en)/)?embed/(?:fixture|game|team-season|tournament)/[\w-]+(?:\?[\w=&%.-]*)?$#', $url ) ) {
			return null;
		}
		// Inkmate's code moves the line "Read with Inkmate" from the frame to the page; here it stays in the frame.
		return array(
			'url'   => remove_query_arg( 'credit', $url ),
			'title' => $title,
		);
	}

	/** $click_to_load null follows the setting. */
	public static function render( string $pasted, string $title, ?bool $click_to_load ): string {
		$embed = self::read( $pasted );
		if ( ! $embed ) {
			return Views::editors_note( __( 'This is not a link from Inkmate. Paste the link or the code that Inkmate gives you under "Show on the club\'s website".', 'inkmate-partien' ) );
		}
		wp_enqueue_script( 'inkmate-partien-embed' );
		$title = $title ? $title : $embed['title'];
		$title = $title ? $title : __( 'Games from Inkmate', 'inkmate-partien' );
		if ( ! ( $click_to_load ?? Options::click_to_load() ) ) {
			return '<div class="inkmate"><iframe class="inkmate-frame" src="' . esc_url( $embed['url'] ) . '" title="' . esc_attr( $title ) . '" loading="lazy"></iframe></div>';
		}
		return '<div class="inkmate inkmate-box inkmate-consent" data-src="' . esc_url( $embed['url'] ) . '" data-title="' . esc_attr( $title ) . '">'
			. '<p class="inkmate-box-title">' . esc_html( $title ) . '</p>'
			. '<p>' . esc_html__( 'The games come from inkmate.eu. Loading them sends your IP address there.', 'inkmate-partien' ) . '</p>'
			. '<p><a class="inkmate-load wp-element-button" href="' . esc_url( $embed['url'] ) . '">' . esc_html__( 'Load the games', 'inkmate-partien' ) . '</a></p>'
			. '<p class="inkmate-soft"><a href="' . esc_url( self::privacy_url() ) . '">' . esc_html__( 'Privacy policy', 'inkmate-partien' ) . '</a></p>'
			. '</div>';
	}

	private static function privacy_url(): string {
		return 'https://app.inkmate.eu/' . ( 0 === strpos( determine_locale(), 'de' ) ? 'de' : 'en' ) . '/datenschutz';
	}
}
