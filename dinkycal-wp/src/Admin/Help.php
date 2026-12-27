<?php
/**
 * Help tabs and the dismissible welcome notice.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * In-screen help for editors.
 */
final class Help {

	private const DISMISS_META   = 'dinkycal_welcome_dismissed';
	private const DISMISS_ACTION = 'dinkycal_dismiss_welcome';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'current_screen', array( $this, 'add_help_tabs' ) );
		add_action( 'admin_notices', array( $this, 'render_welcome' ) );
		add_action( 'admin_init', array( $this, 'maybe_dismiss' ) );
	}

	/**
	 * Add help tabs to the event list and edit screens.
	 *
	 * @param \WP_Screen $screen Current screen.
	 */
	public function add_help_tabs( \WP_Screen $screen ): void {
		if ( EventPostType::NAME !== $screen->post_type ) {
			return;
		}

		if ( 'edit' === $screen->base ) {
			$screen->add_help_tab(
				array(
					'id'      => 'dinkycal_list',
					'title'   => __( 'Event list', 'dinkycal' ),
					'content' => '<p>' . esc_html__( 'The list shows upcoming events first. Use "Archive" for past events and "All" for everything. Events without a date appear at the top of "Upcoming" so they are not forgotten.', 'dinkycal' ) . '</p>'
						. '<p>' . esc_html__( 'Search finds words in the title, the description, the venue name and the free-text location. Type id:12 to find the event with the number 12.', 'dinkycal' ) . '</p>'
						. '<p>' . esc_html__( '"Duplicate" in the row actions creates a copy as a draft, for example for the same event next year.', 'dinkycal' ) . '</p>',
				)
			);
		}

		if ( 'post' === $screen->base ) {
			$screen->add_help_tab(
				array(
					'id'      => 'dinkycal_edit',
					'title'   => __( 'Entering an event', 'dinkycal' ),
					'content' => '<ol><li>' . esc_html__( 'Enter a title and, if you like, a description.', 'dinkycal' ) . '</li>'
						. '<li>' . esc_html__( 'Enter the date on the "Details" tab and choose a category on the right. Times, venue and link are optional.', 'dinkycal' ) . '</li>'
						. '<li>' . esc_html__( 'Click "Publish". An event without a date or category cannot be published.', 'dinkycal' ) . '</li></ol>'
						. '<p>' . esc_html__( 'The publication date in the sidebar is not the date of the event.', 'dinkycal' ) . '</p>',
				)
			);
		}
	}

	/**
	 * Welcome notice with three steps, on the event list until dismissed.
	 */
	public function render_welcome(): void {
		$screen = get_current_screen();

		if ( null === $screen || 'edit-' . EventPostType::NAME !== $screen->id || ! current_user_can( 'edit_dinkycal_events' ) ) {
			return;
		}

		if ( '1' === get_user_meta( get_current_user_id(), self::DISMISS_META, true ) ) {
			return;
		}

		$dismiss = wp_nonce_url( add_query_arg( self::DISMISS_ACTION, '1' ), self::DISMISS_ACTION );

		echo '<div class="notice notice-info dinkycal-welcome"><p><strong>' . esc_html__( 'How to add an event', 'dinkycal' ) . '</strong></p><ol>';
		echo '<li>' . esc_html__( 'Click "Add New Event" and enter the title.', 'dinkycal' ) . '</li>';
		echo '<li>' . esc_html__( 'Enter the date on the "Details" tab and choose a category on the right. The venue has its own tab.', 'dinkycal' ) . '</li>';
		echo '<li>' . esc_html__( 'Click "Publish" – the event is online right away.', 'dinkycal' ) . '</li></ol>';
		echo '<p><a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Got it, hide this hint', 'dinkycal' ) . '</a></p></div>';
	}

	/**
	 * Remember that the user dismissed the welcome notice.
	 */
	public function maybe_dismiss(): void {
		if ( ! isset( $_GET[ self::DISMISS_ACTION ] ) || ! check_admin_referer( self::DISMISS_ACTION ) ) {
			return;
		}

		update_user_meta( get_current_user_id(), self::DISMISS_META, '1' );

		wp_safe_redirect( remove_query_arg( array( self::DISMISS_ACTION, '_wpnonce' ) ) );
		exit;
	}
}
