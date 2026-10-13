<?php
/**
 * Event field validation and sanitizing (server side, authoritative).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Meta;

use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Implements the validation rules of specification 02.
 */
final class Validation {

	public const LEVEL_ERROR   = 'error';
	public const LEVEL_WARNING = 'warning';

	private const MAX_LENGTHS = array(
		'location'     => 255,
		'address'      => 255,
		'performers'   => 500,
		'price'        => 120,
		'ticket_label' => 60,
		'notice_text'  => 100,
		'source_id'    => 191,
	);

	private const MAX_URL_LENGTH   = 500;
	private const MAX_LABEL_LENGTH = 100;

	/**
	 * Validate and normalize submitted values. Only keys present in `$raw` are processed.
	 *
	 * @param array<string, mixed> $raw Raw field values (unslashed), keyed by field name.
	 * @return array{values: array<string, mixed>, messages: list<array{level: string, text: string}>}
	 */
	public static function validate( array $raw ): array {
		$values   = array();
		$messages = array();

		$add = static function ( string $level, string $text ) use ( &$messages ): void {
			$messages[] = array(
				'level' => $level,
				'text'  => $text,
			);
		};

		// Dates.
		$date_from = '';

		if ( array_key_exists( 'date_from', $raw ) || array_key_exists( 'date_to', $raw ) ) {
			$date_from = self::date( $raw['date_from'] ?? '' );

			if ( '' === $date_from && '' !== trim( self::to_string( $raw['date_from'] ?? '' ) ) ) {
				$add( self::LEVEL_ERROR, __( 'The start date is not a valid date.', 'dinkycal' ) );
			}

			$date_to       = self::date( $raw['date_to'] ?? '' );
			$date_to_given = '' !== trim( self::to_string( $raw['date_to'] ?? '' ) );

			if ( $date_to_given && '' === $date_to ) {
				$add( self::LEVEL_WARNING, __( 'The end date is not a valid date. It was set to the start date.', 'dinkycal' ) );
				$date_to = $date_from;
			} elseif ( '' !== $date_to && '' !== $date_from && $date_to < $date_from ) {
				$add( self::LEVEL_WARNING, __( 'The end date is before the start. It was set to the start date.', 'dinkycal' ) );
				$date_to = $date_from;
			} elseif ( '' === $date_to ) {
				$date_to = $date_from;
			}

			$values['date_from'] = $date_from;
			$values['date_to']   = $date_to;
		}

		// Times.
		if ( array_key_exists( 'time_from', $raw ) || array_key_exists( 'time_to', $raw ) ) {
			$time_from = self::time( $raw['time_from'] ?? '' );
			$time_to   = self::time( $raw['time_to'] ?? '' );

			if ( '' === $time_from && '' !== trim( self::to_string( $raw['time_from'] ?? '' ) ) ) {
				$add( self::LEVEL_WARNING, __( 'The start time is not a valid time and was removed.', 'dinkycal' ) );
			}

			if ( '' === $time_to && '' !== trim( self::to_string( $raw['time_to'] ?? '' ) ) ) {
				$add( self::LEVEL_WARNING, __( 'The end time is not a valid time and was removed.', 'dinkycal' ) );
			}

			if ( '' !== $time_to && '' === $time_from ) {
				$add( self::LEVEL_WARNING, __( 'An end time needs a start time. The end time was removed.', 'dinkycal' ) );
				$time_to = '';
			}

			$values['time_from'] = $time_from;
			$values['time_to']   = $time_to;

			$effective_from = $values['date_from'] ?? '';
			$effective_to   = $values['date_to'] ?? '';

			if ( '' !== $time_to && isset( $values['date_from'] ) && $effective_from === $effective_to && $time_to <= $time_from ) {
				$add( self::LEVEL_WARNING, __( 'The end is before the start. For events past midnight, please set the end date to the following day.', 'dinkycal' ) );
			}
		}

		// Venue and free-text location.
		if ( array_key_exists( 'venue_id', $raw ) ) {
			$venue_id = absint( $raw['venue_id'] );

			if ( $venue_id > 0 && VenuePostType::NAME !== get_post_type( $venue_id ) ) {
				$add( self::LEVEL_WARNING, __( 'The selected venue does not exist and was removed.', 'dinkycal' ) );
				$venue_id = 0;
			}

			$values['venue_id'] = $venue_id;
		}

		foreach ( array( 'location', 'address', 'performers', 'price', 'ticket_label', 'notice_text', 'source_id' ) as $field ) {
			if ( array_key_exists( $field, $raw ) ) {
				$values[ $field ] = self::text( $raw[ $field ], self::MAX_LENGTHS[ $field ] );
			}
		}

		if ( ! empty( $values['venue_id'] ) ) {
			// A venue replaces the free-text location.
			if ( array_key_exists( 'location', $values ) ) {
				$values['location'] = '';
			}
			if ( array_key_exists( 'address', $values ) ) {
				$values['address'] = '';
			}
		}

		// URLs.
		if ( array_key_exists( 'ticket_url', $raw ) ) {
			$url = self::url( $raw['ticket_url'], true );

			if ( '' === $url && '' !== trim( self::to_string( $raw['ticket_url'] ) ) ) {
				$add( self::LEVEL_WARNING, __( 'The ticket link must start with http://, https:// or mailto: and was removed.', 'dinkycal' ) );
			}

			$values['ticket_url'] = $url;
		}

		if ( array_key_exists( 'links', $raw ) ) {
			$dropped         = false;
			$values['links'] = self::links( $raw['links'], $dropped );

			if ( $dropped ) {
				$add( self::LEVEL_WARNING, __( 'Some info links were removed: only http:// and https:// addresses are allowed (at most 8 links).', 'dinkycal' ) );
			}
		}

		// Numeric admission for structured data (`offers`).
		if ( array_key_exists( 'price_amount', $raw ) ) {
			$amount = self::amount( $raw['price_amount'] );

			if ( '' === $amount && '' !== trim( self::to_string( $raw['price_amount'] ) ) ) {
				$add( self::LEVEL_WARNING, __( 'The admission amount is not a number such as 15 or 15,50 and was removed.', 'dinkycal' ) );
			}

			$values['price_amount'] = $amount;
		}

		// Flags and enums.
		if ( array_key_exists( 'club_event', $raw ) ) {
			$values['club_event'] = self::bool( $raw['club_event'] );
		}

		if ( array_key_exists( 'notice', $raw ) ) {
			$notice           = self::to_string( $raw['notice'] );
			$values['notice'] = Notice::is_valid( $notice ) ? $notice : '';
		}

		if ( array_key_exists( 'tour', $raw ) ) {
			$values['tour'] = self::tour( $raw['tour'] );
		}

		return array(
			'values'   => $values,
			'messages' => $messages,
		);
	}

