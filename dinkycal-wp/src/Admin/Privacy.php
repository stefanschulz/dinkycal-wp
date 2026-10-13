<?php
/**
 * Suggested text for the privacy policy (Settings > Privacy in WordPress).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a suggested paragraph to the privacy policy guide.
 */
final class Privacy {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
	}

	/**
	 * Hand the text to WordPress' privacy policy guide.
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( 'DinkyCal WP', wp_kses_post( wpautop( self::text() ) ) );
	}

	/**
	 * The suggested text (plain paragraphs, translated).
	 */
	public static function text(): string {
		return implode(
			"\n\n",
			array(
				'<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'dinkycal' ) . '</strong> ' . esc_html__( 'Event calendar', 'dinkycal' ),
				esc_html__( 'Our event calendar does not transmit any data to third parties when you visit the page: no external fonts, maps, analytics or other services are loaded, and the calendar does not set cookies. The link "Find the venue on a map" only opens OpenStreetMap when you click it.', 'dinkycal' ),
				esc_html__( 'If you subscribe to the calendar (iCal) in your calendar app, your IP address and the name of your app are stored in the server log of our hoster, like with every request to this website. Names of performers in events are editorial content.', 'dinkycal' ),
			)
		);
	}
}
