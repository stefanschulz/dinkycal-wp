<?php
/**
 * Venue list screen: columns (address, number of events) and sorting.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Customizes `edit.php?post_type=dinkycal_venue`.
 */
final class VenueList {

	/**
	 * Usage counts for the venues on the current page (one query).
	 *
	 * @var array<int, int>|null
	 */
	private ?array $counts = null;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		$type = VenuePostType::NAME;

		add_filter( "manage_{$type}_posts_columns", array( $this, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'default_order' ) );
		add_filter( 'the_posts', array( $this, 'preload_counts' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_check_filter' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'apply_check_filter' ) );
		add_filter( "bulk_actions-edit-{$type}", array( $this, 'bulk_actions' ) );
		add_filter( "handle_bulk_actions-edit-{$type}", array( $this, 'handle_bulk_action' ), 10, 3 );
	}

	/**
	 * "Check" dropdown above the venue list: venues without events, possible duplicates.
	 *
	 * @param string $post_type Post type of the screen.
	 * @param string $which     `top` or `bottom`.
	 */
	public function render_check_filter( string $post_type, string $which = 'top' ): void {
		if ( VenuePostType::NAME !== $post_type || 'top' !== $which ) {
			return;
		}

		$current = isset( $_GET['dinkycal_check'] ) ? sanitize_key( wp_unslash( $_GET['dinkycal_check'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.

		echo '<label class="screen-reader-text" for="dinkycal-check">' . esc_html__( 'Check venues', 'dinkycal' ) . '</label>';
		echo '<select name="dinkycal_check" id="dinkycal-check">';
		printf( '<option value="">%s</option>', esc_html__( 'All venues', 'dinkycal' ) );
		printf( '<option value="unused"%1$s>%2$s</option>', selected( $current, 'unused', false ), esc_html__( 'Without events', 'dinkycal' ) );
		printf( '<option value="duplicates"%1$s>%2$s</option>', selected( $current, 'duplicates', false ), esc_html__( 'Possible duplicates', 'dinkycal' ) );
		echo '</select>';
	}

	/**
	 * Apply the "Check" filter: only the matching venues, duplicates side by side.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function apply_check_filter( \WP_Query $query ): void {
		global $pagenow;

		if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow || VenuePostType::NAME !== $query->get( 'post_type' ) ) {
			return;
		}

		$check = isset( $_GET['dinkycal_check'] ) ? sanitize_key( wp_unslash( $_GET['dinkycal_check'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.

		if ( 'unused' === $check ) {
			$ids = VenueRepository::without_events();
		} elseif ( 'duplicates' === $check ) {
			$groups = VenueRepository::duplicate_groups();
			$ids    = array() === $groups ? array() : array_merge( ...$groups );
			$query->set( 'orderby', 'post__in' );
		} else {
			return;
		}

		// An empty list must match nothing (post__in with no IDs would match everything).
		$query->set( 'post__in', array() !== $ids ? $ids : array( 0 ) );
	}

	/**
	 * Add "Merge" to the bulk actions.
	 *
	 * @param array<string, string> $actions Actions.
	 * @return array<string, string>
	 */
	public function bulk_actions( array $actions ): array {
		$actions['dinkycal_merge'] = __( 'Merge venues…', 'dinkycal' );

		return $actions;
	}

	/**
	 * Bulk "Merge": continue on the confirmation page.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Bulk action.
	 * @param int[]  $ids      Selected venues.
	 */
	public function handle_bulk_action( string $redirect, string $action, array $ids ): string {
		if ( 'dinkycal_merge' !== $action ) {
			return $redirect;
		}

		if ( count( $ids ) < 2 ) {
			Notices::add( 'warning', __( 'Select at least two venues to merge.', 'dinkycal' ) );

			return $redirect;
		}

		return VenueMerge::url( $ids );
	}

	/**
	 * Columns: Name, Address, Events, Status.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		return array(
			'cb'               => $columns['cb'] ?? '<input type="checkbox">',
			'title'            => __( 'Name', 'dinkycal' ),
			'dinkycal_address' => __( 'Address', 'dinkycal' ),
			'dinkycal_events'  => __( 'Events', 'dinkycal' ),
			'dinkycal_status'  => __( 'Status', 'dinkycal' ),
		);
	}

	/**
	 * Sort venues by name unless another order was chosen.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function default_order( \WP_Query $query ): void {
		global $pagenow;

		if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow || VenuePostType::NAME !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( '' === (string) $query->get( 'orderby' ) ) {
			$query->set( 'orderby', 'title' );
			$query->set( 'order', 'ASC' );
		}
	}

	/**
	 * Count the events of all venues on the page with a single query.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @param \WP_Query  $query Query.
	 * @return \WP_Post[]
	 */
	public function preload_counts( array $posts, \WP_Query $query ): array {
		if ( is_admin() && $query->is_main_query() && VenuePostType::NAME === $query->get( 'post_type' ) ) {
			$this->counts = VenueRepository::usage_counts( wp_list_pluck( $posts, 'ID' ) );
		}

		return $posts;
	}

	/**
	 * Render a custom column cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Venue ID.
	 */
	public function render_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'dinkycal_address':
				echo esc_html( VenueRepository::address_of( $post_id ) );
				break;
			case 'dinkycal_events':
				$count = ( $this->counts ?? VenueRepository::usage_counts( array( $post_id ) ) )[ $post_id ] ?? 0;

				if ( $count > 0 ) {
					printf(
						'<a href="%1$s">%2$d</a>',
						esc_url(
							add_query_arg(
								array(
									'post_type'      => EventPostType::NAME,
									'dinkycal_view'  => 'all',
									'dinkycal_venue' => $post_id,
								),
								admin_url( 'edit.php' )
							)
						),
						(int) $count
					);
				} else {
					echo '0';
				}
				break;
			case 'dinkycal_status':
				$status = get_post_status_object( (string) get_post_status( $post_id ) );
				echo esc_html( null !== $status ? $status->label : '' );
				break;
		}
	}
}
