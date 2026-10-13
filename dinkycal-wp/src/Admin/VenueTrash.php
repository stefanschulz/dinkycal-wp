<?php
/**
 * Trashing and deleting venues that events still use: no silent orphans.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * A venue in use cannot be trashed directly. The row action leads to a confirmation page that explains
 * what happens (name and address become free text in the events); the confirmed action does exactly that.
 * Permanent deletion always converts the events first.
 */
final class VenueTrash {

	public const PAGE   = 'dinkycal-venue-trash';
	public const ACTION = 'dinkycal_venue_detach';

	/**
	 * Venue currently being trashed by the confirmed action (bypasses the guard).
	 */
	private int $confirmed_id = 0;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'pre_trash_post', array( $this, 'guard_trash' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'detach_before_delete' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 20, 2 );
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * URL of the confirmation page.
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function confirm_url( int $venue_id ): string {
		return add_query_arg(
			array(
				'page'  => self::PAGE,
				'venue' => $venue_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Abort trashing a venue that events use.
	 *
	 * @param bool|null $trash Whether to go on (null = yes).
	 * @param \WP_Post  $post  Post being trashed.
	 * @return bool|null
	 */
	public function guard_trash( ?bool $trash, \WP_Post $post ): ?bool {
		if ( VenuePostType::NAME !== $post->post_type || $this->confirmed_id === $post->ID ) {
			return $trash;
		}

		$count = VenueRepository::usage_counts( array( $post->ID ) )[ $post->ID ] ?? 0;

		if ( 0 === $count ) {
			return $trash;
		}

		Notices::add(
			'warning',
			sprintf(
				/* translators: 1: venue name, 2: number of events */
				_n(
					'"%1$s" is used by %2$d event and was not moved to the Trash. Use "Trash…" in the venue list to decide what happens to the event.',
					'"%1$s" is used by %2$d events and was not moved to the Trash. Use "Trash…" in the venue list to decide what happens to the events.',
					$count,
					'dinkycal'
				),
				$post->post_title,
				$count
			)
		);

		return false;
	}

	/**
	 * Permanent deletion: events keep name and address as free text.
	 *
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post.
	 */
	public function detach_before_delete( int $post_id, ?\WP_Post $post = null ): void {
		$post = $post ?? get_post( $post_id );

		if ( null !== $post && VenuePostType::NAME === $post->post_type ) {
			VenueRepository::detach_from_events( $post_id );
		}
	}

	/**
	 * Replace "Trash" by "Trash…" (confirmation) for venues in use.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public function row_actions( array $actions, \WP_Post $post ): array {
		if ( VenuePostType::NAME !== $post->post_type || ! isset( $actions['trash'] ) ) {
			return $actions;
		}

		if ( 0 === ( VenueRepository::usage_counts( array( $post->ID ) )[ $post->ID ] ?? 0 ) ) {
			return $actions;
		}

		$actions['trash'] = sprintf(
			'<a href="%1$s" class="submitdelete">%2$s</a>',
			esc_url( self::confirm_url( $post->ID ) ),
			esc_html__( 'Trash…', 'dinkycal' )
		);

		return $actions;
	}

	/**
	 * Hidden admin page for the confirmation.
	 */
	public function add_page(): void {
		add_submenu_page(
			'',
			__( 'Trash venue', 'dinkycal' ),
			'',
			'delete_dinkycal_venues',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the confirmation page.
	 */
	public function render_page(): void {
		$venue_id = isset( $_GET['venue'] ) ? absint( $_GET['venue'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, the action itself is protected by a nonce.
		$venue    = get_post( $venue_id );

		if ( null === $venue || VenuePostType::NAME !== $venue->post_type || ! current_user_can( 'delete_post', $venue_id ) ) {
			wp_die( esc_html__( 'This venue does not exist or you may not delete it.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		$ids   = VenueRepository::event_ids_using( $venue_id );
		$count = count( $ids );
		$back  = admin_url( 'edit.php?post_type=' . VenuePostType::NAME );

		echo '<div class="wrap"><h1>' . esc_html__( 'Trash venue', 'dinkycal' ) . '</h1>';

		if ( 0 === $count ) {
			echo '<p>' . esc_html__( 'No event uses this venue any more.', 'dinkycal' ) . '</p>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: number of events, 2: venue name */
					_n(
						'%1$d event uses the venue "%2$s". Name and address will be kept in that event as free text.',
						'%1$d events use the venue "%2$s". Name and address will be kept in those events as free text.',
						$count,
						'dinkycal'
					),
					$count,
					$venue->post_title
				)
			) . '</p><ul class="ul-disc">';

			foreach ( array_slice( $ids, 0, 10 ) as $event_id ) {
				echo '<li>' . esc_html( get_the_title( $event_id ) ) . '</li>';
			}

			if ( $count > 10 ) {
				echo '<li>…</li>';
			}

			echo '</ul>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION . '_' . $venue_id );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="venue" value="' . esc_attr( (string) $venue_id ) . '">';
		submit_button( __( 'Keep name and address in the events and move the venue to the Trash', 'dinkycal' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancel', 'dinkycal' ) . '</a></form></div>';
	}

	/**
	 * Confirmed action: convert the events, then trash the venue.
	 */
	public function handle(): void {
		$venue_id = isset( $_POST['venue'] ) ? absint( $_POST['venue'] ) : 0;

		check_admin_referer( self::ACTION . '_' . $venue_id );

		$venue = get_post( $venue_id );

		if ( null === $venue || VenuePostType::NAME !== $venue->post_type || ! current_user_can( 'delete_post', $venue_id ) ) {
			wp_die( esc_html__( 'This venue does not exist or you may not delete it.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		$changed = VenueRepository::detach_from_events( $venue_id );

		$this->confirmed_id = $venue_id;
		wp_trash_post( $venue_id );
		$this->confirmed_id = 0;

		Notices::add(
			'success',
			sprintf(
				/* translators: 1: venue name, 2: number of events */
				_n(
					'"%1$s" was moved to the Trash. %2$d event now shows the name and address as free text.',
					'"%1$s" was moved to the Trash. %2$d events now show the name and address as free text.',
					$changed,
					'dinkycal'
				),
				$venue->post_title,
				$changed
			)
		);

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . VenuePostType::NAME ) );
		exit;
	}
}
