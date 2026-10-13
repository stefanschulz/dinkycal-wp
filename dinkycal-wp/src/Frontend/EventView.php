<?php
/**
 * View model of an event for templates.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Notice;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Tags;
use Dinkycal\WP\Time;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an event post into the plain values the templates print. Empty values stay empty: templates
 * print nothing for them (no empty labels).
 */
final class EventView {

	/**
	 * Build the view model.
	 *
	 * @param \WP_Post $post  Event.
	 * @param string   $today Today (`YYYY-MM-DD`), computed once per list.
	 * @return array<string, mixed>
	 */
	public static function build( \WP_Post $post, string $today = '' ): array {
		$today = '' !== $today ? $today : Time::today();
		$meta  = EventMeta::get( $post->ID );

		if ( $meta['venue_id'] > 0 ) {
			$venue_title   = get_the_title( $meta['venue_id'] );
			$venue_address = VenueRepository::address_of( $meta['venue_id'] );
		} else {
			$venue_title   = $meta['location'];
			$venue_address = $meta['address'];
		}

		$terms     = get_the_terms( $post, CategoryTaxonomy::NAME );
		$category  = is_array( $terms ) && isset( $terms[0] ) ? $terms[0] : null;
		$notice    = Notice::is_valid( $meta['notice'] ) ? $meta['notice'] : '';
		$date_from = $meta['date_from'];
		$date_to   = '' !== $meta['date_to'] ? $meta['date_to'] : $date_from;
		$multi_day = '' !== $date_from && $date_to > $date_from;
		$long      = 'l, ' . (string) get_option( 'date_format', 'F j, Y' );
		$time_from = $meta['time_from'];
		$time_to   = $meta['time_to'];
		$tags      = Tags::of_event( $post->ID );
		$club_tag  = array_values( array_filter( $tags, static fn ( array $tag ): bool => $tag['club'] ) );

		return array(
			'id'            => $post->ID,
			'post'          => $post,
			'title'         => get_the_title( $post ),
			'url'           => (string) get_permalink( $post ),
			'date_from'     => $date_from,
			'date_to'       => $date_to,
			'time_from'     => $time_from,
			'time_to'       => $time_to,
			'multi_day'     => $multi_day,
			'past'          => '' !== $date_to && $date_to < $today,
			'day'           => Format::date( $date_from, 'd' ),
			'month'         => Format::date( $date_from, 'M · D' ),
			'year'          => Format::date( $date_from, 'Y' ),
			'month_heading' => Format::date( $date_from, 'F Y' ),
			'month_key'     => substr( $date_from, 0, 7 ),
			'iso'           => '' === $date_from ? '' : ( '' !== $time_from ? $date_from . 'T' . $time_from : $date_from ),
			'date_text'     => self::date_text( $date_from, $date_to, $time_from, $time_to, $long, $multi_day ),
			'start_text'    => Format::date( $date_from, $long ),
			'end_text'      => Format::date( $date_to, $long ),
			'time_text'     => self::time_text( $time_from, $time_to ),
			'venue_title'   => $venue_title,
			'venue_address' => $venue_address,
			'performers'    => $meta['performers'],
			'price'         => $meta['price'],
			'category'      => null !== $category ? $category->name : '',
			'category_slug' => null !== $category ? $category->slug : '',
			'club'          => array() !== $club_tag,
			'club_label'    => array() !== $club_tag ? $club_tag[0]['name'] : __( 'Club', 'dinkycal' ),
			'tags'          => $tags,
			'notice'        => $notice,
			'notice_text'   => Notice::badge_text( $notice, $meta['notice_text'] ),
			'meta'          => $meta,
			'thumbnail'     => has_post_thumbnail( $post ) ? (string) get_the_post_thumbnail( $post, 'medium' ) : '',
		);
	}

	/**
	 * CSS modifiers of an event row (without the base class).
	 *
	 * @param array<string, mixed> $view View model.
	 * @return string[]
	 */
	public static function modifiers( array $view ): array {
		$modifiers = array();

		if ( '' !== $view['notice'] ) {
			$modifiers[] = 'dinkycal-event--' . sanitize_html_class( (string) $view['notice'] );
		}

		if ( $view['club'] ) {
			$modifiers[] = 'dinkycal-event--club';
		}

		if ( $view['past'] ) {
			$modifiers[] = 'dinkycal-event--past';
		}

		return $modifiers;
	}

	/**
	 * Full date text, e.g. "Saturday, December 5, 2026, 10:30".
	 *
	 * @param string $date_from Start date.
	 * @param string $date_to   End date.
	 * @param string $time_from Start time.
	 * @param string $time_to   End time.
	 * @param string $long      Date format with weekday.
	 * @param bool   $multi_day Whether the event spans several days.
	 */
	private static function date_text( string $date_from, string $date_to, string $time_from, string $time_to, string $long, bool $multi_day ): string {
		if ( '' === $date_from ) {
			return '';
		}

		$start = Format::date( $date_from, $long );

		if ( ! $multi_day ) {
			$time = self::time_text( $time_from, $time_to );

			return '' !== $time ? $start . ', ' . $time : $start;
		}

		$end = Format::date( $date_to, $long );

		if ( '' !== $time_from ) {
			$start .= ', ' . Format::time( $time_from );
		}

		if ( '' !== $time_to ) {
			$end .= ', ' . Format::time( $time_to );
		}

		return $start . ' – ' . $end;
	}

	/**
	 * Time text: "19:30" or "19:30 – 22:00"; empty when the time is not known.
	 *
	 * @param string $time_from Start time.
	 * @param string $time_to   End time.
	 */
	private static function time_text( string $time_from, string $time_to ): string {
		if ( '' === $time_from ) {
			return '';
		}

		$text = Format::time( $time_from );

		return '' !== $time_to ? $text . ' – ' . Format::time( $time_to ) : $text;
	}
}
