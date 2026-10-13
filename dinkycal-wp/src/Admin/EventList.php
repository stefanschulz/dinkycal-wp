<?php
/**
 * Event list screen: columns, views, filters, search, sorting, bulk actions.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Notice;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Tours\Tours;

defined( 'ABSPATH' ) || exit;

/**
 * Customizes `edit.php?post_type=dinkycal_event`.
 */
final class EventList {

	private const SCREEN = 'edit-' . EventPostType::NAME;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		$type = EventPostType::NAME;

		add_filter( "manage_{$type}_posts_columns", array( $this, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		add_filter( 'manage_edit-' . $type . '_sortable_columns', array( $this, 'sortable_columns' ) );
		add_filter( 'views_' . self::SCREEN, array( $this, 'views' ) );
		add_filter( 'display_post_states', array( $this, 'post_states' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'pre_get_posts' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_filters' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_filter( 'bulk_actions-' . self::SCREEN, array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-' . self::SCREEN, array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
	}

	/**
	 * Columns: Title, Date, Venue, Category, Club, Status.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		return array(
			'cb'                                 => $columns['cb'] ?? '<input type="checkbox">',
			'title'                              => __( 'Title', 'dinkycal' ),
			'dinkycal_date'                      => __( 'Date', 'dinkycal' ),
			'dinkycal_venue'                     => __( 'Venue', 'dinkycal' ),
			'taxonomy-' . CategoryTaxonomy::NAME => __( 'Category', 'dinkycal' ),
			'dinkycal_club'                      => __( 'Club', 'dinkycal' ),
			'dinkycal_status'                    => __( 'Status', 'dinkycal' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @param array<string, string|array{0: string, 1: bool}> $columns Sortable columns.
	 * @return array<string, string|array{0: string, 1: bool}>
	 */
	public function sortable_columns( array $columns ): array {
		$columns['dinkycal_date'] = array( 'dinkycal_date', false );

		return $columns;
	}

	/**
	 * Render a custom column cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Event ID.
	 */
	public function render_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'dinkycal_date':
				echo esc_html( self::format_date( EventMeta::get( $post_id ) ) );
				break;
			case 'dinkycal_venue':
				$this->render_venue( EventMeta::get( $post_id ) );
				break;
			case 'dinkycal_club':
				if ( EventMeta::get( $post_id )['club_event'] ) {
					echo '<span aria-hidden="true">✓</span><span class="screen-reader-text">' . esc_html__( 'Club event', 'dinkycal' ) . '</span>';
				}
				break;
			case 'dinkycal_status':
				$status = get_post_status_object( (string) get_post_status( $post_id ) );
				echo esc_html( null !== $status ? $status->label : '' );
				break;
		}
	}

	/**
	 * Date column text: `dd.mm.yyyy HH:MM`, multi-day `from – to`.
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	public static function format_date( array $meta ): string {
		$from = self::format_day( (string) $meta['date_from'] );

		if ( '' === $from ) {
			return __( 'No date', 'dinkycal' );
		}

		$to   = (string) $meta['date_to'] !== (string) $meta['date_from'] ? self::format_day( (string) $meta['date_to'] ) : '';
		$text = $from;

		if ( '' !== $meta['time_from'] ) {
			$text .= ' ' . $meta['time_from'];
		}

		if ( '' !== $to ) {
			$text .= ' – ' . $to;
		}

		if ( '' !== $meta['time_to'] ) {
			$text .= ( '' !== $to ? ' ' : ' – ' ) . $meta['time_to'];
		}

		return $text;
	}

	/**
	 * `YYYY-MM-DD` to `dd.mm.yyyy`.
	 *
	 * @param string $date Date.
	 */
	private static function format_day( string $date ): string {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ? $m[3] . '.' . $m[2] . '.' . $m[1] : '';
	}

	/**
	 * Venue column: venue title, otherwise the free text in italics.
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	private function render_venue( array $meta ): void {
		if ( (int) $meta['venue_id'] > 0 ) {
			echo esc_html( get_the_title( (int) $meta['venue_id'] ) );

			return;
		}

		if ( '' !== $meta['location'] ) {
			echo '<em>' . esc_html( (string) $meta['location'] ) . '</em>';
		}
	}

	/**
	 * Show the notice badge text next to the title.
	 *
	 * @param array<string, string> $states Post states.
	 * @param \WP_Post              $post   Post.
	 * @return array<string, string>
	 */
	public function post_states( array $states, \WP_Post $post ): array {
		if ( EventPostType::NAME !== $post->post_type ) {
			return $states;
		}

		$meta = EventMeta::get( $post->ID );
		$text = Notice::badge_text( $meta['notice'], $meta['notice_text'] );

		if ( '' !== $text ) {
			$states['dinkycal_notice'] = $text;
		}

		return $states;
	}

	/**
	 * Views above the table: Upcoming (n), Archive (n), All, Drafts, Trash.
	 *
	 * @param array<string, string> $views Default views.
	 * @return array<string, string>
	 */
	public function views( array $views ): array {
		unset( $views );

		$current = $this->current_view();
		$base    = 'edit.php?post_type=' . EventPostType::NAME;
		$counts  = array(
			'upcoming' => EventQuery::count( EventQuery::SCOPE_UPCOMING, array( 'publish', 'draft', 'pending', 'private', 'future' ) ),
			'past'     => EventQuery::count( EventQuery::SCOPE_PAST, array( 'publish', 'draft', 'pending', 'private', 'future' ) ),
			'all'      => EventQuery::count( EventQuery::SCOPE_ALL, array( 'publish', 'draft', 'pending', 'private', 'future' ) ),
			'draft'    => EventQuery::count( EventQuery::SCOPE_ALL, array( 'draft', 'pending' ) ),
			'trash'    => EventQuery::count( EventQuery::SCOPE_ALL, 'trash' ),
		);

		$labels = array(
			'upcoming' => __( 'Upcoming', 'dinkycal' ),
			'past'     => __( 'Archive', 'dinkycal' ),
			'all'      => __( 'All', 'dinkycal' ),
			'draft'    => __( 'Drafts', 'dinkycal' ),
			'trash'    => __( 'Trash', 'dinkycal' ),
		);

		$urls = array(
			'upcoming' => $base . '&dinkycal_view=upcoming',
			'past'     => $base . '&dinkycal_view=past',
			'all'      => $base . '&dinkycal_view=all',
			'draft'    => $base . '&post_status=draft',
			'trash'    => $base . '&post_status=trash',
		);

		$result = array();

		foreach ( $labels as $key => $label ) {
			if ( 'trash' === $key && 0 === $counts[ $key ] ) {
				continue;
			}

			$result[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( admin_url( $urls[ $key ] ) ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				$counts[ $key ]
			);
		}

		return $result;
	}

	/**
	 * Which view is active: upcoming (default), past, all, draft or trash.
	 */
	private function current_view(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';

		if ( 'trash' === $status || 'draft' === $status ) {
			return $status;
		}

		$view = isset( $_GET['dinkycal_view'] ) ? sanitize_key( wp_unslash( $_GET['dinkycal_view'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return in_array( $view, array( 'past', 'all' ), true ) ? $view : 'upcoming';
	}

	/**
	 * Apply view, filters, search and ordering to the main list query.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function pre_get_posts( \WP_Query $query ): void {
		global $pagenow;

		if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow || EventPostType::NAME !== $query->get( 'post_type' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$view   = $this->current_view();
		$params = array(
			'scope'           => match ( $view ) {
				'upcoming' => EventQuery::SCOPE_UPCOMING,
				'past'     => EventQuery::SCOPE_PAST,
				default    => EventQuery::SCOPE_ALL,
			},
			'include_undated' => 'upcoming' === $view,
			'category'        => isset( $_GET['dinkycal_cat'] ) ? sanitize_title( wp_unslash( $_GET['dinkycal_cat'] ) ) : '',
			'venue'           => isset( $_GET['dinkycal_venue'] ) ? absint( $_GET['dinkycal_venue'] ) : 0,
			'club'            => isset( $_GET['dinkycal_club'] ) && '1' === $_GET['dinkycal_club'],
			'non_club'        => isset( $_GET['dinkycal_club'] ) && '0' === $_GET['dinkycal_club'],
			'tour'            => isset( $_GET['dinkycal_tour'] ) ? Validation::tour( sanitize_text_field( wp_unslash( $_GET['dinkycal_tour'] ) ) ) : '',
			'notice'          => isset( $_GET['dinkycal_notice'] ) ? sanitize_key( wp_unslash( $_GET['dinkycal_notice'] ) ) : '',
			'from'            => isset( $_GET['dinkycal_from'] ) ? sanitize_text_field( wp_unslash( $_GET['dinkycal_from'] ) ) : '',
			'to'              => isset( $_GET['dinkycal_to'] ) ? sanitize_text_field( wp_unslash( $_GET['dinkycal_to'] ) ) : '',
		);
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$built = EventQuery::args( $params );

		$query->set( 'meta_query', $built['meta_query'] );

		if ( isset( $built['tax_query'] ) ) {
			$query->set( 'tax_query', $built['tax_query'] );
		}

		if ( 'trash' !== $view && 'draft' !== $view && '' === (string) $query->get( 'post_status' ) ) {
			$query->set( 'post_status', array( 'publish', 'draft', 'pending', 'private', 'future' ) );
		}

		if ( 'title' === $orderby ) {
			$query->set( 'orderby', 'title' );
			$query->set( 'order', $order );
		} else {
			$direction = 'dinkycal_date' === $orderby ? $order : ( 'upcoming' === $view ? 'ASC' : 'DESC' );

			$query->set(
				'orderby',
				array(
					'dinkycal_date_from' => $direction,
					'title'              => 'ASC',
				)
			);
		}

		$this->apply_search( $query );
	}

	/**
	 * Replace the default search: `id:12` jumps to an event, otherwise title/description/venue search.
	 *
	 * @param \WP_Query $query Query.
	 */
	private function apply_search( \WP_Query $query ): void {
		$search = trim( (string) $query->get( 's' ) );

		if ( '' === $search ) {
			return;
		}

		if ( 1 === preg_match( '/^id:\s*(\d+)$/i', $search, $m ) ) {
			$query->set( 'p', absint( $m[1] ) );
			$query->set( 's', '' );
			$query->set( 'meta_query', array() );
			$query->set( 'post_status', 'any' );

			return;
		}

		$query->set( EventQuery::QUERY_ARG_SEARCH, $search );
		$query->set( 's', '' );
	}

	/**
	 * Layout of the filter row (the list screen shares the admin stylesheet of the edit screen).
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_styles( string $hook_suffix ): void {
		$screen = get_current_screen();

		if ( 'edit.php' === $hook_suffix && null !== $screen && EventPostType::NAME === $screen->post_type ) {
			wp_enqueue_style( 'dinkycal-admin', DINKYCAL_URL . 'assets/css/admin.css', array(), EventMetabox::asset_version( 'assets/css/admin.css' ) );
		}
	}

	/**
	 * Filter controls next to the bulk actions.
	 *
	 * @param string $post_type Post type of the screen.
	 * @param string $which     `top` or `bottom`.
	 */
	public function render_filters( string $post_type, string $which = 'top' ): void {
		if ( EventPostType::NAME !== $post_type || 'top' !== $which ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$view = $this->current_view();

		if ( in_array( $view, array( 'past', 'all' ), true ) ) {
			printf( '<input type="hidden" name="dinkycal_view" value="%s">', esc_attr( $view ) );
		}

		$current_cat    = isset( $_GET['dinkycal_cat'] ) ? sanitize_title( wp_unslash( $_GET['dinkycal_cat'] ) ) : '';
		$current_venue  = isset( $_GET['dinkycal_venue'] ) ? absint( $_GET['dinkycal_venue'] ) : 0;
		$current_tour   = isset( $_GET['dinkycal_tour'] ) ? Validation::tour( sanitize_text_field( wp_unslash( $_GET['dinkycal_tour'] ) ) ) : '';
		$current_club   = isset( $_GET['dinkycal_club'] ) && in_array( $_GET['dinkycal_club'], array( '0', '1' ), true ) ? (string) $_GET['dinkycal_club'] : '';
		$current_notice = isset( $_GET['dinkycal_notice'] ) ? sanitize_key( wp_unslash( $_GET['dinkycal_notice'] ) ) : '';
		$current_from   = isset( $_GET['dinkycal_from'] ) ? sanitize_text_field( wp_unslash( $_GET['dinkycal_from'] ) ) : '';
		$current_to     = isset( $_GET['dinkycal_to'] ) ? sanitize_text_field( wp_unslash( $_GET['dinkycal_to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$terms = get_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
			)
		);

		echo '<label class="screen-reader-text" for="dinkycal-filter-cat">' . esc_html__( 'Filter by category', 'dinkycal' ) . '</label>';
		echo '<select name="dinkycal_cat" id="dinkycal-filter-cat"><option value="">' . esc_html__( 'All categories', 'dinkycal' ) . '</option>';

		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $term->slug ), selected( $current_cat, $term->slug, false ), esc_html( $term->name ) );
			}
		}

		echo '</select>';

		$venues = get_posts(
			array(
				'post_type'      => VenuePostType::NAME,
				'post_status'    => 'publish',
				'orderby'        => 'title',
				'order'          => 'ASC',
				'posts_per_page' => 500,
				'no_found_rows'  => true,
			)
		);

		echo '<label class="screen-reader-text" for="dinkycal-filter-venue">' . esc_html__( 'Filter by venue', 'dinkycal' ) . '</label>';
		echo '<select name="dinkycal_venue" id="dinkycal-filter-venue"><option value="0">' . esc_html__( 'All venues', 'dinkycal' ) . '</option>';

		foreach ( $venues as $venue ) {
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $venue->ID, selected( $current_venue, $venue->ID, false ), esc_html( $venue->post_title ) );
		}

		echo '</select>';

		$tours = Tours::options();

		if ( array() !== $tours ) {
			echo '<label class="screen-reader-text" for="dinkycal-filter-tour">' . esc_html__( 'Filter by tour', 'dinkycal' ) . '</label>';
			echo '<select name="dinkycal_tour" id="dinkycal-filter-tour"><option value="">' . esc_html__( 'All tours', 'dinkycal' ) . '</option>';

			foreach ( $tours as $key => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $current_tour, $key, false ), esc_html( $label ) );
			}

			echo '</select>';
		}

		echo '<label class="screen-reader-text" for="dinkycal-filter-notice">' . esc_html__( 'Filter by notice', 'dinkycal' ) . '</label>';
		echo '<select name="dinkycal_notice" id="dinkycal-filter-notice"><option value="">' . esc_html__( 'Any notice', 'dinkycal' ) . '</option>';

		foreach ( Notice::types() as $type => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $type ), selected( $current_notice, $type, false ), esc_html( $label ) );
		}

		echo '</select>';

		echo '<label class="screen-reader-text" for="dinkycal-filter-club">' . esc_html__( 'Filter by club events', 'dinkycal' ) . '</label>';
		echo '<select name="dinkycal_club" id="dinkycal-filter-club">';
		printf( '<option value="">%s</option>', esc_html__( 'All events', 'dinkycal' ) );
		printf( '<option value="1"%1$s>%2$s</option>', selected( $current_club, '1', false ), esc_html__( 'Club events only', 'dinkycal' ) );
		printf( '<option value="0"%1$s>%2$s</option>', selected( $current_club, '0', false ), esc_html__( 'Non-club events only', 'dinkycal' ) );
		echo '</select>';

		// One unit that never breaks apart: "From [date] to [date]".
		printf(
			'<span class="dinkycal-filter-range"><label for="dinkycal-filter-from">%1$s</label> <input type="date" name="dinkycal_from" id="dinkycal-filter-from" value="%2$s"> <label for="dinkycal-filter-to">%3$s</label> <input type="date" name="dinkycal_to" id="dinkycal-filter-to" value="%4$s"></span>',
			esc_html__( 'From', 'dinkycal' ),
			esc_attr( $current_from ),
			esc_html__( 'to', 'dinkycal' ),
			esc_attr( $current_to )
		);
	}

	/**
	 * Add the bulk actions.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public function bulk_actions( array $actions ): array {
		$actions['dinkycal_publish']  = __( 'Publish', 'dinkycal' );
		$actions['dinkycal_draft']    = __( 'Set to draft', 'dinkycal' );
		$actions['dinkycal_club_on']  = __( 'Mark as club event', 'dinkycal' );
		$actions['dinkycal_club_off'] = __( 'Remove club event mark', 'dinkycal' );

		return $actions;
	}

	/**
	 * Handle the bulk actions (nonce and list context are verified by core before this filter runs).
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $action       Action.
	 * @param int[]  $post_ids     Selected events.
	 */
	public function handle_bulk_actions( string $redirect_url, string $action, array $post_ids ): string {
		if ( ! in_array( $action, array( 'dinkycal_publish', 'dinkycal_draft', 'dinkycal_club_on', 'dinkycal_club_off' ), true ) ) {
			return $redirect_url;
		}

		$changed = 0;
		$skipped = 0;

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;

			if ( EventPostType::NAME !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				++$skipped;
				continue;
			}

			switch ( $action ) {
				case 'dinkycal_publish':
					if ( ! current_user_can( 'publish_post', $post_id ) || '' === EventMeta::get( $post_id )['date_from'] ) {
						++$skipped;
						continue 2;
					}
					wp_update_post(
						array(
							'ID'          => $post_id,
							'post_status' => 'publish',
						)
					);
					break;
				case 'dinkycal_draft':
					wp_update_post(
						array(
							'ID'          => $post_id,
							'post_status' => 'draft',
						)
					);
					break;
				case 'dinkycal_club_on':
					update_post_meta( $post_id, Fields::key( 'club_event' ), '1' );
					break;
				case 'dinkycal_club_off':
					delete_post_meta( $post_id, Fields::key( 'club_event' ) );
					break;
			}

			clean_post_cache( $post_id );
			++$changed;
		}

		return add_query_arg(
			array(
				'dinkycal_bulk_changed' => $changed,
				'dinkycal_bulk_skipped' => $skipped,
			),
			$redirect_url
		);
	}

	/**
	 * Result message after a bulk action.
	 */
	public function bulk_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET['dinkycal_bulk_changed'] ) ) {
			return;
		}

		$changed = absint( $_GET['dinkycal_bulk_changed'] );
		$skipped = isset( $_GET['dinkycal_bulk_skipped'] ) ? absint( $_GET['dinkycal_bulk_skipped'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$text = sprintf(
			/* translators: %d: number of events */
			_n( '%d event changed.', '%d events changed.', $changed, 'dinkycal' ),
			$changed
		);

		if ( $skipped > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: %d: number of events */
				_n( '%d event was skipped (missing date or permission).', '%d events were skipped (missing date or permission).', $skipped, 'dinkycal' ),
				$skipped
			);
		}

		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', $skipped > 0 ? 'warning' : 'success', esc_html( $text ) );
	}

	/**
	 * Add the "Duplicate" row action.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Event.
	 * @return array<string, string>
	 */
	public function row_actions( array $actions, \WP_Post $post ): array {
		if ( EventPostType::NAME !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) || 'trash' === $post->post_status ) {
			return $actions;
		}

		$actions['dinkycal_duplicate'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( DuplicateAction::url( $post->ID ) ),
			/* translators: %s: event title */
			esc_attr( sprintf( __( 'Duplicate "%s" as a draft', 'dinkycal' ), $post->post_title ) ),
			esc_html__( 'Duplicate', 'dinkycal' )
		);

		return $actions;
	}
}
