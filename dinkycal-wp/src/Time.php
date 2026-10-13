<?php
/**
 * Single source of truth for "today".
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Date helpers in the WordPress time zone.
 */
final class Time {

	/**
	 * Today as `YYYY-MM-DD` in the site time zone. Overridable via `dinkycal_today` (tests, previews).
	 */
	public static function today(): string {
		$today = wp_date( 'Y-m-d' );

		/**
		 * Filters the date treated as "today".
		 *
		 * @param string $today Date in `YYYY-MM-DD` format.
		 */
		$filtered = apply_filters( 'dinkycal_today', $today );

		return self::is_valid_date( $filtered ) ? $filtered : $today;
	}

	/**
	 * Whether a value is a real calendar date in `YYYY-MM-DD` format.
	 *
	 * @param mixed $value Value to check.
	 */
	public static function is_valid_date( mixed $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}

		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );

		return false !== $date && $date->format( 'Y-m-d' ) === $value;
	}
}
