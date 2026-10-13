<?php
/**
 * Notice badge types (cancelled, sold out, ...).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Hinweis-Badge: allowed types and their default texts.
 */
final class Notice {

	/**
	 * Allowed notice types with their default badge texts.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		$types = array(
			'cancelled' => __( 'Cancelled', 'dinkycal' ),
			'soldout'   => __( 'Sold out', 'dinkycal' ),
			'changed'   => __( 'Programme change', 'dinkycal' ),
			'postponed' => __( 'Postponed', 'dinkycal' ),
		);

		/**
		 * Filters the available notice types (slug => default badge text).
		 *
		 * @param array<string, string> $types Notice types.
		 */
		$filtered = apply_filters( 'dinkycal_notice_types', $types );

		return is_array( $filtered ) ? $filtered : $types;
	}

	/**
	 * Whether a value is an allowed notice type.
	 *
	 * @param mixed $type Value to check.
	 */
	public static function is_valid( mixed $type ): bool {
		return is_string( $type ) && '' !== $type && array_key_exists( $type, self::types() );
	}

	/**
	 * Badge text: the custom text, or the default text of the type; empty for no notice.
	 *
	 * @param string $type        Notice type.
	 * @param string $custom_text Custom text (may be empty).
	 */
	public static function badge_text( string $type, string $custom_text = '' ): string {
		if ( ! self::is_valid( $type ) ) {
			return '';
		}

		return '' !== $custom_text ? $custom_text : self::types()[ $type ];
	}
}
