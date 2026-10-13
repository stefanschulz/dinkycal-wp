<?php
/**
 * Normalization of venue names and addresses for duplicate detection.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Venues;

defined( 'ABSPATH' ) || exit;

/**
 * Pure string helpers (no WordPress calls).
 */
final class Normalizer {

	/**
	 * Name without case, extra whitespace and a trailing country code such as "(NL)".
	 *
	 * @param string $name Venue name.
	 */
	public static function name( string $name ): string {
		$name = mb_strtolower( trim( $name ) );
		$name = (string) preg_replace( '/\s*\(\s*[a-z]{2,3}\s*\)\s*$/u', '', $name );

		return self::collapse( $name );
	}

	/**
	 * Address without case, punctuation and extra whitespace.
	 *
	 * @param string $address Venue address.
	 */
	public static function address( string $address ): string {
		$address = mb_strtolower( trim( $address ) );
		$address = (string) preg_replace( '/[,.;]+/u', ' ', $address );

		return self::collapse( $address );
	}

	/**
	 * Whether two venues are the same place: same normalized name AND same normalized address.
	 *
	 * @param string $name_a    Name A.
	 * @param string $address_a Address A.
	 * @param string $name_b    Name B.
	 * @param string $address_b Address B.
	 */
	public static function same_venue( string $name_a, string $address_a, string $name_b, string $address_b ): bool {
		return self::name( $name_a ) === self::name( $name_b ) && self::address( $address_a ) === self::address( $address_b );
	}

	/**
	 * Collapse whitespace.
	 *
	 * @param string $value Value.
	 */
	private static function collapse( string $value ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}
}
