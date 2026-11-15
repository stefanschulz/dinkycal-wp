<?php
/**
 * Bulk changes of events that need a choice: category, venue, tour (confirmation page with the number of events).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Tours\Tours;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * The bulk actions "Set category…", "Set venue…", "Remove venue…", "Put into a tour…" and "Remove from tour…" cannot carry
 * a value in the list screen. They lead to a confirmation page that names the number of events, asks for the value and,
 * once confirmed, changes the events (each one only if the user may edit it).
 */
final class EventBulk {

	public const PAGE   = 'dinkycal-event-bulk';
	public const ACTION = 'dinkycal_event_bulk';

	private const SCREEN = 'edit-' . EventPostType::NAME;

	private const KINDS = array(
		'dinkycal_set_category' => 'category',
		'dinkycal_set_venue'    => 'venue',
		'dinkycal_remove_venue' => 'remove_venue',
		'dinkycal_set_tour'     => 'tour',
		'dinkycal_remove_tour'  => 'remove_tour',
	);

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'bulk_actions-' . self::SCREEN, array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-' . self::SCREEN, array( $this, 'handle_bulk_action' ), 20, 3 );
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Add the actions to the bulk menu.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public function bulk_actions( array $actions ): array {
		$actions['dinkycal_set_category'] = __( 'Set category…', 'dinkycal' );
		$actions['dinkycal_set_venue']    = __( 'Set venue…', 'dinkycal' );
		$actions['dinkycal_remove_venue'] = __( 'Remove venue…', 'dinkycal' );
		$actions['dinkycal_set_tour']     = __( 'Put into a tour…', 'dinkycal' );
		$actions['dinkycal_remove_tour']  = __( 'Remove from tour…', 'dinkycal' );

		return $actions;
	}

