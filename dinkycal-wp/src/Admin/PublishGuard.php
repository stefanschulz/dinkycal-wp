<?php
/**
 * Protects the event workflow: the WordPress publish date is never the event date, and events
 * cannot be published without a start date.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into post insertion and the publish box.
 */
final class PublishGuard {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'wp_insert_post_data', array( $this, 'filter_post_data' ), 20, 2 );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_publish_box_hint' ) );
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
