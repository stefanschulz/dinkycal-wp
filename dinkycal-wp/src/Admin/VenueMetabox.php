<?php
/**
 * Venue edit screen: address field and duplicate warning.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\VenuePostType;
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
		echo '</p><p class="description" id="dinkycal-help-venue-address">' . esc_html__( 'Street, postcode and city. The address is shown with the event and used for the map link.', 'dinkycal' ) . '</p></div>';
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

		if ( 'publish' === $post->post_status || 'draft' === $post->post_status ) {
			$this->warn_about_duplicates( $post_id, $post->post_title, $address );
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
