<?php
/**
 * Venue data access: lookup, duplicates, creation, usage counts, detaching from events.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Venues;

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the admin needs to know about venues.
 */
final class VenueRepository {

	public const ADDRESS_META = '_dinkycal_address';

	/**
	 * All non-trashed venues, lightweight.
	 *
	 * @return list<array{id: int, title: string, address: string}>
	 */
	public static function all(): array {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT p.ID AS id, p.post_title AS title, pm.meta_value AS address
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
				WHERE p.post_type = %s AND p.post_status IN ('publish', 'draft', 'pending', 'private')
				ORDER BY p.post_title ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::ADDRESS_META,
				VenuePostType::NAME
			),
			ARRAY_A
		);

		$result = array();

		foreach ( (array) $rows as $row ) {
			$result[] = array(
				'id'      => (int) $row['id'],
				'title'   => (string) $row['title'],
				'address' => (string) ( $row['address'] ?? '' ),
			);
		}

		return $result;
	}

	/**
	 * Published venues matching a search text: name contains it, or the address starts with it.
	 *
	 * @param string $term  Search text (empty = first venues alphabetically).
	 * @param int    $limit Maximum number of results.
	 * @return list<array{id: int, title: string, address: string}>
	 */
	public static function search( string $term, int $limit = 50 ): array {
		global $wpdb;

		$term = trim( $term );
		$like = $wpdb->esc_like( $term );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT p.ID AS id, p.post_title AS title, pm.meta_value AS address
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
				WHERE p.post_type = %s AND p.post_status = 'publish'
				AND ( %s = '' OR p.post_title LIKE %s OR pm.meta_value LIKE %s )
				ORDER BY p.post_title ASC
				LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::ADDRESS_META,
				VenuePostType::NAME,
				$term,
				'%' . $like . '%',
				$like . '%',
				max( 1, min( 100, $limit ) )
			),
			ARRAY_A
		);

		$result = array();

		foreach ( (array) $rows as $row ) {
			$result[] = array(
				'id'      => (int) $row['id'],
				'title'   => (string) $row['title'],
				'address' => (string) ( $row['address'] ?? '' ),
			);
		}

		return $result;
	}

	/**
	 * Groups of venues that look like duplicates (same normalized name, or same non-empty normalized address),
	 * each group sorted by name, groups sorted by their first venue.
	 *
	 * @return list<list<int>> Venue IDs per group (at least two each).
	 */
	public static function duplicate_groups(): array {
		$venues = self::all();
		$parent = array();

		$find = static function ( int $id ) use ( &$parent ): int {
			while ( $parent[ $id ] !== $id ) {
				$parent[ $id ] = $parent[ $parent[ $id ] ];
				$id            = $parent[ $id ];
			}

			return $id;
		};

		// First venue seen per key; later venues with the same key join its group.
		$seen = array(
			'name'    => array(),
			'address' => array(),
		);

		foreach ( $venues as $venue ) {
			$parent[ $venue['id'] ] = $venue['id'];
			$keys                   = array(
				'name'    => Normalizer::name( $venue['title'] ),
				'address' => Normalizer::address( $venue['address'] ),
			);

			foreach ( $keys as $kind => $key ) {
				if ( '' === $key ) {
					continue;
				}

				if ( isset( $seen[ $kind ][ $key ] ) ) {
					$parent[ $find( $venue['id'] ) ] = $find( $seen[ $kind ][ $key ] );
				} else {
					$seen[ $kind ][ $key ] = $venue['id'];
				}
			}
		}

		$groups = array();

		foreach ( $venues as $venue ) {
			$groups[ $find( $venue['id'] ) ][] = $venue['id'];
		}

		return array_values( array_filter( $groups, static fn ( array $group ): bool => count( $group ) > 1 ) );
	}

	/**
	 * Venues that no event uses.
	 *
	 * @return list<int> Venue IDs.
	 */
	public static function without_events(): array {
		$ids    = wp_list_pluck( self::all(), 'id' );
		$counts = self::usage_counts( $ids );

		return array_values( array_filter( array_map( 'intval', $ids ), static fn ( int $id ): bool => 0 === ( $counts[ $id ] ?? 0 ) ) );
	}

	/**
	 * Merge venues: every event of the removed venues moves to the one that stays, then the others are deleted for good.
	 *
	 * @param int   $keep   Venue that stays.
	 * @param int[] $remove Venues to merge into it (the kept one is ignored).
	 * @return array{moved: int, removed: list<array{title: string, address: string}>}
	 */
	public static function merge( int $keep, array $remove ): array {
		$result = array(
			'moved'   => 0,
			'removed' => array(),
		);

		foreach ( array_unique( array_map( 'absint', $remove ) ) as $venue_id ) {
			$venue = get_post( $venue_id );

			if ( $venue_id === $keep || null === $venue || VenuePostType::NAME !== $venue->post_type ) {
				continue;
			}

			foreach ( self::event_ids_using( $venue_id ) as $event_id ) {
				update_post_meta( $event_id, Fields::key( 'venue_id' ), (string) $keep );
				clean_post_cache( $event_id );
				++$result['moved'];
			}

			$result['removed'][] = array(
				'title'   => $venue->post_title,
				'address' => self::address_of( $venue_id ),
			);

			wp_delete_post( $venue_id, true );
		}

		return $result;
	}

	/**
	 * Address of a venue.
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function address_of( int $venue_id ): string {
		return (string) get_post_meta( $venue_id, self::ADDRESS_META, true );
	}

	/**
	 * Venues that look like the given one: same normalized name, or same non-empty normalized address.
	 *
	 * @param string $name       Venue name.
	 * @param string $address    Venue address.
	 * @param int    $exclude_id Venue to ignore (the one being saved).
	 * @return list<array{id: int, title: string, address: string, reason: string}> `reason` is `name` or `address`.
	 */
	public static function find_duplicates( string $name, string $address, int $exclude_id = 0 ): array {
		$name_key    = Normalizer::name( $name );
		$address_key = Normalizer::address( $address );
		$found       = array();

		foreach ( self::all() as $venue ) {
			if ( $venue['id'] === $exclude_id ) {
				continue;
			}

			if ( '' !== $name_key && Normalizer::name( $venue['title'] ) === $name_key ) {
				$found[] = $venue + array( 'reason' => 'name' );
			} elseif ( '' !== $address_key && Normalizer::address( $venue['address'] ) === $address_key ) {
				$found[] = $venue + array( 'reason' => 'address' );
			}
		}

		return $found;
	}

	/**
	 * An existing venue with the same name AND the same address (reused instead of creating a second one).
	 *
	 * @param string $name    Venue name.
	 * @param string $address Venue address.
	 * @return int Venue ID, 0 if none.
	 */
	public static function find_exact( string $name, string $address ): int {
		foreach ( self::all() as $venue ) {
			if ( Normalizer::same_venue( $name, $address, $venue['title'], $venue['address'] ) && 'publish' === get_post_status( $venue['id'] ) ) {
				return $venue['id'];
			}
		}

		return 0;
	}

	/**
	 * Create a venue, or reuse an existing one with the same name and address.
	 *
	 * @param string $name    Venue name.
	 * @param string $address Venue address.
	 * @return array{id: int, title: string, address: string, reused: bool}|null Null if the name is empty or creation failed.
	 */
	public static function create_or_reuse( string $name, string $address ): ?array {
		$name    = Validation::text( $name, 200 );
		$address = Validation::text( $address, 255 );

		if ( '' === $name ) {
			return null;
		}

		$existing = self::find_exact( $name, $address );

		if ( $existing > 0 ) {
			return array(
				'id'      => $existing,
				'title'   => get_the_title( $existing ),
				'address' => self::address_of( $existing ),
				'reused'  => true,
			);
		}

		$venue_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => VenuePostType::NAME,
					'post_status' => 'publish',
					'post_title'  => $name,
				)
			),
			true
		);

		if ( is_wp_error( $venue_id ) || 0 === $venue_id ) {
			return null;
		}

		if ( '' !== $address ) {
			update_post_meta( $venue_id, self::ADDRESS_META, $address );
		}

		return array(
			'id'      => (int) $venue_id,
			'title'   => $name,
			'address' => $address,
			'reused'  => false,
		);
	}

	/**
	 * Number of events (not trashed) per venue.
	 *
	 * @param int[] $venue_ids Venue IDs.
	 * @return array<int, int> Venue ID => events.
	 */
	public static function usage_counts( array $venue_ids ): array {
		global $wpdb;

		$venue_ids = array_values( array_filter( array_map( 'absint', $venue_ids ) ) );

		if ( array() === $venue_ids ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $venue_ids ), '%s' ) );

		$sql = "SELECT pm.meta_value AS venue_id, COUNT(*) AS events
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} e ON e.ID = pm.post_id
				WHERE pm.meta_key = %s AND e.post_type = %s AND e.post_status NOT IN ('trash', 'auto-draft')
				AND pm.meta_value IN ({$placeholders})
				GROUP BY pm.meta_value";

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( $sql, array_merge( array( Fields::key( 'venue_id' ), EventPostType::NAME ), array_map( 'strval', $venue_ids ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			ARRAY_A
		);

		$counts = array();

		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['venue_id'] ] = (int) $row['events'];
		}

		return $counts;
	}

	/**
	 * Events using a venue (every status except auto-draft, trash included).
	 *
	 * @param int $venue_id Venue ID.
	 * @param int $limit    Maximum number of events (-1 for all).
	 * @return int[] Event IDs.
	 */
	public static function event_ids_using( int $venue_id, int $limit = -1 ): array {
		$statuses = array_values( array_diff( array_keys( get_post_stati() ), array( 'auto-draft' ) ) );
		$statuses = array_unique( array_merge( $statuses, array( 'trash' ) ) );

		$query = new \WP_Query(
			array(
				'post_type'      => EventPostType::NAME,
				'post_status'    => $statuses,
				'fields'         => 'ids',
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => Fields::key( 'venue_id' ),
						'value' => (string) $venue_id,
					),
				),
			)
		);

		return array_map( 'intval', $query->posts );
	}

	/**
	 * Turn the venue of every event using it into free text (name and address) and unlink it.
	 *
	 * @param int $venue_id Venue ID.
	 * @return int Number of events changed.
	 */
	public static function detach_from_events( int $venue_id ): int {
		$ids = self::event_ids_using( $venue_id );

		foreach ( $ids as $event_id ) {
			self::detach_event( $event_id );
		}

		return count( $ids );
	}

	/**
	 * Turn the venue of one event into free text (name and address) and unlink it.
	 *
	 * @param int $event_id Event ID.
	 */
	public static function detach_event( int $event_id ): void {
		$venue_id = absint( get_post_meta( $event_id, Fields::key( 'venue_id' ), true ) );

		if ( $venue_id > 0 && null !== get_post( $venue_id ) ) {
			update_post_meta( $event_id, Fields::key( 'location' ), get_the_title( $venue_id ) );

			$address = self::address_of( $venue_id );

			if ( '' !== $address ) {
				update_post_meta( $event_id, Fields::key( 'address' ), $address );
			}
		}

		delete_post_meta( $event_id, Fields::key( 'venue_id' ) );
		clean_post_cache( $event_id );
	}
}
