<?php
/**
 * Event search: title, description, free-text location, performers and venue title; every word must match.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Query;

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\PostTypes\VenuePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the default `WP_Query` search for queries carrying the `dinkycal_search` argument.
 *
 * Decision (specification 02, "Agent wählt, dokumentiert und testet"): a `posts_search` filter with correlated
 * sub-selects on post meta and the venue title. No second query, and pagination/counting stay correct.
 */
final class Search {

	/**
	 * Register the filter.
	 */
	public function register(): void {
		add_filter( 'posts_search', array( $this, 'filter_search' ), 10, 2 );
	}

	/**
	 * Build the search SQL for queries with the `dinkycal_search` argument.
	 *
	 * @param string    $search Existing search SQL.
	 * @param \WP_Query $query  Query.
	 */
	public function filter_search( string $search, \WP_Query $query ): string {
		$term = $query->get( EventQuery::QUERY_ARG_SEARCH );

		if ( ! is_string( $term ) || '' === trim( $term ) ) {
			return $search;
		}

		return self::sql( $term );
	}

	/**
	 * Split a search string into words (quoted phrases stay together).
	 *
	 * @param string $term Search string.
	 * @return string[]
	 */
	public static function words( string $term ): array {
		$term = trim( wp_strip_all_tags( $term ) );

		if ( '' === $term ) {
			return array();
		}

		preg_match_all( '/"([^"]+)"|(\S+)/u', $term, $matches, PREG_SET_ORDER );

		$words = array();

		foreach ( $matches as $match ) {
			$word = '' !== ( $match[1] ?? '' ) ? $match[1] : ( $match[2] ?? '' );
			$word = trim( $word, "\"'" );

			if ( '' !== $word && count( $words ) < 8 ) {
				$words[] = $word;
			}
		}

		return array_values( array_unique( $words ) );
	}

	/**
	 * The `AND (...)` SQL fragment for a search string.
	 *
	 * @param string $term Search string.
	 */
	public static function sql( string $term ): string {
		global $wpdb;

		$words = self::words( $term );

		if ( array() === $words ) {
			return '';
		}

		$parts = array();

		foreach ( $words as $word ) {
			$like = '%' . $wpdb->esc_like( $word ) . '%';

			$parts[] = $wpdb->prepare(
				"( {$wpdb->posts}.post_title LIKE %s
					OR {$wpdb->posts}.post_content LIKE %s
					OR {$wpdb->posts}.post_excerpt LIKE %s
					OR EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} pm_loc
						WHERE pm_loc.post_id = {$wpdb->posts}.ID
						AND pm_loc.meta_key IN (%s, %s, %s)
						AND pm_loc.meta_value LIKE %s
					)
					OR EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} pm_ven
						INNER JOIN {$wpdb->posts} venue ON venue.ID = CAST(pm_ven.meta_value AS UNSIGNED)
						WHERE pm_ven.post_id = {$wpdb->posts}.ID
						AND pm_ven.meta_key = %s
						AND venue.post_type = %s
						AND venue.post_title LIKE %s
					)
				)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$like,
				$like,
				$like,
				Fields::key( 'location' ),
				Fields::key( 'address' ),
				Fields::key( 'performers' ),
				$like,
				Fields::key( 'venue_id' ),
				VenuePostType::NAME,
				$like
			);
		}

		return ' AND ( ' . implode( ' AND ', $parts ) . ' ) ';
	}
}
