<?php
/**
 * Data migrations between plugin versions.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Each migration is idempotent: running it twice changes nothing the second time.
 */
final class Migration {

	/**
	 * Meta key of the former "club event" flag.
	 */
	public const CLUB_FLAG_META = '_dinkycal_club_event';

	/**
	 * Version 0.11.0: events with the club flag get the club tag (created if needed), then the flag is deleted.
	 *
	 * @return int Number of events that were tagged.
	 */
	public static function club_flag_to_tag(): int {
		$ids = get_posts(
			array(
				'post_type'      => EventPostType::NAME,
				'post_status'    => array_keys( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::CLUB_FLAG_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_compare'   => 'EXISTS',
			)
		);

		$tagged = 0;

		foreach ( $ids as $id ) {
			$id = (int) $id;

			if ( '1' === (string) get_post_meta( $id, self::CLUB_FLAG_META, true ) ) {
				Tags::set_club( $id, true );
				++$tagged;
			}

			delete_post_meta( $id, self::CLUB_FLAG_META );
		}

		return $tagged;
	}
}
