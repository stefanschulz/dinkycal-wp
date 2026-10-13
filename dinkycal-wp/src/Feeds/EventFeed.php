<?php
/**
 * The RSS/Atom feed of the event archive (`/termine/feed/`, `/termine/feed/atom/`): upcoming events by event date.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Feeds;

use Dinkycal\WP\Frontend\EventView;
use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress already serves feeds for post types with an archive; by default they list the newest *entries*. For events the
 * order of the event date matters, so the feed shows the upcoming events, earliest first, with the date in the title
 * ("17.10. – Awakenings All-Dayer") and the date and venue in front of the text.
 */
final class EventFeed {

	public const LIMIT = 50;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'pre_get_posts', array( $this, 'order_feed' ) );
		add_filter( 'the_title_rss', array( $this, 'title' ), 10, 1 );
		add_filter( 'the_excerpt_rss', array( $this, 'lead_in' ) );
		add_filter( 'the_content_feed', array( $this, 'lead_in' ) );
	}

	/**
	 * Upcoming events by event date (the feed of the event archive only).
	 *
	 * @param \WP_Query $query Query.
	 */
	public function order_feed( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_feed() || EventPostType::NAME !== $query->get( 'post_type' ) ) {
			return;
		}

		$args = EventQuery::args(
			array(
				'scope'          => EventQuery::SCOPE_UPCOMING,
				'hide_cancelled' => false,
			)
		);

		$query->set( 'meta_query', $args['meta_query'] );
		$query->set( 'orderby', $args['orderby'] );
		$query->set( 'posts_per_page', self::LIMIT );
		$query->set( 'ignore_sticky_posts', true );
	}

	/**
	 * Put the event date in front of the title of an event in a feed.
	 *
	 * @param string $title Title.
	 */
	public function title( string $title ): string {
		$post = get_post();

		if ( null === $post || EventPostType::NAME !== $post->post_type ) {
			return $title;
		}

		$date = self::short_date( (string) get_post_meta( $post->ID, Fields::key( 'date_from' ), true ) );

		return '' === $date ? $title : $date . ' – ' . $title;
	}

	/**
	 * "Saturday, October 17, 2026, 1:00 pm – Venue" in front of the text of an event.
	 *
	 * @param string $text Excerpt or content.
	 */
	public function lead_in( string $text ): string {
		$post = get_post();

		if ( null === $post || EventPostType::NAME !== $post->post_type ) {
			return $text;
		}

		$view  = EventView::build( $post );
		$parts = array_filter( array( $view['date_text'], $view['venue_title'] ) );

		return array() === $parts ? $text : '<p>' . esc_html( implode( ' · ', $parts ) ) . '</p>' . $text;
	}

	/**
	 * "17.10." (the year is added when it is not the current one).
	 *
	 * @param string $date `YYYY-MM-DD`.
	 */
	public static function short_date( string $date ): string {
		if ( ! Time::is_valid_date( $date ) ) {
			return '';
		}

		$stamp = strtotime( $date . ' 12:00:00 UTC' );

		if ( false === $stamp ) {
			return '';
		}

		$format = substr( $date, 0, 4 ) === substr( Time::today(), 0, 4 ) ? 'd.m.' : 'd.m.Y';

		return gmdate( $format, $stamp );
	}
}
