<?php
/**
 * Tours: the same programme on several dates, tied together by a shared key on each event.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Tours;

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * A tour is nothing but a 16-character hex key stored on its events (`_dinkycal_tour`); there is no tour record.
 */
final class Tours {

	/**
	 * Make a new tour key.
	 */
	public static function new_key(): string {
		return bin2hex( random_bytes( 8 ) );
	}

	/**
	 * The existing tours for pickers: key => "Title (12 dates, 2026-10-07 – 2026-11-18)".
	 *
	 * @return array<string, string>
	 */
	public static function options(): array {
		global $wpdb;

		// Fixed meta keys and post type only; nothing user-supplied reaches the query.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT t.meta_value AS tour, MIN(p.post_title) AS first_title, COUNT(*) AS dates, MIN(df.meta_value) AS span_from, MAX(dt.meta_value) AS span_to
				FROM {$wpdb->postmeta} t
				INNER JOIN {$wpdb->posts} p ON p.ID = t.post_id
				LEFT JOIN {$wpdb->postmeta} df ON df.post_id = p.ID AND df.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} dt ON dt.post_id = p.ID AND dt.meta_key = %s
				WHERE t.meta_key = %s AND t.meta_value <> '' AND p.post_type = %s AND p.post_status NOT IN ('trash', 'auto-draft')
				GROUP BY t.meta_value
				ORDER BY first_title ASC, span_from ASC",
				Fields::key( 'date_from' ),
				Fields::key( 'date_to' ),
				Fields::key( 'tour' ),
				EventPostType::NAME
			),
			ARRAY_A
		);

		$options = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$span = '';

			if ( ! empty( $row['span_from'] ) ) {
				$span = ', ' . ( $row['span_from'] === $row['span_to'] || empty( $row['span_to'] ) ? $row['span_from'] : $row['span_from'] . ' – ' . $row['span_to'] );
			}

			$options[ (string) $row['tour'] ] = sprintf(
				/* translators: 1: title of the first event of the tour, 2: number of dates, 3: date span (", 2026-10-07 – 2026-11-18" or empty) */
				_n( '%1$s (%2$d date%3$s)', '%1$s (%2$d dates%3$s)', (int) $row['dates'], 'dinkycal' ),
				(string) $row['first_title'],
				(int) $row['dates'],
				$span
			);
		}

		return $options;
	}

	/**
	 * Number of events (not in the Trash) in a tour.
	 *
	 * @param string $tour Tour key.
	 */
	public static function count( string $tour ): int {
		if ( '' === $tour ) {
			return 0;
		}

		$query = new \WP_Query(
			array(
				'post_type'      => EventPostType::NAME,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'fields'         => 'ids',
				'meta_key'       => Fields::key( 'tour' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $tour, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'  => false,
				'posts_per_page' => 1,
			)
		);

		return $query->found_posts;
	}
}
