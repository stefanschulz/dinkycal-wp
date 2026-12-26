<?php
/**
 * Central builder for event queries (scope, range, ordering, search).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Query;

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Tags;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Builds `WP_Query` arguments with named meta clauses (`dinkycal_date_from`, `dinkycal_date_to`, `dinkycal_time_from`).
 *
 * Time logic (specification 02/04): upcoming = `date_to >= today`, archive = `date_to < today`; "today" comes from {@see Time::today()}.
 */
final class EventQuery {

	public const SCOPE_UPCOMING = 'upcoming';
	public const SCOPE_PAST     = 'past';
	public const SCOPE_ALL      = 'all';

	public const QUERY_ARG_SEARCH = 'dinkycal_search';

	/**
	 * Build `WP_Query` arguments.
	 *
	 * Supported `$params`: `scope` (upcoming|past|all), `from`/`to` (YYYY-MM-DD, only narrow the scope),
	 * `search`, `category` (slug), `venue` (ID), `club` (bool, the club tag), `non_club` (bool), `tag` (slug), `notice` (type), `tour` (16-character key), `include_undated` (bool, admin), `hide_cancelled` (bool),
	 * `limit`, `paged`, `post_status`.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 * @return array<string, mixed>
	 */
	public static function args( array $params = array() ): array {
		$scope = isset( $params['scope'] ) && is_string( $params['scope'] ) ? $params['scope'] : self::SCOPE_UPCOMING;
		$scope = in_array( $scope, array( self::SCOPE_UPCOMING, self::SCOPE_PAST, self::SCOPE_ALL ), true ) ? $scope : self::SCOPE_UPCOMING;
		$today = Time::today();
		$desc  = self::SCOPE_UPCOMING !== $scope;

		$meta_query = array(
			'relation' => 'AND',
		);

		$date_clauses = self::date_clauses( $scope, $today, ! empty( $params['include_undated'] ) );

		if ( null !== $date_clauses ) {
			$meta_query[] = $date_clauses;
		}

		$from = isset( $params['from'] ) ? (string) $params['from'] : '';
		$to   = isset( $params['to'] ) ? (string) $params['to'] : '';

		if ( Time::is_valid_date( $from ) ) {
			$meta_query[] = array(
				'key'     => Fields::key( 'date_to' ),
				'value'   => $from,
				'compare' => '>=',
				'type'    => 'DATE',
			);
		}

		if ( Time::is_valid_date( $to ) ) {
			$meta_query[] = array(
				'key'     => Fields::key( 'date_from' ),
				'value'   => $to,
				'compare' => '<=',
				'type'    => 'DATE',
			);
		}

		if ( ! empty( $params['venue'] ) ) {
			$meta_query[] = array(
				'key'   => Fields::key( 'venue_id' ),
				'value' => (string) absint( $params['venue'] ),
			);
		}

		if ( ! empty( $params['tour'] ) && is_string( $params['tour'] ) && '' !== Validation::tour( $params['tour'] ) ) {
			$meta_query[] = array(
				'key'   => Fields::key( 'tour' ),
				'value' => $params['tour'],
			);
		}

		if ( ! empty( $params['hide_cancelled'] ) ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => Fields::key( 'notice' ),
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => Fields::key( 'notice' ),
					'value'   => 'cancelled',
					'compare' => '!=',
				),
			);
		}

		if ( ! empty( $params['notice'] ) && is_string( $params['notice'] ) ) {
			$meta_query[] = array(
				'key'   => Fields::key( 'notice' ),
				'value' => $params['notice'],
			);
		}

		// Named clauses used for ordering. The OR group makes WP_Meta_Query use LEFT JOINs, so events
		// without stored dates (e.g. fresh drafts) are not dropped from unscoped lists.
		$meta_query['dinkycal_order'] = array(
			'relation'           => 'OR',
			'dinkycal_date_from' => array(
				'key'     => Fields::key( 'date_from' ),
				'compare' => 'EXISTS',
				'type'    => 'DATE',
			),
			'dinkycal_no_date'   => array(
				'key'     => Fields::key( 'date_from' ),
				'compare' => 'NOT EXISTS',
			),
		);

		$meta_query['dinkycal_time'] = array(
			'relation'           => 'OR',
			'dinkycal_time_from' => array(
				'key'     => Fields::key( 'time_from' ),
				'compare' => 'EXISTS',
				'type'    => 'TIME',
			),
			'dinkycal_no_time'   => array(
				'key'     => Fields::key( 'time_from' ),
				'compare' => 'NOT EXISTS',
			),
		);

		$direction = $desc ? 'DESC' : 'ASC';

		$args = array(
			'post_type'           => EventPostType::NAME,
			'post_status'         => $params['post_status'] ?? 'publish',
			'meta_query'          => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'orderby'             => array(
				'dinkycal_date_from' => $direction,
				'dinkycal_time_from' => $direction,
				'title'              => 'ASC',
				// A unique last criterion: without it, events that are otherwise equal may repeat or go missing between pages.
				'ID'                 => 'ASC',
			),
			'ignore_sticky_posts' => true,
		);

		if ( isset( $params['limit'] ) ) {
			$args['posts_per_page'] = max( 1, min( 100, absint( $params['limit'] ) ) );
		}

		if ( isset( $params['paged'] ) ) {
			$args['paged'] = max( 1, absint( $params['paged'] ) );
		}

		$tax_query = array( 'relation' => 'AND' );

		if ( ! empty( $params['category'] ) && is_string( $params['category'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'dinkycal_category',
				'field'    => 'slug',
				'terms'    => $params['category'],
			);
		}

		if ( ! empty( $params['tag'] ) && is_string( $params['tag'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'dinkycal_tag',
				'field'    => 'slug',
				'terms'    => sanitize_title( $params['tag'] ),
			);
		}

		if ( ! empty( $params['club'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'dinkycal_tag',
				'field'    => 'slug',
				'terms'    => Tags::club_slug(),
			);
		}

		if ( ! empty( $params['non_club'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'dinkycal_tag',
				'field'    => 'slug',
				'terms'    => Tags::club_slug(),
				'operator' => 'NOT IN',
			);
		}

		if ( count( $tax_query ) > 1 ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		if ( ! empty( $params['search'] ) && is_string( $params['search'] ) ) {
			$args[ self::QUERY_ARG_SEARCH ] = $params['search'];
		}

		/**
		 * Filters the `WP_Query` arguments for events.
		 *
		 * @param array<string, mixed> $args   Query arguments.
		 * @param array<string, mixed> $params Parameters passed to the builder.
		 */
		$filtered = apply_filters( 'dinkycal_event_query_args', $args, $params );

		return is_array( $filtered ) ? $filtered : $args;
	}

	/**
	 * Meta clauses for the time scope.
	 *
	 * @param string $scope           Scope.
	 * @param string $today           Today (`YYYY-MM-DD`).
	 * @param bool   $include_undated Also match events with an empty end date (admin: show undated drafts).
	 * @return array<int|string, mixed>|null
	 */
	private static function date_clauses( string $scope, string $today, bool $include_undated ): ?array {
		if ( self::SCOPE_ALL === $scope ) {
			return null;
		}

		$compare = self::SCOPE_UPCOMING === $scope ? '>=' : '<';

		$dated = array(
			'key'     => Fields::key( 'date_to' ),
			'value'   => $today,
			'compare' => $compare,
			'type'    => 'DATE',
		);

		if ( ! $include_undated ) {
			return $dated;
		}

		return array(
			'relation' => 'OR',
			$dated,
			array(
				'key'     => Fields::key( 'date_to' ),
				'value'   => '',
				'compare' => '=',
			),
		);
	}

	/**
	 * Count events in a scope (all statuses given). Intended for the admin list only.
	 *
	 * @param string          $scope    Scope.
	 * @param string|string[] $statuses Post statuses.
	 */
	public static function count( string $scope, string|array $statuses = 'any' ): int {
		$args                   = self::args(
			array(
				'scope'           => $scope,
				'post_status'     => $statuses,
				'include_undated' => self::SCOPE_UPCOMING === $scope,
			)
		);
		$args['fields']         = 'ids';
		$args['posts_per_page'] = 1;
		$args['no_found_rows']  = false;

		return ( new \WP_Query( $args ) )->found_posts;
	}
}
