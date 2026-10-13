<?php
/**
 * Builds the iCalendar data of an event post.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Feeds;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Notice;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the WordPress side (posts, meta, venues, terms) to the pure {@see IcalWriter}.
 */
final class IcalEvent {

	/**
	 * The writer input for an event.
	 *
	 * @param \WP_Post $post Event.
	 * @return array<string, mixed>
	 */
	public static function data( \WP_Post $post ): array {
		$meta = EventMeta::get( $post->ID );

		if ( $meta['venue_id'] > 0 ) {
			$place   = IcalWriter::html_to_text( (string) get_post_field( 'post_title', $meta['venue_id'] ) );
			$address = VenueRepository::address_of( $meta['venue_id'] );
		} else {
			$place   = $meta['location'];
			$address = $meta['address'];
		}

		$terms = get_the_terms( $post, CategoryTaxonomy::NAME );
		$names = is_array( $terms ) ? array_map( array( IcalWriter::class, 'html_to_text' ), wp_list_pluck( $terms, 'name' ) ) : array();

		return array(
			'uid'         => self::uid( $post->ID ),
			'modified'    => self::utc( $post->post_modified_gmt ),
			'created'     => self::utc( $post->post_date_gmt ),
			'date_from'   => $meta['date_from'],
			'date_to'     => $meta['date_to'],
			'time_from'   => $meta['time_from'],
			'time_to'     => $meta['time_to'],
			'summary'     => IcalWriter::html_to_text( $post->post_title ),
			'location'    => implode( ', ', array_filter( array( trim( $place ), trim( $address ) ), static fn ( string $part ): bool => '' !== $part ) ),
			'description' => self::description( $post, $meta ),
			'url'         => (string) get_permalink( $post ),
			'categories'  => implode( ',', array_map( 'strval', $names ) ),
			'cancelled'   => 'cancelled' === $meta['notice'],
		);
	}

	/**
	 * Stable identifier: `dinkycal-<post id>@<host>`. It does not change when the event is renamed.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function uid( int $post_id ): string {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		return 'dinkycal-' . $post_id . '@' . ( '' !== $host ? $host : 'localhost' );
	}

	/**
	 * `YYYYMMDDTHHMMSSZ` from a GMT datetime of the database, empty for placeholders.
	 *
	 * @param string $mysql_gmt GMT datetime (`Y-m-d H:i:s`).
	 */
	private static function utc( string $mysql_gmt ): string {
		if ( '' === $mysql_gmt || str_starts_with( $mysql_gmt, '0000-00-00' ) ) {
			return '';
		}

		$date = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $mysql_gmt, new \DateTimeZone( 'UTC' ) );

		return false === $date ? '' : $date->format( 'Ymd\THis\Z' );
	}

	/**
	 * Plain-text description: notice, performers, admission, text, ticket link, info links.
	 *
	 * @param \WP_Post             $post Event.
	 * @param array<string, mixed> $meta Event meta.
	 */
	private static function description( \WP_Post $post, array $meta ): string {
		$sections = array();

		$notice = Notice::badge_text( (string) $meta['notice'], (string) $meta['notice_text'] );

		if ( '' !== $notice ) {
			$sections[] = '[' . $notice . ']';
		}

		if ( '' !== $meta['performers'] ) {
			/* translators: %s: performers */
			$sections[] = sprintf( __( 'With: %s', 'dinkycal' ), $meta['performers'] );
		}

		if ( '' !== $meta['price'] ) {
			/* translators: %s: admission */
			$sections[] = sprintf( __( 'Admission: %s', 'dinkycal' ), $meta['price'] );
		}

		$text = IcalWriter::html_to_text( strip_shortcodes( $post->post_content ) );

		if ( '' !== $text ) {
			$sections[] = $text;
		}

		$ticket = Validation::url( $meta['ticket_url'], true );

		if ( '' !== $ticket ) {
			$sections[] = '' !== $meta['ticket_label'] ? $meta['ticket_label'] . ': ' . $ticket : $ticket;
		}

		$links = array();

		foreach ( $meta['links'] as $link ) {
			$url = Validation::url( $link['url'] );

			if ( '' !== $url ) {
				$links[] = '' !== $link['label'] ? $link['label'] . ': ' . $url : $url;
			}
		}

		if ( array() !== $links ) {
			$sections[] = implode( "\n", $links );
		}

		$description = implode( "\n\n", $sections );

		/**
		 * Filters the plain-text description of an event in iCalendar output.
		 *
		 * @param string               $description Description.
		 * @param \WP_Post             $post        Event.
		 * @param array<string, mixed> $meta        Event meta.
		 */
		$filtered = apply_filters( 'dinkycal_ics_description', $description, $post, $meta );

		return is_string( $filtered ) ? $filtered : $description;
	}
}
