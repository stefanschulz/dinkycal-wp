<?php
/**
 * Renders the detail page of an event (markup contract of specification 04, section 4).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Feeds\IcalEvent;
use Dinkycal\WP\Feeds\IcalWriter;
use Dinkycal\WP\Feeds\SingleIcs;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Time;
use Dinkycal\WP\Venues\Position;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the template context for `templates/event-single.php`.
 */
final class SingleRenderer {

	public const RELATED_LIMIT = 3;
	public const TOUR_LIMIT    = 12;

	/**
	 * Render the detail page.
	 *
	 * @param \WP_Post|null $post Event; the current post when null.
	 */
	public static function render( ?\WP_Post $post = null ): string {
		$post = $post ?? get_post();

		if ( null === $post || EventPostType::NAME !== $post->post_type ) {
			return '';
		}

		Assets::enqueue();
		Assets::enqueue_single();

		return Templates::render( 'event-single', self::context( $post ) );
	}

	/**
	 * Everything the template prints.
	 *
	 * @param \WP_Post $post Event.
	 * @return array<string, mixed>
	 */
	public static function context( \WP_Post $post ): array {
		$view = EventView::build( $post );
		$meta = $view['meta'];

		return array(
			'view'        => $view,
			'ticket'      => self::ticket( $meta ),
			'links'       => self::links( $meta ),
			'alert'       => self::alert( $view ),
			'map_url'     => self::map_url( $view, (int) EventMeta::get( $post->ID )['venue_id'] ),
			'map_picture' => self::map_picture( $view, (int) EventMeta::get( $post->ID )['venue_id'] ),
			'calendar'    => self::calendar( $post, $view ),
			'figure'      => self::figure( $post ),
			'content'     => self::content( $post ),
			'tour'        => self::tour( $post, $meta ),
			'related'     => self::related( $post ),
			'archive_url' => Renderer::archive_url(),
			'modifiers'   => EventView::modifiers( $view ),
		);
	}

	/**
	 * "Add to calendar": link to the single iCalendar file, plus the values for themes that build the entry in the browser.
	 *
	 * @param \WP_Post             $post Event.
	 * @param array<string, mixed> $view Event view model.
	 * @return array{url: string, attributes: array<string, string>}|null
	 */
	private static function calendar( \WP_Post $post, array $view ): ?array {
		if ( '' === $view['date_from'] ) {
			return null;
		}

		$data  = IcalEvent::data( $post );
		$range = IcalWriter::range( $data );

		return array(
			'url'        => SingleIcs::url( $post ),
			'attributes' => array(
				'data-dinkycal-ics' => '',
				'data-uid'          => (string) $data['uid'],
				'data-start'        => $range['start'],
				'data-end'          => $range['end'],
				'data-title'        => (string) $data['summary'],
				'data-loc'          => (string) $data['location'],
			),
		);
	}

	/**
	 * Main button (ticket / registration), validated again at output time.
	 *
	 * @param array<string, mixed> $meta Event meta.
	 * @return array{label: string, url: string}|null
	 */
	private static function ticket( array $meta ): ?array {
		$url = Validation::url( $meta['ticket_url'], true );

		if ( '' === $url ) {
			return null;
		}

		$label = (string) $meta['ticket_label'];

		if ( '' === $label ) {
			$label = str_starts_with( $url, 'mailto:' ) ? __( 'Register by email', 'dinkycal' ) : __( 'Tickets', 'dinkycal' );
		}

		return array(
			'label' => $label,
			'url'   => $url,
		);
	}

	/**
	 * Info links; the address host is the label when none was given.
	 *
	 * @param array<string, mixed> $meta Event meta.
	 * @return list<array{label: string, url: string}>
	 */
	private static function links( array $meta ): array {
		$links = array();

		foreach ( $meta['links'] as $link ) {
			$url = Validation::url( $link['url'] );

			if ( '' === $url ) {
				continue;
			}

			$label = (string) $link['label'];

			if ( '' === $label ) {
				$host  = (string) wp_parse_url( $url, PHP_URL_HOST );
				$label = (string) preg_replace( '/^www\./i', '', $host );
			}

			$links[] = array(
				'label' => $label,
				'url'   => $url,
			);
		}

		return $links;
	}

	/**
	 * Visible hint for cancelled, sold-out, changed or postponed events.
	 *
	 * @param array<string, mixed> $view Event view model.
	 * @return array{text: string, role: string}|null
	 */
	private static function alert( array $view ): ?array {
		if ( '' === $view['notice'] ) {
			return null;
		}

		$sentences = array(
			'cancelled' => __( 'This event is cancelled.', 'dinkycal' ),
			'soldout'   => __( 'This event is sold out.', 'dinkycal' ),
			'changed'   => __( 'The programme of this event has changed.', 'dinkycal' ),
			'postponed' => __( 'This event has been postponed.', 'dinkycal' ),
		);

		$custom = (string) $view['meta']['notice_text'];
		$text   = '' !== $custom ? $custom : ( $sentences[ $view['notice'] ] ?? (string) $view['notice_text'] );

		return array(
			'text' => $text,
			'role' => in_array( $view['notice'], array( 'cancelled', 'postponed' ), true ) ? 'alert' : 'status',
		);
	}

