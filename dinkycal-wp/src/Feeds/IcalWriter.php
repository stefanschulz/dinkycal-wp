<?php
/**
 * iCalendar (RFC 5545) writer for events.
 *
 * Ported from DinkyCal (Joomla), `IcalExporter`: floating times, all-day and multi-day handling, escaping
 * and UTF-8 safe line folding.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Pure writer: arrays in, text out (no WordPress calls), so every rule is unit-testable.
 *
 * Events have no time zone on purpose (a 19:30 concert is at 19:30 wherever you look). That is what
 * iCalendar calls "floating" time: `DTSTART` without a zone or a trailing `Z`.
 */
final class IcalWriter {

	public const EOL = "\r\n";

	/**
	 * A complete calendar.
	 *
	 * @param list<array<string, mixed>> $events   Events, see {@see IcalWriter::event()}.
	 * @param string                     $name     Calendar name (shown by calendar apps).
	 * @param string                     $version  Plugin version for the `PRODID`.
	 * @param string                     $language Language code for the `PRODID`.
	 */
	public static function calendar( array $events, string $name, string $version, string $language = 'DE' ): string {
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//dinkycal-wp//' . $version . '//' . strtoupper( $language ),
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::text( $name ),
			'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
			'X-PUBLISHED-TTL:PT6H',
		);

		foreach ( $events as $event ) {
			$lines = array_merge( $lines, self::event( $event ) );
		}

		$lines[] = 'END:VCALENDAR';

