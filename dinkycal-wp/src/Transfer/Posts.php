<?php
/**
 * Reads all posts of a type in batches.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Export and import need every event and venue (trash included), in a stable order, without a huge single query.
 */
final class Posts {

	private const BATCH = 200;

	/**
	 * All posts of a type, in ID order, every status except auto-draft.
	 *
	 * @param string $post_type Post type.
	 * @return \WP_Post[]
	 */
	public static function all( string $post_type ): array {
		$posts = array();
		$page  = 1;

		do {
			$found = 0;
			$query = new \WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
					'posts_per_page' => self::BATCH,
					'paged'          => $page,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);

			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$posts[] = $post;
				}
			}

			$found = count( $query->posts );
			++$page;
		} while ( self::BATCH === $found );

		return $posts;
	}
}
