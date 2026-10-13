<?php
/**
 * Searchable venue selection in the event form, plus "use as venue" (create or reuse).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Server part of the picker: markup and AJAX endpoints. The behaviour lives in `assets/js/venue-picker.js`.
 *
 * Up to {@see VenuePicker::LOCAL_LIMIT} venues are embedded in the page and filtered in the browser; with
 * more venues the search asks the server (debounced). Without JavaScript the plain select still works.
 */
final class VenuePicker {

	public const LOCAL_LIMIT = 300;

	public const NONCE_ACTION = 'dinkycal_venue_picker';

	/**
	 * Register the AJAX endpoints (logged-in users only).
	 */
	public function register(): void {
		add_action( 'wp_ajax_dinkycal_venue_search', array( $this, 'ajax_search' ) );
		add_action( 'wp_ajax_dinkycal_venue_adopt', array( $this, 'ajax_adopt' ) );
	}

	/**
	 * Label of a venue in the select: name and (shortened) address.
	 *
	 * @param string $title   Venue name.
	 * @param string $address Venue address.
	 */
	public static function label( string $title, string $address ): string {
		if ( '' === $address ) {
			return $title;
		}

		$short = mb_strlen( $address ) > 45 ? mb_substr( $address, 0, 44 ) . '…' : $address;

		return $title . ' – ' . $short;
	}

	/**
	 * Print the picker: select (+ search field and "use as venue" button added by JavaScript).
	 *
	 * @param string $field_name Form field name for the venue ID.
	 * @param int    $selected   Selected venue ID (0 = none).
	 * @param string $help_id    ID of the help paragraph.
	 */
	public function render( string $field_name, int $selected, string $help_id ): void {
		$total    = (int) ( wp_count_posts( VenuePostType::NAME )->publish ?? 0 );
		$use_ajax = $total > self::LOCAL_LIMIT;
		$venues   = $use_ajax ? array() : VenueRepository::search( '', self::LOCAL_LIMIT );

		// The selected venue must always be an option, even if it is not published or beyond the limit.
		if ( $selected > 0 && ! in_array( $selected, wp_list_pluck( $venues, 'id' ), true ) && VenuePostType::NAME === get_post_type( $selected ) ) {
			$venues[] = array(
				'id'      => $selected,
				'title'   => get_the_title( $selected ),
				'address' => VenueRepository::address_of( $selected ),
			);
		}

		printf(
			'<div class="dinkycal-venue-picker" data-dinkycal-venue-picker data-ajax="%1$s" data-nonce="%2$s" data-ajax-url="%3$s" data-venues="%4$s">',
			$use_ajax ? '1' : '0',
			esc_attr( wp_create_nonce( self::NONCE_ACTION ) ),
			esc_url( admin_url( 'admin-ajax.php' ) ),
			esc_attr( (string) wp_json_encode( $venues ) )
		);

		echo '<p class="dinkycal-field" data-dinkycal-venue-search hidden><label for="dinkycal-venue_search">' . esc_html__( 'Search venues', 'dinkycal' ) . '</label>';
		echo '<input type="search" id="dinkycal-venue_search" autocomplete="off" placeholder="' . esc_attr__( 'Type a name or the start of an address', 'dinkycal' ) . '"></p>';

		echo '<p class="dinkycal-field"><label for="dinkycal-venue_id">' . esc_html__( 'Venue', 'dinkycal' ) . '</label>';
		echo '<select id="dinkycal-venue_id" name="' . esc_attr( $field_name ) . '" aria-describedby="' . esc_attr( $help_id ) . '">';
		echo '<option value="0">' . esc_html__( '— none (use the free text below) —', 'dinkycal' ) . '</option>';

		foreach ( $venues as $venue ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $venue['id'],
				selected( $selected, $venue['id'], false ),
				esc_html( self::label( $venue['title'], $venue['address'] ) )
			);
		}

		echo '</select></p>';

		if ( $use_ajax && $selected <= 0 ) {
			echo '<p class="description" data-dinkycal-no-js>' . esc_html__( 'There are many venues. Use the search field above (requires JavaScript).', 'dinkycal' ) . '</p>';
		}

		echo '<p class="screen-reader-text" role="status" aria-live="polite" data-dinkycal-venue-status></p></div>';
	}

	/**
	 * AJAX: search venues.
	 */
	public function ajax_search(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'edit_dinkycal_events' ) ) {
			wp_send_json_error( null, 403 );
		}

		$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

		wp_send_json_success( VenueRepository::search( $term, 50 ) );
	}

	/**
	 * AJAX: create a venue from name and address, or reuse the existing one with the same name and address.
	 */
	public function ajax_adopt(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'publish_dinkycal_venues' ) ) {
			wp_send_json_error( null, 403 );
		}

		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$address = isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '';
		$venue   = VenueRepository::create_or_reuse( $name, $address );

		if ( null === $venue ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a name for the venue.', 'dinkycal' ) ), 400 );
		}

		$venue['label']   = self::label( $venue['title'], $venue['address'] );
		$venue['message'] = $venue['reused']
			? __( 'An existing venue with the same name and address was used.', 'dinkycal' )
			: __( 'The venue was created and selected.', 'dinkycal' );

		wp_send_json_success( $venue );
	}
}