		return self::join( $lines );
	}

	/**
	 * The lines of one VEVENT (unfolded, unescaped values are escaped here).
	 *
	 * Keys: `uid`, `modified` (UTC `YYYYMMDDTHHMMSSZ`), `created` (optional, same format), `date_from`, `date_to`
	 * (`YYYY-MM-DD`), `time_from`, `time_to` (`HH:MM`, empty = none), `summary`, `location`, `description`, `url`,
	 * `categories` (comma separated names), `cancelled` (bool).
	 *
	 * @param array<string, mixed> $event Event.
	 * @return list<string>
	 */
	public static function event( array $event ): array {
		$date_from = self::str( $event, 'date_from' );
		$date_to   = '' !== self::str( $event, 'date_to' ) ? self::str( $event, 'date_to' ) : $date_from;
		$time_from = self::time( self::str( $event, 'time_from' ) );
		$time_to   = self::time( self::str( $event, 'time_to' ) );
		$modified  = '' !== self::str( $event, 'modified' ) ? self::str( $event, 'modified' ) : gmdate( 'Ymd\THis\Z' );

		$lines = array(
			'BEGIN:VEVENT',
			'UID:' . self::str( $event, 'uid' ),
			'DTSTAMP:' . $modified,
			'LAST-MODIFIED:' . $modified,
		);

		if ( '' !== self::str( $event, 'created' ) ) {
			$lines[] = 'CREATED:' . self::str( $event, 'created' );
		}

		if ( null === $time_from ) {
			// All day (or several days): DTEND is the day after the last one.
			$lines[] = 'DTSTART;VALUE=DATE:' . self::compact_date( $date_from );
			$lines[] = 'DTEND;VALUE=DATE:' . self::compact_date( self::next_day( $date_to ) );
		} else {
			$lines[] = 'DTSTART:' . self::compact_date( $date_from ) . 'T' . $time_from;

			if ( null !== $time_to ) {
				// Same day with an end that is not after the start has no usable end.
				if ( $date_from !== $date_to || $time_to > $time_from ) {
					$lines[] = 'DTEND:' . self::compact_date( $date_to ) . 'T' . $time_to;
				}
			} elseif ( $date_from !== $date_to ) {
				// Several days, no end time given: it runs through the last day.
				$lines[] = 'DTEND:' . self::compact_date( $date_to ) . 'T235959';
			}
		}

		$lines[] = 'SUMMARY:' . self::text( self::str( $event, 'summary' ) );

		if ( '' !== self::str( $event, 'location' ) ) {
			$lines[] = 'LOCATION:' . self::text( self::str( $event, 'location' ) );
		}

		if ( '' !== self::str( $event, 'description' ) ) {
			$lines[] = 'DESCRIPTION:' . self::text( self::str( $event, 'description' ) );
		}

		if ( '' !== self::str( $event, 'url' ) ) {
			$lines[] = 'URL:' . self::str( $event, 'url' );
		}

		if ( '' !== self::str( $event, 'categories' ) ) {
			$lines[] = 'CATEGORIES:' . self::text( self::str( $event, 'categories' ) );
		}

		// Only a cancellation has a counterpart in iCalendar; "sold out" etc. go into the description.
		$lines[] = 'STATUS:' . ( ! empty( $event['cancelled'] ) ? 'CANCELLED' : 'CONFIRMED' );
		$lines[] = 'END:VEVENT';

		return $lines;
	}

	/**
	 * The `DTSTART`/`DTEND` values for clients that build the calendar entry themselves (data attributes of the button).
	 *
	 * @param array<string, mixed> $event Event (see {@see IcalWriter::event()}).
	 * @return array{start: string, end: string, all_day: bool}
	 */
	public static function range( array $event ): array {
		$date_from = self::str( $event, 'date_from' );
		$date_to   = '' !== self::str( $event, 'date_to' ) ? self::str( $event, 'date_to' ) : $date_from;
		$time_from = self::time( self::str( $event, 'time_from' ) );
		$time_to   = self::time( self::str( $event, 'time_to' ) );

		if ( null === $time_from ) {
			return array(
				'start'   => self::compact_date( $date_from ),
				'end'     => self::compact_date( self::next_day( $date_to ) ),
				'all_day' => true,
			);
		}

		$end = '';

		if ( null !== $time_to && ( $date_from !== $date_to || $time_to > $time_from ) ) {
			$end = self::compact_date( $date_to ) . 'T' . $time_to;
		} elseif ( null === $time_to && $date_from !== $date_to ) {
			$end = self::compact_date( $date_to ) . 'T235959';
		}

		return array(
			'start'   => self::compact_date( $date_from ) . 'T' . $time_from,
			'end'     => $end,
			'all_day' => false,
		);
	}

	/**
	 * Escape a TEXT value: backslash, semicolon, comma and line breaks (RFC 5545, 3.3.11).
	 *
	 * @param string $value Text.
	 */
	public static function text( string $value ): string {
		$value = str_replace( array( "\r\n", "\r" ), "\n", mb_scrub( $value ) );

		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $value );
	}

	/**
	 * Fold a line at 75 octets; continuation lines start with a space and never split a UTF-8 character.
	 *
	 * @param string $line Unfolded line.
	 */
	public static function fold( string $line ): string {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}

		$out   = '';
		$chunk = '';
		$limit = 75;

		$chars = preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY );

		foreach ( false === $chars ? array() : $chars as $char ) {
			if ( strlen( $chunk ) + strlen( $char ) > $limit ) {
				$out  .= $chunk . self::EOL . ' ';
				$chunk = '';
				$limit = 74; // The leading space of a continuation line counts as well.
			}

			$chunk .= $char;
		}

		return $out . $chunk;
	}

	/**
	 * Plain text from an HTML description: line breaks for paragraphs and list items, entities decoded.
	 *
	 * @param string $html HTML.
	 */
	public static function html_to_text( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		$html = preg_replace( '#<\s*br\s*/?\s*>#i', "\n", $html ) ?? $html;
		$html = preg_replace( '#</\s*(p|div|h[1-6]|li|tr)\s*>#i', "\n\n", $html ) ?? $html;
		$html = preg_replace( '#<\s*li[^>]*>#i', '- ', $html ) ?? $html;
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure helper without WordPress; the result is plain text.
		$text = str_replace( array( "\r\n", "\r", "\xC2\xA0" ), array( "\n", "\n", ' ' ), $text );
		$text = preg_replace( "/[ \t]+/", ' ', $text ) ?? $text;
		$text = preg_replace( "/\n[ \t]+/", "\n", $text ) ?? $text;
		$text = preg_replace( "/\n{3,}/", "\n\n", $text ) ?? $text;

		return trim( $text );
	}

	/**
	 * Fold all lines and join them with CRLF (also after the last line).
	 *
	 * @param list<string> $lines Unfolded lines.
	 */
	private static function join( array $lines ): string {
		return implode( self::EOL, array_map( array( self::class, 'fold' ), $lines ) ) . self::EOL;
	}

	/**
	 * `HHMMSS` for an `HH:MM` or `HH:MM:SS` time, null when there is none.
	 *
	 * @param string $value Time.
	 */
	private static function time( string $value ): ?string {
		if ( 1 !== preg_match( '/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $m ) ) {
			return null;
		}

		return $m[1] . $m[2] . ( $m[3] ?? '00' );
	}

	/**
	 * `YYYYMMDD` for a `YYYY-MM-DD` date.
	 *
	 * @param string $date Date.
	 */
	private static function compact_date( string $date ): string {
		return str_replace( '-', '', $date );
	}

	/**
	 * The day after a `YYYY-MM-DD` date.
	 *
	 * @param string $date Date.
	 */
	private static function next_day( string $date ): string {
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );

		return false === $day ? $date : $day->modify( '+1 day' )->format( 'Y-m-d' );
	}

	/**
	 * A string value of an array, empty when missing.
	 *
	 * @param array<string, mixed> $values Values.
	 * @param string               $key    Key.
	 */
	private static function str( array $values, string $key ): string {
		return isset( $values[ $key ] ) && is_scalar( $values[ $key ] ) ? (string) $values[ $key ] : '';
	}
}
