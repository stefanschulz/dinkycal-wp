<?php
/**
 * Date and time formatting for the frontend (site language, no time zone shifts).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Event dates are "floating": 19:30 stays 19:30. Formatting therefore treats the stored date as UTC and
 * formats it in UTC, so the site time zone never shifts it. Names of days and months come from `wp_date()`.
 */
final class Format {

	/**
	 * Format a `YYYY-MM-DD` date.
	 *
	 * @param string $date   Date.
	 * @param string $format PHP date format.
	 */
	public static function date( string $date, string $format ): string {
		$utc       = new \DateTimeZone( 'UTC' );
		$timestamp = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $utc );

		if ( false === $timestamp ) {
			return '';
		}

		return (string) wp_date( $format, $timestamp->getTimestamp(), $utc );
	}

	/**
	 * Format a `HH:MM` time with the site's time format.
	 *
	 * @param string $time Time.
	 */
	public static function time( string $time ): string {
		$utc       = new \DateTimeZone( 'UTC' );
		$timestamp = \DateTimeImmutable::createFromFormat( '!H:i', $time, $utc );

		if ( false === $timestamp ) {
			return '';
		}

		// Suffixes such as "Uhr" belong into the site's time format (Settings > General), for example: H:i \U\h\r
		return (string) wp_date( (string) get_option( 'time_format', 'H:i' ), $timestamp->getTimestamp(), $utc );
	}
}
