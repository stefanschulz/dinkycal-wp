<?php
/**
 * schema.org structured data (`MusicEvent`) for the detail page.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Schema;

use Dinkycal\WP\Feeds\IcalWriter;
use Dinkycal\WP\Tags;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and prints the JSON-LD. Empty values are left out (never `null` or empty strings).
 */
final class JsonLd {

	public const DESCRIPTION_LENGTH = 300;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print' ) );
	}

	/**
	 * Print the script element on event detail pages.
	 */
	public function print(): void {
		if ( ! is_singular( EventPostType::NAME ) ) {
			return;
		}

		$post = get_queried_object();

		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return;
		}

		$json = self::encode( self::build( $post ) );

		if ( '' !== $json ) {
			echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode, "</" neutralized in encode().
		}
	}

	/**
	 * The data of an event.
	 *
	 * @param \WP_Post $post Event.
	 * @return array<string, mixed>
	 */
	public static function build( \WP_Post $post ): array {
		$meta = EventMeta::get( $post->ID );

		if ( $meta['venue_id'] > 0 ) {
			$place   = IcalWriter::html_to_text( (string) get_post_field( 'post_title', $meta['venue_id'] ) );
			$address = VenueRepository::address_of( $meta['venue_id'] );
		} else {
			$place   = $meta['location'];
			$address = $meta['address'];
		}

		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'MusicEvent',
			'name'                => IcalWriter::html_to_text( $post->post_title ),
			'startDate'           => self::start( $meta ),
			'endDate'             => self::end( $meta ),
			'eventStatus'         => self::status( (string) $meta['notice'] ),
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => (string) get_permalink( $post ),
		);

		if ( '' !== $place || '' !== $address ) {
			$data['location'] = array_filter(
				array(
					'@type'   => 'Place',
					'name'    => $place,
					'address' => $address,
				),
				static fn ( $value ): bool => '' !== $value
			);
		}

		if ( '' !== $meta['performers'] ) {
			// Not split at commas or "&": names like "Axess & Maxxess" would turn into wrong people.
			$data['performer'] = array(
				array(
					'@type' => 'PerformingGroup',
					'name'  => $meta['performers'],
				),
			);
		}

		$image = get_the_post_thumbnail_url( $post, 'full' );

		if ( is_string( $image ) && '' !== $image ) {
			$data['image'] = array( $image );
		}

		$data['description'] = self::description( $post );

		if ( Tags::is_club( $post->ID ) ) {
			$data['organizer'] = array(
				'@type' => 'Organization',
				'name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'   => home_url( '/' ),
			);
		}

		// `offers` only from the numeric amount: a free-text price cannot become a valid offer (specification 05).
		if ( '' !== $meta['price_amount'] ) {
			/**
			 * Filters the currency of the admission amount (ISO 4217).
			 *
			 * @param string $currency Currency code.
			 */
			$currency = (string) apply_filters( 'dinkycal_currency', 'EUR' );

			$data['offers'] = array(
				'@type'         => 'Offer',
				'price'         => $meta['price_amount'],
				'priceCurrency' => $currency,
				'url'           => '' !== $meta['ticket_url'] && str_starts_with( $meta['ticket_url'], 'http' ) ? $meta['ticket_url'] : (string) get_permalink( $post ),
				'availability'  => match ( (string) $meta['notice'] ) {
					'soldout'   => 'https://schema.org/SoldOut',
					'cancelled' => 'https://schema.org/Discontinued',
					default     => 'https://schema.org/InStock',
				},
			);
		}

		$data = self::prune( $data );

		/**
		 * Filters the structured data of an event.
		 *
		 * @param array<string, mixed> $data Data.
		 * @param \WP_Post             $post Event.
		 */
		$filtered = apply_filters( 'dinkycal_jsonld', $data, $post );

		return is_array( $filtered ) ? $filtered : $data;
	}

	/**
	 * The JSON string for a `<script>` element.
	 *
	 * @param array<string, mixed> $data Data.
	 */
	public static function encode( array $data ): string {
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		return is_string( $json ) ? str_replace( '</', '<\/', $json ) : '';
	}

	/**
	 * `startDate`: date with time (floating, no time zone) or just the date.
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	public static function start( array $meta ): string {
		if ( '' === $meta['date_from'] ) {
			return '';
		}

		return '' !== $meta['time_from'] ? $meta['date_from'] . 'T' . $meta['time_from'] : $meta['date_from'];
	}

	/**
	 * `endDate`, only when the end is valid by the same rule as in the iCalendar output.
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	public static function end( array $meta ): string {
		$date_from = (string) $meta['date_from'];
		$date_to   = '' !== $meta['date_to'] ? (string) $meta['date_to'] : $date_from;

		if ( '' === $date_from ) {
			return '';
		}

		if ( '' === $meta['time_from'] ) {
			return $date_to > $date_from ? $date_to : '';
		}

		if ( '' !== $meta['time_to'] ) {
			return $date_from !== $date_to || $meta['time_to'] > $meta['time_from'] ? $date_to . 'T' . $meta['time_to'] : '';
		}

		return $date_to > $date_from ? $date_to : '';
	}

	/**
	 * schema.org event status URL.
	 *
	 * @param string $notice Notice type.
	 */
	public static function status( string $notice ): string {
		return match ( $notice ) {
			'cancelled' => 'https://schema.org/EventCancelled',
			'postponed' => 'https://schema.org/EventPostponed',
			default     => 'https://schema.org/EventScheduled',
		};
	}

	/**
	 * Plain-text description of at most 300 characters.
	 *
	 * @param \WP_Post $post Event.
	 */
	private static function description( \WP_Post $post ): string {
		$source = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$text   = trim( (string) preg_replace( '/\s+/u', ' ', IcalWriter::html_to_text( strip_shortcodes( $source ) ) ) );

		if ( mb_strlen( $text ) <= self::DESCRIPTION_LENGTH ) {
			return $text;
		}

		return rtrim( mb_substr( $text, 0, self::DESCRIPTION_LENGTH - 1 ) ) . '…';
	}

	/**
	 * Remove empty values recursively.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return array<string, mixed>
	 */
	private static function prune( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = array_is_list( $value ) ? array_values( array_filter( array_map( static fn ( $item ) => is_array( $item ) ? self::prune( $item ) : $item, $value ), static fn ( $item ): bool => array() !== $item && '' !== $item && null !== $item ) ) : self::prune( $value );
			}

			if ( null === $value || '' === $value || array() === $value ) {
				unset( $data[ $key ] );
				continue;
			}

			$data[ $key ] = $value;
		}

		return $data;
	}
}