	/**
	 * Sanitize a single field (for direct meta writes, e.g. REST). Cross-field rules are not applied.
	 *
	 * @param string $field Field name without prefix.
	 * @param mixed  $value Raw value.
	 * @return string|int|bool Sanitized value in its storage form (links as JSON string).
	 */
	public static function sanitize_single( string $field, mixed $value ): string|int|bool {
		switch ( $field ) {
			case 'date_from':
			case 'date_to':
				return self::date( $value );
			case 'time_from':
			case 'time_to':
				return self::time( $value );
			case 'venue_id':
				return absint( $value );
			case 'ticket_url':
				return self::url( $value, true );
			case 'links':
				$dropped = false;
				return self::encode_links( self::links( self::decode_links( $value ), $dropped ) );
			case 'club_event':
				return self::bool( $value );
			case 'notice':
				return Notice::is_valid( $value ) ? (string) $value : '';
			case 'tour':
				return self::tour( $value );
			case 'price_amount':
				return self::amount( $value );
			default:
				return self::text( $value, self::MAX_LENGTHS[ $field ] ?? 255 );
		}
	}

	/**
	 * Encode a list of links to its storage form.
	 *
	 * @param list<array{label: string, url: string}> $links Links.
	 */
	public static function encode_links( array $links ): string {
		return array() === $links ? '' : (string) wp_json_encode( $links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Decode a stored/submitted links value (JSON string or array) into raw rows.
	 *
	 * @param mixed $value JSON string or array.
	 * @return array<int|string, mixed>
	 */
	public static function decode_links( mixed $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );

			return is_array( $decoded ) ? $decoded : array();
		}

		return is_array( $value ) ? $value : array();
	}

