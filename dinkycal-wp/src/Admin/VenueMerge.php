<?php
/**
 * Merging venues: confirmation page and the confirmed action.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Bulk action "Merge venues…" leads here: the editor chooses the venue that stays (suggestion: the one with the most
 * events), the events of the others move to it and the others are deleted for good. The message names what was removed.
 */
final class VenueMerge {

	public const PAGE   = 'dinkycal-venue-merge';
	public const ACTION = 'dinkycal_venue_merge';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * URL of the confirmation page for the given venues.
	 *
	 * @param int[] $ids Venue IDs.
	 */
	public static function url( array $ids ): string {
		return add_query_arg(
			array(
				'page'   => self::PAGE,
				'venues' => implode( ',', array_map( 'absint', $ids ) ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Hidden admin page.
	 */
	public function add_page(): void {
		add_submenu_page(
			'',
			__( 'Merge venues', 'dinkycal' ),
			'',
			'delete_dinkycal_venues',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * The selected venues the current user may delete.
	 *
	 * @param mixed $raw Comma separated IDs (request value).
	 * @return list<\WP_Post>
	 */
	private function venues( mixed $raw ): array {
		$ids    = array_unique( array_filter( array_map( 'absint', explode( ',', is_string( $raw ) ? $raw : '' ) ) ) );
		$venues = array();

		foreach ( $ids as $id ) {
			$venue = get_post( $id );

			if ( null !== $venue && VenuePostType::NAME === $venue->post_type && current_user_can( 'delete_post', $id ) ) {
				$venues[] = $venue;
			}
		}

		return $venues;
	}

	/**
	 * Render the confirmation page.
	 */
	public function render_page(): void {
		$venues = $this->venues( isset( $_GET['venues'] ) ? sanitize_text_field( wp_unslash( $_GET['venues'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, the action itself is protected by a nonce.
		$back   = admin_url( 'edit.php?post_type=' . VenuePostType::NAME );

		if ( count( $venues ) < 2 ) {
			wp_die( esc_html__( 'Select at least two venues to merge.', 'dinkycal' ), '', array( 'back_link' => true ) );
		}

		$counts = VenueRepository::usage_counts( wp_list_pluck( $venues, 'ID' ) );
		$best   = $venues[0]->ID;

		foreach ( $venues as $venue ) {
			if ( ( $counts[ $venue->ID ] ?? 0 ) > ( $counts[ $best ] ?? 0 ) ) {
				$best = $venue->ID;
			}
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Merge venues', 'dinkycal' ) . '</h1>';
		echo '<p>' . esc_html__( 'Choose the venue that stays. The events of the other venues move to it, and the other venues are deleted permanently.', 'dinkycal' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="venues" value="' . esc_attr( implode( ',', wp_list_pluck( $venues, 'ID' ) ) ) . '">';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Venue that stays', 'dinkycal' ) . '</legend><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Stays', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Name', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Address', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Events', 'dinkycal' ) . '</th></tr></thead><tbody>';

		foreach ( $venues as $venue ) {
			printf(
				'<tr><td><input type="radio" name="keep" id="dinkycal-keep-%1$d" value="%1$d"%2$s></td><td><label for="dinkycal-keep-%1$d">%3$s</label></td><td>%4$s</td><td>%5$d</td></tr>',
				(int) $venue->ID,
				checked( $best, $venue->ID, false ),
				esc_html( $venue->post_title ),
				esc_html( VenueRepository::address_of( $venue->ID ) ),
				(int) ( $counts[ $venue->ID ] ?? 0 )
			);
		}

		echo '</tbody></table></fieldset><p>';
		submit_button( __( 'Merge venues and delete the others', 'dinkycal' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancel', 'dinkycal' ) . '</a></p></form></div>';
	}

	/**
	 * Confirmed action.
	 */
	public function handle(): void {
		check_admin_referer( self::ACTION );

		$venues = $this->venues( isset( $_POST['venues'] ) ? sanitize_text_field( wp_unslash( $_POST['venues'] ) ) : '' );
		$keep   = isset( $_POST['keep'] ) ? absint( $_POST['keep'] ) : 0;
		$ids    = wp_list_pluck( $venues, 'ID' );
		$back   = admin_url( 'edit.php?post_type=' . VenuePostType::NAME );

		if ( count( $venues ) < 2 || ! in_array( $keep, $ids, true ) ) {
			wp_die( esc_html__( 'Select at least two venues to merge.', 'dinkycal' ), '', array( 'back_link' => true ) );
		}

		$result = VenueRepository::merge( $keep, $ids );
		$names  = array_map(
			static fn ( array $venue ): string => '' !== $venue['address'] ? $venue['title'] . ' (' . $venue['address'] . ')' : $venue['title'],
			$result['removed']
		);

		Notices::add(
			'success',
			sprintf(
				/* translators: 1: venue that stays, 2: list of deleted venues, 3: number of events moved */
				_n(
					'Merged into "%1$s". Deleted: %2$s. %3$d event was moved.',
					'Merged into "%1$s". Deleted: %2$s. %3$d events were moved.',
					$result['moved'],
					'dinkycal'
				),
				get_the_title( $keep ),
				implode( '; ', $names ),
				$result['moved']
			)
		);

		wp_safe_redirect( $back );
		exit;
	}
}
