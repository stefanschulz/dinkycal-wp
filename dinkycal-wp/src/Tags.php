<?php
/**
 * Tags of events, and the one tag that stands for "club events".
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Frontend\Renderer;
use Dinkycal\WP\Meta\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Helpers around the `dinkycal_tag` taxonomy. "Club events" (filter chip, organizer in the structured data, the
 * compatibility mapping of the exchange file) are the events with the tag chosen in the settings (default `verein`).
 */
final class Tags {

	/**
	 * Slug of the club tag.
	 */
	public static function club_slug(): string {
		$slug = sanitize_title( (string) Settings::get( 'club_tag' ) );

		return '' === $slug ? 'verein' : $slug;
	}

	/**
	 * Create the club tag if it does not exist (matched by slug, so a renamed tag is left alone).
	 *
	 * @return int Term ID, 0 on failure.
	 */
	public static function ensure_club_tag(): int {
		$existing = term_exists( self::club_slug(), TagTaxonomy::NAME );

		if ( is_array( $existing ) ) {
			return (int) $existing['term_id'];
		}

		$created = wp_insert_term( __( 'Club', 'dinkycal' ), TagTaxonomy::NAME, array( 'slug' => self::club_slug() ) );

		return is_array( $created ) ? (int) $created['term_id'] : 0;
	}

	/**
	 * Whether an event has the club tag.
	 *
	 * @param int $event_id Event ID.
	 */
	public static function is_club( int $event_id ): bool {
		return has_term( self::club_slug(), TagTaxonomy::NAME, $event_id );
	}

	/**
	 * Add or remove the club tag of an event.
	 *
	 * @param int  $event_id Event ID.
	 * @param bool $club     Whether the event is a club event.
	 */
	public static function set_club( int $event_id, bool $club ): void {
		if ( $club ) {
			self::ensure_club_tag();
			wp_set_object_terms( $event_id, array( self::club_slug() ), TagTaxonomy::NAME, true );
		} else {
			wp_remove_object_terms( $event_id, self::club_slug(), TagTaxonomy::NAME );
		}
	}

	/**
	 * Tags of an event, club tag first, then alphabetical.
	 *
	 * @param int $event_id Event ID.
	 * @return list<array{name: string, slug: string, club: bool, url: string}>
	 */
	public static function of_event( int $event_id ): array {
		$terms = get_the_terms( $event_id, TagTaxonomy::NAME );
		$tags  = array();

		if ( ! is_array( $terms ) ) {
			return $tags;
		}

		// The link leads to the list that holds this event: upcoming or archive.
		$date_to = (string) get_post_meta( $event_id, Fields::key( 'date_to' ), true );
		$scope   = '' !== $date_to && $date_to < Time::today() ? 'past' : 'upcoming';
		$view    = 'past' === $scope ? 'archiv' : 'kommend';

		foreach ( $terms as $term ) {
			$link = get_term_link( $term );

			if ( is_string( $link ) && Renderer::default_scope() !== $scope ) {
				$link = add_query_arg( 'ansicht', $view, $link );
			}

			$tags[] = array(
				'name' => wp_specialchars_decode( $term->name, ENT_QUOTES ),
				'slug' => $term->slug,
				'club' => self::club_slug() === $term->slug,
				'url'  => is_string( $link ) ? $link : '',
			);
		}

		usort(
			$tags,
			static fn ( array $a, array $b ): int => array( ! $a['club'], strtolower( $a['name'] ) ) <=> array( ! $b['club'], strtolower( $b['name'] ) )
		);

		return $tags;
	}
}