	/**
	 * Continue on the confirmation page.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Bulk action.
	 * @param int[]  $ids      Selected events.
	 */
	public function handle_bulk_action( string $redirect, string $action, array $ids ): string {
		if ( ! isset( self::KINDS[ $action ] ) ) {
			return $redirect;
		}

		return add_query_arg(
			array(
				'page'   => self::PAGE,
				'kind'   => self::KINDS[ $action ],
				'events' => implode( ',', array_map( 'absint', $ids ) ),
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
			__( 'Change events', 'dinkycal' ),
			'',
			'edit_dinkycal_events',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * The selected events the current user may edit.
	 *
	 * @param mixed $raw Comma separated IDs (request value).
	 * @return list<int>
	 */
	private function editable( mixed $raw ): array {
		$ids = array_unique( array_filter( array_map( 'absint', explode( ',', is_string( $raw ) ? $raw : '' ) ) ) );

		return array_values(
			array_filter(
				$ids,
				static fn ( int $id ): bool => EventPostType::NAME === get_post_type( $id ) && current_user_can( 'edit_post', $id )
			)
		);
	}

	/**
	 * Title of the page for a kind of change.
	 *
	 * @param string $kind Kind.
	 */
	private function title( string $kind ): string {
		return match ( $kind ) {
			'category'     => __( 'Set category', 'dinkycal' ),
			'venue'        => __( 'Set venue', 'dinkycal' ),
			'remove_venue' => __( 'Remove venue', 'dinkycal' ),
			'tour'         => __( 'Put into a tour', 'dinkycal' ),
			default        => __( 'Remove from tour', 'dinkycal' ),
		};
	}

	/**
	 * Render the confirmation page.
	 */
	public function render_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only, the action itself is protected by a nonce.
		$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$ids  = $this->editable( isset( $_GET['events'] ) ? sanitize_text_field( wp_unslash( $_GET['events'] ) ) : '' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! in_array( $kind, self::KINDS, true ) || array() === $ids ) {
			wp_die( esc_html__( 'Nothing to change: select events first.', 'dinkycal' ), '', array( 'back_link' => true ) );
		}

		$count = count( $ids );

		echo '<div class="wrap"><h1>' . esc_html( $this->title( $kind ) ) . '</h1>';
		echo '<p><strong>' . esc_html(
			sprintf(
				/* translators: %d: number of events */
				_n( '%d event will be changed.', '%d events will be changed.', $count, 'dinkycal' ),
				$count
			)
		) . '</strong></p><ul class="ul-disc">';

		foreach ( array_slice( $ids, 0, 10 ) as $id ) {
			echo '<li>' . esc_html( get_the_title( $id ) ) . '</li>';
		}

		echo $count > 10 ? '<li>…</li>' : '';
		echo '</ul>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">';
		echo '<input type="hidden" name="events" value="' . esc_attr( implode( ',', $ids ) ) . '">';

		$this->render_value_field( $kind );

		echo '<p>';
		submit_button( __( 'Change events', 'dinkycal' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . EventPostType::NAME ) ) . '">' . esc_html__( 'Cancel', 'dinkycal' ) . '</a></p></form></div>';
	}

	/**
	 * The field that carries the value for the chosen kind of change.
	 *
	 * @param string $kind Kind.
	 */
	private function render_value_field( string $kind ): void {
		switch ( $kind ) {
			case 'category':
				$terms = get_terms(
					array(
						'taxonomy'   => CategoryTaxonomy::NAME,
						'hide_empty' => false,
					)
				);

				echo '<p><label for="dinkycal-bulk-value">' . esc_html__( 'Category', 'dinkycal' ) . '</label> <select id="dinkycal-bulk-value" name="value"><option value="0">' . esc_html__( '— none —', 'dinkycal' ) . '</option>';

				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					printf( '<option value="%1$d">%2$s</option>', (int) $term->term_id, esc_html( $term->name ) );
				}

				echo '</select></p>';
				break;
			case 'venue':
				echo '<p><label for="dinkycal-bulk-value">' . esc_html__( 'Venue', 'dinkycal' ) . '</label> <select id="dinkycal-bulk-value" name="value">';

				foreach ( VenueRepository::all() as $venue ) {
					printf( '<option value="%1$d">%2$s</option>', (int) $venue['id'], esc_html( VenuePicker::label( $venue['title'], $venue['address'] ) ) );
				}

				echo '</select></p>';
				break;
			case 'remove_venue':
				echo '<p>' . esc_html__( 'The venue is removed from the events. Its name and address stay in each event as free text.', 'dinkycal' ) . '</p>';
				break;
			case 'tour':
				echo '<p><label for="dinkycal-bulk-value">' . esc_html__( 'Tour', 'dinkycal' ) . '</label> <select id="dinkycal-bulk-value" name="value"><option value="new">' . esc_html__( 'A new tour with these events', 'dinkycal' ) . '</option>';

				foreach ( Tours::options() as $key => $label ) {
					printf( '<option value="%1$s">%2$s</option>', esc_attr( $key ), esc_html( $label ) );
				}

				echo '</select></p>';
				break;
			default:
				echo '<p>' . esc_html__( 'The events leave their tour. The other dates of the tour stay together.', 'dinkycal' ) . '</p>';
		}
	}

	/**
	 * Confirmed action.
	 */
	public function handle(): void {
		check_admin_referer( self::ACTION );

		$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
		$ids   = $this->editable( isset( $_POST['events'] ) ? sanitize_text_field( wp_unslash( $_POST['events'] ) ) : '' );

		if ( ! in_array( $kind, self::KINDS, true ) || array() === $ids ) {
			wp_die( esc_html__( 'Nothing to change: select events first.', 'dinkycal' ), '', array( 'back_link' => true ) );
		}

		$changed = self::apply( $kind, $value, $ids );

		wp_safe_redirect(
			add_query_arg(
				array(
					'dinkycal_bulk_changed' => $changed,
					'dinkycal_bulk_skipped' => 0,
				),
				admin_url( 'edit.php?post_type=' . EventPostType::NAME )
			)
		);
		exit;
	}

	/**
	 * Change the events.
	 *
	 * @param string $kind  Kind (`category`, `venue`, `remove_venue`, `tour`, `remove_tour`).
	 * @param string $value Chosen value (category ID, venue ID, tour key or `new`).
	 * @param int[]  $ids   Event IDs (already checked for permission).
	 * @return int Number of events changed.
	 */
	public static function apply( string $kind, string $value, array $ids ): int {
		$changed = 0;
		$tour    = 'new' === $value ? Tours::new_key() : $value;
		$venue   = absint( $value );
		$term    = absint( $value );

		if ( 'tour' === $kind && '' === Validation::tour( $tour ) ) {
			return 0;
		}

		if ( 'venue' === $kind && VenuePostType::NAME !== get_post_type( $venue ) ) {
			return 0;
		}

		if ( 'category' === $kind && 0 !== $term && ! term_exists( $term, CategoryTaxonomy::NAME ) ) {
			return 0;
		}

		foreach ( $ids as $id ) {
			switch ( $kind ) {
				case 'category':
					wp_set_object_terms( $id, 0 === $term ? array() : array( $term ), CategoryTaxonomy::NAME );
					break;
				case 'venue':
					update_post_meta( $id, Fields::key( 'venue_id' ), (string) $venue );
					break;
				case 'remove_venue':
					VenueRepository::detach_event( $id );
					break;
				case 'tour':
					update_post_meta( $id, Fields::key( 'tour' ), $tour );
					break;
				default:
					delete_post_meta( $id, Fields::key( 'tour' ) );
			}

			clean_post_cache( $id );
			++$changed;
		}

		return $changed;
	}
}
