<?php
/**
 * Protects the event workflow: the WordPress publish date is never the event date, and events
 * cannot be published without a start date and a category.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into post insertion and the publish box.
 */
final class PublishGuard {

	/**
	 * Statuses in which an event counts as published.
	 */
	private const PUBLIC_STATUSES = array( 'publish', 'private' );

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'wp_insert_post_data', array( $this, 'filter_post_data' ), 20, 2 );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_publish_box_hint' ) );
		add_action( 'transition_post_status', array( $this, 'remember_publication' ), 10, 3 );
		add_action( 'wp_after_insert_post', array( $this, 'require_category_after_list_edit' ), 10, 4 );
		add_filter( 'rest_pre_insert_' . EventPostType::NAME, array( $this, 'require_for_api' ), 20, 2 );
	}

	/**
	 * Whether an event has a category. Without any category on the site there is nothing to require.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function has_category( int $post_id ): bool {
		$assigned = wp_get_object_terms( $post_id, CategoryTaxonomy::NAME, array( 'fields' => 'ids' ) );

		if ( is_array( $assigned ) && array() !== $assigned ) {
			return true;
		}

		return 0 === (int) wp_count_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
			)
		);
	}

	/**
	 * Note that an event has just been published. The block editor saves the form in a second request,
	 * which cannot tell a new publication from an update otherwise.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function remember_publication( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( EventPostType::NAME === $post->post_type && in_array( $new_status, self::PUBLIC_STATUSES, true ) && ! in_array( $old_status, self::PUBLIC_STATUSES, true ) ) {
			set_transient( self::publication_key( $post->ID ), 1, 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Whether the event was published just now; asking clears the note.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function take_publication( int $post_id ): bool {
		$published = (bool) get_transient( self::publication_key( $post_id ) );
		delete_transient( self::publication_key( $post_id ) );

		return $published;
	}

	/**
	 * Bulk edit and quick edit: an event published there without a category goes back to draft.
	 * Runs after the terms of the request have been saved.
	 *
	 * @param int           $post_id     Post ID.
	 * @param \WP_Post      $post        Post.
	 * @param bool          $update      Whether this is an update.
	 * @param \WP_Post|null $post_before Post before the update.
	 */
	public function require_category_after_list_edit( int $post_id, \WP_Post $post, bool $update, ?\WP_Post $post_before ): void {
		if ( EventPostType::NAME !== $post->post_type || ! in_array( $post->post_status, self::PUBLIC_STATUSES, true ) || ! $this->is_list_edit() ) {
			return;
		}

		// Events already published without a category (older or imported ones) are not taken offline.
		if ( null !== $post_before && in_array( $post_before->post_status, self::PUBLIC_STATUSES, true ) ) {
			return;
		}

		if ( self::has_category( $post_id ) ) {
			return;
		}

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);
		Notices::add(
			'error',
			sprintf(
				/* translators: %s: event title */
				__( '"%s" has no category and stays a draft. Please choose a category first.', 'dinkycal' ),
				wp_strip_all_tags( $post->post_title )
			)
		);
	}

	/**
	 * REST API: a client other than the editor cannot publish an event without date or category.
	 * The block editor sends both with the form, in a second request (see EventMetabox).
	 *
	 * @param \stdClass|\WP_Error $prepared Post about to be written.
	 * @param \WP_REST_Request    $request  Request.
	 * @return \stdClass|\WP_Error
	 */
	public function require_for_api( $prepared, \WP_REST_Request $request ) {
		if ( is_wp_error( $prepared ) || ! in_array( $prepared->post_status ?? '', array( 'publish', 'future', 'private' ), true ) ) {
			return $prepared;
		}

		$post_id = (int) ( $prepared->ID ?? 0 );

		// Events already published are not held back.
		if ( $post_id > 0 && in_array( get_post_status( $post_id ), self::PUBLIC_STATUSES, true ) ) {
			return $prepared;
		}

		if ( $this->is_editor_request( $request ) ) {
			return $prepared;
		}

		$meta = $request->get_param( 'meta' );
		$date = is_array( $meta ) && array_key_exists( Fields::key( 'date_from' ), $meta )
			? (string) Validation::sanitize_single( 'date_from', $meta[ Fields::key( 'date_from' ) ] )
			: ( $post_id > 0 ? (string) EventMeta::get( $post_id )['date_from'] : '' );

		if ( '' === $date ) {
			return new \WP_Error( 'dinkycal_missing_date', __( 'An event needs a date before it can be published.', 'dinkycal' ), array( 'status' => 400 ) );
		}

		$taxonomy = get_taxonomy( CategoryTaxonomy::NAME );
		$terms    = false === $taxonomy ? null : $request->get_param( (string) $taxonomy->rest_base );

		if ( null === $terms ) {
			$has_category = $post_id > 0 ? self::has_category( $post_id ) : 0 === $this->category_count();
		} else {
			$known        = array_filter( array_map( 'absint', (array) $terms ), static fn ( int $id ): bool => null !== term_exists( $id, CategoryTaxonomy::NAME ) );
			$has_category = array() !== $known || 0 === $this->category_count();
		}

		if ( ! $has_category ) {
			return new \WP_Error( 'dinkycal_missing_category', __( 'An event needs a category before it can be published.', 'dinkycal' ), array( 'status' => 400 ) );
		}

		return $prepared;
	}

	/**
	 * Whether the request comes from a logged-in browser session (the editor), not from an API client.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function is_editor_request( \WP_REST_Request $request ): bool {
		$nonce = $request->get_header( 'x_wp_nonce' ) ?? $request->get_param( '_wpnonce' );

		return is_string( $nonce ) && false !== wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' );
	}

	/**
	 * Number of categories on the site.
	 */
	private function category_count(): int {
		return (int) wp_count_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
			)
		);
	}

	/**
	 * Transient name of the publication note.
	 *
	 * @param int $post_id Event ID.
	 */
	private static function publication_key( int $post_id ): string {
		return 'dinkycal_published_' . $post_id;
	}

	/**
	 * Never schedule events for the future via the publish date; block publishing without a date
	 * for bulk edit and quick edit (the metabox save has its own check, see EventMetabox).
	 *
	 * @param array<string, mixed> $data    Slashed post data to be saved.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public function filter_post_data( array $data, array $postarr ): array {
		if ( EventPostType::NAME !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}

		// The publish date is not the event date: a future publish date must not hide the event as "scheduled".
		if ( 'future' === $data['post_status'] ) {
			$data['post_status']   = 'publish';
			$data['post_date']     = current_time( 'mysql' );
			$data['post_date_gmt'] = current_time( 'mysql', true );
		}

		if ( 'publish' === $data['post_status'] && $this->is_list_edit() ) {
			$post_id = (int) ( $postarr['ID'] ?? 0 );

			if ( $post_id > 0 && '' === EventMeta::get( $post_id )['date_from'] ) {
				$data['post_status'] = 'draft';

				Notices::add(
					'error',
					sprintf(
						/* translators: %s: event title */
						__( '"%s" has no date and stays a draft. Please enter a date under "Event details" first.', 'dinkycal' ),
						wp_strip_all_tags( (string) ( $data['post_title'] ?? '' ) )
					)
				);
			}
		}

		return $data;
	}

	/**
	 * Explain the publish date in the classic publish box.
	 *
	 * @param \WP_Post|null $post Current post.
	 */
	public function render_publish_box_hint( ?\WP_Post $post = null ): void {
		if ( null === $post || EventPostType::NAME !== $post->post_type ) {
			return;
		}

		echo '<div class="misc-pub-section dinkycal-publish-hint"><span class="description">';
		esc_html_e( 'The date here is only the publication date. Enter the date of the event under "Event details".', 'dinkycal' );
		echo '</span></div>';
	}

	/**
	 * Whether the current request is a bulk edit or an inline (quick) edit from the list screen.
	 * Core verifies the nonces of those requests itself; this only classifies the request.
	 */
	private function is_list_edit(): bool {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_REQUEST['bulk_edit'] ) ) {
			return true;
		}

		return wp_doing_ajax() && isset( $_POST['action'] ) && 'inline-save' === $_POST['action'];
		// phpcs:enable WordPress.Security.NonceVerification
	}
}