	/**
	 * Valid `YYYY-MM-DD` date or empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function date( mixed $value ): string {
		$value = trim( self::to_string( $value ) );

		return Time::is_valid_date( $value ) ? $value : '';
	}

	/**
	 * Valid time normalized to `HH:MM`, or empty string. Accepts `H:MM`, `HH:MM` and `HH:MM:SS`.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function time( mixed $value ): string {
		$value = trim( self::to_string( $value ) );

		if ( 1 !== preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m ) ) {
			return '';
		}

		return sprintf( '%02d:%s', (int) $m[1], $m[2] );
	}

	/**
	 * Sanitized single-line text, cut to a maximum length.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Maximum number of characters.
	 */
	public static function text( mixed $value, int $length ): string {
		return mb_substr( sanitize_text_field( self::to_string( $value ) ), 0, $length );
	}

	/**
	 * Safe URL (http/https, optionally mailto:) or empty string.
	 *
	 * @param mixed $value        Raw value.
	 * @param bool  $allow_mailto Whether `mailto:` is allowed.
	 */
	public static function url( mixed $value, bool $allow_mailto = false ): string {
		$value = trim( self::to_string( $value ) );

		if ( '' === $value || mb_strlen( $value ) > self::MAX_URL_LENGTH ) {
			return '';
		}

		$protocols = $allow_mailto ? array( 'http', 'https', 'mailto' ) : array( 'http', 'https' );
		$scheme    = strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );

		if ( ! in_array( $scheme, $protocols, true ) ) {
			return '';
		}

		return esc_url_raw( $value, $protocols );
	}

	/**
	 * Normalize info links: at most 8 rows, rows without a valid http(s) URL are dropped.
	 *
	 * @param mixed $rows    Submitted rows (`[['label' => .., 'url' => ..], ...]`).
	 * @param bool  $dropped Set to true when a non-empty row had to be dropped.
	 * @return list<array{label: string, url: string}>
	 */
	public static function links( mixed $rows, bool &$dropped = false ): array {
		$links = array();

		if ( ! is_array( $rows ) ) {
			return $links;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$raw_url = trim( self::to_string( $row['url'] ?? '' ) );
			$label   = self::text( $row['label'] ?? '', self::MAX_LABEL_LENGTH );

			if ( '' === $raw_url && '' === $label ) {
				continue;
			}

			$url = self::url( $raw_url );

			if ( '' === $url || count( $links ) >= Fields::MAX_LINKS ) {
				$dropped = true;
				continue;
			}

			$links[] = array(
				'label' => $label,
				'url'   => $url,
			);
		}

		return $links;
	}

	/**
	 * A price as a decimal string with two places ("15.50"), or an empty string when it is not a plain amount.
	 * Accepts "15", "15,5", "15.50", "€ 15,00", "1.234,50"; 0 means free; at most 99999.99.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function amount( mixed $value ): string {
		$text = trim( str_replace( array( '€', 'EUR', 'eur', ' ', "\xc2\xa0" ), '', self::to_string( $value ) ) );

		if ( '' === $text ) {
			return '';
		}

		if ( str_contains( $text, ',' ) ) {
			// "1.234,50": dots are thousands separators, the comma is the decimal separator.
			$text = str_replace( '.', '', $text );
			$text = str_replace( ',', '.', $text );
		}

		if ( 1 !== preg_match( '/^\d{1,5}(\.\d{1,2})?$/', $text ) ) {
			return '';
		}

		return number_format( (float) $text, 2, '.', '' );
	}

	/**
	 * Tour key (16 lowercase hex characters) or empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function tour( mixed $value ): string {
		$value = strtolower( trim( self::to_string( $value ) ) );

		return 1 === preg_match( '/^[0-9a-f]{16}$/', $value ) ? $value : '';
	}

	/**
	 * Truthy form values (`1`, `true`, `on`, `yes`).
	 *
	 * @param mixed $value Raw value.
	 */
	public static function bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( self::to_string( $value ) ), array( '1', 'true', 'on', 'yes' ), true );
	}

	/**
	 * Scalar to string; everything else becomes an empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function to_string( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
