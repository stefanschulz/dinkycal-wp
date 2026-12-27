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
 * The select holds the value; venue-picker.js puts a searchable list of all published venues in its place.
 */
final class VenuePicker {

	public const LOCAL_LIMIT = 300;

	public const NONCE_ACTION = 'dinkycal_venue_picker';

	/**
	 * Register the AJAX endpoints (logged-in users only).
	 */
	public function register(): void {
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
	 * Venue field: the select (value and fallback) and the searchable list that JavaScript shows instead.
	 *
	 * @param string $field_name Name of the form field.
	 * @param int    $selected   Selected venue, 0 for none.
	 * @param string $help_id    Element that describes the field.
	 */
	public function render( string $field_name, int $selected, string $help_id ): void {
		$venues = VenueRepository::published();

		// The selected venue must always be an option, even if it is not published.
		if ( $selected > 0 && ! in_array( $selected, wp_list_pluck( $venues, 'id' ), true ) && VenuePostType::NAME === get_post_type( $selected ) ) {
			$venues[] = array(
				'id'      => $selected,
				'title'   => get_the_title( $selected ),
				'address' => VenueRepository::address_of( $selected ),
			);
		}

		foreach ( $venues as $index => $venue ) {
			$venues[ $index ]['title'] = html_entity_decode( $venue['title'], ENT_QUOTES, 'UTF-8' );
			$venues[ $index ]['label'] = self::label( $venues[ $index ]['title'], $venue['address'] );
		}

		printf(
			'<div class="dinkycal-venue-picker" data-dinkycal-venue-picker data-nonce="%1$s" data-ajax-url="%2$s" data-venues="%3$s">',
			esc_attr( wp_create_nonce( self::NONCE_ACTION ) ),
			esc_url( admin_url( 'admin-ajax.php' ) ),
			esc_attr( (string) wp_json_encode( $venues ) )
		);

		echo '<p class="dinkycal-field" data-dinkycal-venue-select><label for="dinkycal-venue_id">' . esc_html__( 'Venue', 'dinkycal' ) . '</label>';
		echo '<select id="dinkycal-venue_id" name="' . esc_attr( $field_name ) . '" aria-describedby="' . esc_attr( $help_id ) . '">';
		echo '<option value="0">' . esc_html__( '— none (use the free text below) —', 'dinkycal' ) . '</option>';

		foreach ( $venues as $venue ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $venue['id'],
				selected( $selected, $venue['id'], false ),
				esc_html( $venue['label'] )
			);
		}

		echo '</select></p>';

		echo '<div class="dinkycal-field dinkycal-combobox" data-dinkycal-venue-search hidden><label for="dinkycal-venue_search">' . esc_html__( 'Venue', 'dinkycal' ) . '</label>';
		echo '<input type="text" id="dinkycal-venue_search" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="dinkycal-venue-list" aria-describedby="' . esc_attr( $help_id ) . '" autocomplete="off" placeholder="' . esc_attr__( 'Click to browse or type to search', 'dinkycal' ) . '">';
		echo '<ul id="dinkycal-venue-list" role="listbox" hidden></ul></div>';
		echo '<p class="screen-reader-text" role="status" aria-live="polite" data-dinkycal-venue-status></p></div>';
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