	/**
	 * OpenStreetMap link: to the stored position of the venue, otherwise a search for it. A plain link: nothing is
	 * loaded from OpenStreetMap until it is followed.
	 *
	 * @param array<string, mixed> $view     Event view model.
	 * @param int                  $venue_id Venue of the event, 0 for free text.
	 */
	private static function map_url( array $view, int $venue_id ): string {
		if ( 'off' === Settings::get( 'map_mode' ) || '' === $view['venue_title'] ) {
			return '';
		}

		$position = $venue_id > 0 ? Position::of( $venue_id ) : null;

		if ( null !== $position ) {
			$zoom = $position['zoom'] ?? 16;

			return sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=%3$d/%1$s/%2$s', $position['lat'], $position['lon'], $zoom );
		}

		$query = '' !== $view['venue_address'] ? $view['venue_title'] . ', ' . $view['venue_address'] : $view['venue_title'];

		return 'https://www.openstreetmap.org/search?query=' . rawurlencode( $query );
	}

	/**
	 * The stored map picture of the venue (a file of this site), null when there is none or it is not wanted.
	 *
	 * @param array<string, mixed> $view     Event view model.
	 * @param int                  $venue_id Venue of the event, 0 for free text.
	 * @return array{src: string, width: int, height: int, alt: string}|null
	 */
	private static function map_picture( array $view, int $venue_id ): ?array {
		if ( 'picture' !== Settings::get( 'map_mode' ) || $venue_id <= 0 || '' === $view['venue_title'] ) {
			return null;
		}

		$path = Position::image_path( $venue_id );
		$size = '' === $path ? false : wp_getimagesize( $path );

		if ( false === $size ) {
			return null;
		}

		return array(
			'src'    => Position::image_url( $venue_id ),
			'width'  => (int) $size[0],
			'height' => (int) $size[1],
			/* translators: %s: venue name */
			'alt'    => sprintf( __( 'Map showing %s', 'dinkycal' ), $view['venue_title'] ),
		);
	}

	/**
	 * Featured image with its caption (image credit).
	 *
	 * @param \WP_Post $post Event.
	 * @return array{html: string, caption: string}|null
	 */
	private static function figure( \WP_Post $post ): ?array {
		if ( ! has_post_thumbnail( $post ) ) {
			return null;
		}

		$id = (int) get_post_thumbnail_id( $post );

		return array(
			'html'    => (string) get_the_post_thumbnail( $post, 'large' ),
			'caption' => (string) wp_get_attachment_caption( $id ),
		);
	}

	/**
	 * The description with the usual content filters (blocks, embeds, paragraphs).
	 *
	 * @param \WP_Post $post Event.
	 */
	private static function content( \WP_Post $post ): string {
		if ( '' === trim( $post->post_content ) ) {
			return '';
		}

		return (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
	}

	/**
	 * The further upcoming dates of the tour this event belongs to, as cards.
	 *
	 * @param \WP_Post             $post Event.
	 * @param array<string, mixed> $meta Event meta.
	 * @return list<string> Card markup.
	 */
	private static function tour( \WP_Post $post, array $meta ): array {
		$key = isset( $meta['tour'] ) && is_string( $meta['tour'] ) ? $meta['tour'] : '';

		if ( '' === $key ) {
			return array();
		}

		$args                  = EventQuery::args(
			array(
				'scope'          => EventQuery::SCOPE_UPCOMING,
				'tour'           => $key,
				'limit'          => self::TOUR_LIMIT,
				'hide_cancelled' => true,
			)
		);
		$args['post__not_in']  = array( $post->ID );
		$args['no_found_rows'] = true;
		$today                 = Time::today();
		$config                = Renderer::normalize(
			array(
				'layout'          => 'cards',
				'show_performers' => false,
			)
		);
		$cards                 = array();

		foreach ( ( new \WP_Query( $args ) )->posts as $date ) {
			if ( $date instanceof \WP_Post ) {
				$cards[] = Templates::render(
					'event-card',
					array(
						'view'   => EventView::build( $date, $today ),
						'config' => $config,
					)
				);
			}
		}

		return $cards;
	}

	/**
	 * The next upcoming events (not cancelled, not this one) as cards.
	 *
	 * @param \WP_Post $post Event.
	 * @return list<string> Card markup.
	 */
	private static function related( \WP_Post $post ): array {
		$args                  = EventQuery::args(
			array(
				'scope'          => EventQuery::SCOPE_UPCOMING,
				'limit'          => self::RELATED_LIMIT,
				'hide_cancelled' => true,
			)
		);
		$args['post__not_in']  = array( $post->ID );
		$args['no_found_rows'] = true;
		$today                 = Time::today();
		$config                = Renderer::normalize(
			array(
				'layout'          => 'cards',
				'show_performers' => false,
			)
		);
		$cards                 = array();

		foreach ( ( new \WP_Query( $args ) )->posts as $related ) {
			if ( $related instanceof \WP_Post ) {
				$cards[] = Templates::render(
					'event-card',
					array(
						'view'   => EventView::build( $related, $today ),
						'config' => $config,
					)
				);
			}
		}

		return $cards;
	}
}
