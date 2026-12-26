<?php
/**
 * Venue edit screen: address field and duplicate warning.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Venues\Position;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * "Venue details" metabox.
 */
final class VenueMetabox {

	private const NONCE_ACTION = 'dinkycal_save_venue';
	private const NONCE_FIELD  = 'dinkycal_venue_nonce';
	private const FORM_KEY     = 'dinkycal_venue';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes_' . VenuePostType::NAME, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . VenuePostType::NAME, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Admin assets on the venue edit screen: open meta box panel and notice snackbars in the block editor.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen || VenuePostType::NAME !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( 'dinkycal-admin', DINKYCAL_URL . 'assets/css/admin.css', array(), EventMetabox::asset_version( 'assets/css/admin.css' ) );
		$this->enqueue_map();

		if ( ! $screen->is_block_editor() ) {
			return;
		}

		wp_enqueue_script( 'dinkycal-admin-event', DINKYCAL_URL . 'assets/js/admin-event.js', array( 'wp-data', 'wp-preferences' ), EventMetabox::asset_version( 'assets/js/admin-event.js' ), true );
		wp_localize_script(
			'dinkycal-admin-event',
			'dinkycalEvent',
			array(
				'blockEditor'  => true,
				'maxLinks'     => 0,
				'venueScreen'  => true,
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'noticesNonce' => wp_create_nonce( Notices::AJAX_NONCE ),
			)
		);
	}

	/**
	 * Leaflet (the plugin's own copy) and the script of the venue map.
	 */
	private function enqueue_map(): void {
		wp_enqueue_style( 'dinkycal-leaflet', DINKYCAL_URL . 'assets/vendor/leaflet/leaflet.css', array(), EventMetabox::asset_version( 'assets/vendor/leaflet/leaflet.css' ) );
		wp_enqueue_script( 'dinkycal-leaflet', DINKYCAL_URL . 'assets/vendor/leaflet/leaflet.js', array(), EventMetabox::asset_version( 'assets/vendor/leaflet/leaflet.js' ), true );
		wp_enqueue_script( 'dinkycal-venue-map', DINKYCAL_URL . 'assets/js/venue-map.js', array( 'dinkycal-leaflet' ), EventMetabox::asset_version( 'assets/js/venue-map.js' ), true );
		wp_localize_script(
			'dinkycal-venue-map',
			'dinkycalVenueMap',
			array(
				'searchUrl' => (string) Settings::get( 'map_search_url' ),
				'texts'     => array(
					'click'    => __( 'Click into the map to set the marker.', 'dinkycal' ),
					'notFound' => __( 'The address was not found. Click into the map to set the marker.', 'dinkycal' ),
					'failed'   => __( 'The address search did not answer.', 'dinkycal' ),
					'notReady' => __( 'Set the marker and wait until the map is loaded completely.', 'dinkycal' ),
					'taken'    => __( 'Map picture taken. Save the venue to keep it.', 'dinkycal' ),
					'check'    => __( 'The address has changed: please check the marker.', 'dinkycal' ),
					'dropped'  => __( 'The address has changed: the map is removed on saving unless you take a new one.', 'dinkycal' ),
				),
			)
		);
	}

	/**
	 * Add the metabox.
	 */
	public function add_metabox(): void {
		add_meta_box( 'dinkycal_venue_details', __( 'Venue details', 'dinkycal' ), array( $this, 'render' ), VenuePostType::NAME, 'normal', 'high' );
	}

	/**
	 * Render the metabox.
	 *
	 * @param \WP_Post $post Venue.
	 */
	public function render( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		echo '<div class="dinkycal-fields"><p class="dinkycal-field"><label for="dinkycal-venue-address">' . esc_html__( 'Address', 'dinkycal' ) . '</label>';
		printf(
			'<input type="text" id="dinkycal-venue-address" name="%1$s[address]" value="%2$s" maxlength="255" class="large-text" aria-describedby="dinkycal-help-venue-address">',
			esc_attr( self::FORM_KEY ),
			esc_attr( VenueRepository::address_of( $post->ID ) )
		);
		echo '</p><p class="description" id="dinkycal-help-venue-address">' . esc_html__( 'Street, postcode and city. The address is shown with the event and used for the map link.', 'dinkycal' ) . '</p>';
		$this->render_map( $post->ID );
		echo '</div>';
	}

	/**
	 * Stored map picture and the tools to take one.
	 *
	 * @param int $venue_id Venue ID.
	 */
	private function render_map( int $venue_id ): void {
		$position = Position::of( $venue_id );
		$picture  = Position::image_url( $venue_id );
		$name     = self::FORM_KEY;

		printf(
			'<div class="dinkycal-venue-map" data-dinkycal-venue-mapbox data-lat="%1$s" data-lon="%2$s" data-zoom="%3$s">',
			esc_attr( (string) ( $position['lat'] ?? '' ) ),
			esc_attr( (string) ( $position['lon'] ?? '' ) ),
			esc_attr( (string) ( $position['zoom'] ?? '' ) )
		);
		echo '<p><strong>' . esc_html__( 'Map picture', 'dinkycal' ) . '</strong></p>';
		printf(
			'<img class="dinkycal-venue-preview" data-dinkycal-venue-preview alt="%1$s" src="%2$s"%3$s>',
			esc_attr__( 'Map picture of this venue', 'dinkycal' ),
			esc_url( $picture ),
			'' === $picture ? ' hidden' : ''
		);
		echo '<div data-dinkycal-venue-map-tools hidden><p>';
		echo '<button type="button" class="button" data-dinkycal-venue-search-address>' . esc_html__( 'Find address', 'dinkycal' ) . '</button> ';
		echo '<button type="button" class="button" data-dinkycal-venue-open-map>' . esc_html__( 'Choose on map', 'dinkycal' ) . '</button>';
		echo '</p><p class="description">' . esc_html__( 'Only these buttons contact OpenStreetMap, from your browser.', 'dinkycal' ) . '</p>';
		echo '<ul data-dinkycal-venue-map-results></ul>';
		echo '<div class="dinkycal-venue-map-canvas" data-dinkycal-venue-map hidden></div>';
		echo '<p><button type="button" class="button button-primary" data-dinkycal-venue-take hidden>' . esc_html__( 'Use as map picture', 'dinkycal' ) . '</button></p>';
		echo '<p role="status" data-dinkycal-venue-map-status></p></div>';

		foreach ( array( 'lat', 'lon', 'zoom', 'picture' ) as $field ) {
			echo '<input type="hidden" name="' . esc_attr( $name . '[' . $field . ']' ) . '" data-dinkycal-venue-' . esc_attr( $field ) . ' value="">';
		}

		if ( null !== $position || '' !== $picture ) {
			echo '<p><label><input type="checkbox" name="' . esc_attr( $name . '[remove_map]' ) . '" value="1"> ' . esc_html__( 'Remove position and map picture', 'dinkycal' ) . '</label></p>';
		}

		echo '</div>';
	}

	/**
	 * Save the address and warn about possible duplicates (never blocks saving).
	 *
	 * @param int      $post_id Venue ID.
	 * @param \WP_Post $post    Venue.
	 */
	public function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$form    = isset( $_POST[ self::FORM_KEY ] ) && is_array( $_POST[ self::FORM_KEY ] ) ? wp_unslash( $_POST[ self::FORM_KEY ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Validation::text().
		$address = Validation::text( $form['address'] ?? '', 255 );

		if ( '' === $address ) {
			delete_post_meta( $post_id, VenueRepository::ADDRESS_META );
		} else {
			update_post_meta( $post_id, VenueRepository::ADDRESS_META, $address );
		}

		// After the address: a change of the address drops the old map.
		$this->save_map( $post_id, $form );

		if ( 'publish' === $post->post_status || 'draft' === $post->post_status ) {
			$this->warn_about_duplicates( $post_id, $post->post_title, $address );
		}
	}

	/**
	 * Position and map picture as the map of the form sends them; empty fields leave the stored ones alone.
	 *
	 * @param int                  $venue_id Venue ID.
	 * @param array<string, mixed> $form     Unslashed form values.
	 */
	private function save_map( int $venue_id, array $form ): void {
		if ( ! empty( $form['remove_map'] ) ) {
			Position::forget( $venue_id );

			return;
		}

		$position = Position::parse( $form['lat'] ?? null, $form['lon'] ?? null, $form['zoom'] ?? null );

		if ( null === $position ) {
			return;
		}

		$old   = Position::of( $venue_id );
		$moved = null === $old || abs( $old['lat'] - $position['lat'] ) > 1e-6 || abs( $old['lon'] - $position['lon'] ) > 1e-6;

		Position::save( $venue_id, $position );

		$data   = isset( $form['picture'] ) && is_string( $form['picture'] ) ? $form['picture'] : '';
		$prefix = 'data:image/jpeg;base64,';

		if ( '' === $data ) {
			// A picture of another spot would mislead.
			if ( $moved ) {
				Position::remove_image( $venue_id );
			}

			return;
		}

		$bytes = str_starts_with( $data, $prefix ) && strlen( $data ) <= 2 * Position::MAX_IMAGE_BYTES
			? base64_decode( substr( $data, strlen( $prefix ) ), true ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- picture sent by the form, checked as a JPEG afterwards.
			: false;

		if ( false === $bytes || ! Position::save_image( $venue_id, $bytes ) ) {
			Notices::add( 'warning', __( 'The map picture could not be saved.', 'dinkycal' ) );
		}
	}

	/**
	 * Queue a notice listing similar venues.
	 *
	 * @param int    $post_id Venue ID.
	 * @param string $title   Venue name.
	 * @param string $address Venue address.
	 */
	private function warn_about_duplicates( int $post_id, string $title, string $address ): void {
		$duplicates = VenueRepository::find_duplicates( $title, $address, $post_id );

		if ( array() === $duplicates ) {
			return;
		}

		$names = array_map(
			static function ( array $venue ): string {
				return '' !== $venue['address'] ? $venue['title'] . ' (' . $venue['address'] . ')' : $venue['title'];
			},
			array_slice( $duplicates, 0, 3 )
		);

		Notices::add(
			'warning',
			sprintf(
				/* translators: %s: list of similar venues */
				__( 'A venue with the same name or address already exists: %s. Please check whether this is a duplicate.', 'dinkycal' ),
				implode( '; ', $names )
			)
		);
	}
}
