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
