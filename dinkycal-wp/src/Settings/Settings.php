<?php
/**
 * Plugin settings (single option, array).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Read access to the `dinkycal_settings` option with defaults.
 */
final class Settings {

	public const OPTION = 'dinkycal_settings';

	/**
	 * Default values for every setting.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'default_scope'           => 'upcoming',
			'per_page'                => 20,
			'group_by_month'          => true,
			'show_search'             => true,
			'show_cancelled_in_lists' => true,
			'archive_slug'            => 'termine',
			'feed_slug'               => 'feed.ics',
			'map_mode'                => 'picture',
			'map_search_url'          => 'https://nominatim.openstreetmap.org/search',
			'legacy_redirects'        => false,
			'skin'                    => 'none',
			'club_tag'                => 'verein',
			'uninstall_delete_data'   => false,
			'map_category_to_club'    => 'verein',
		);
	}

	/**
	 * All settings, stored values merged over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * A single setting.
	 *
	 * @param string $key Setting key.
	 */
	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * URL base of the event archive, sanitized, never empty.
	 */
	public static function archive_slug(): string {
		$slug = sanitize_title( (string) self::get( 'archive_slug' ) );

		return '' === $slug ? 'termine' : $slug;
	}

	/**
	 * File name of the iCalendar feed below the archive, sanitized, never empty.
	 */
	public static function feed_slug(): string {
		$slug = (string) preg_replace( '/[^a-z0-9._-]/', '', strtolower( (string) self::get( 'feed_slug' ) ) );

		return '' === $slug || str_starts_with( $slug, '.' ) ? 'feed.ics' : $slug;
	}

	public const FLUSH_FLAG = 'dinkycal_flush_rewrite';

	/**
	 * Sanitize the submitted settings (Settings API callback): unknown keys are dropped, every value is
	 * validated, checkboxes that are missing mean "off". Changed addresses schedule a rewrite flush.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$current  = self::all();
		$defaults = self::defaults();
		$clean    = array();

		$scope                            = isset( $input['default_scope'] ) && is_string( $input['default_scope'] ) ? $input['default_scope'] : '';
		$clean['default_scope']           = in_array( $scope, array( 'upcoming', 'past' ), true ) ? $scope : $defaults['default_scope'];
		$clean['per_page']                = max( 1, min( 100, isset( $input['per_page'] ) && is_numeric( $input['per_page'] ) ? (int) $input['per_page'] : (int) $defaults['per_page'] ) );
		$clean['group_by_month']          = ! empty( $input['group_by_month'] );
		$clean['show_search']             = ! empty( $input['show_search'] );
		$clean['show_cancelled_in_lists'] = ! empty( $input['show_cancelled_in_lists'] );
		$clean['uninstall_delete_data']   = ! empty( $input['uninstall_delete_data'] );

		$archive               = sanitize_title( isset( $input['archive_slug'] ) && is_scalar( $input['archive_slug'] ) ? (string) $input['archive_slug'] : '' );
		$clean['archive_slug'] = '' === $archive || in_array( $archive, array( 'wp-admin', 'wp-content', 'wp-json', 'feed', 'page' ), true ) ? (string) $defaults['archive_slug'] : $archive;
		$feed                  = (string) preg_replace( '/[^a-z0-9._-]/', '', strtolower( isset( $input['feed_slug'] ) && is_scalar( $input['feed_slug'] ) ? (string) $input['feed_slug'] : '' ) );
		$clean['feed_slug']    = '' === $feed || str_starts_with( $feed, '.' ) ? (string) $defaults['feed_slug'] : $feed;

		$clean['legacy_redirects'] = ! empty( $input['legacy_redirects'] );

		$map               = isset( $input['map_mode'] ) && is_string( $input['map_mode'] ) ? $input['map_mode'] : '';
		$clean['map_mode'] = in_array( $map, array( 'off', 'link', 'picture' ), true ) ? $map : (string) $defaults['map_mode'];

		// Empty switches the address search of the venue form off.
		$search                  = isset( $input['map_search_url'] ) && is_string( $input['map_search_url'] ) ? trim( $input['map_search_url'] ) : (string) $defaults['map_search_url'];
		$clean['map_search_url'] = '' === $search ? '' : (string) ( esc_url_raw( $search, array( 'https' ) ) ? esc_url_raw( $search, array( 'https' ) ) : $defaults['map_search_url'] );

		$skin          = isset( $input['skin'] ) && is_string( $input['skin'] ) ? $input['skin'] : '';
		$clean['skin'] = in_array( $skin, array( 'none', 'schallwende' ), true ) ? $skin : (string) $defaults['skin'];

		$club_tag                      = sanitize_title( isset( $input['club_tag'] ) && is_scalar( $input['club_tag'] ) ? (string) $input['club_tag'] : '' );
		$clean['club_tag']             = '' === $club_tag ? (string) $defaults['club_tag'] : $club_tag;
		$club_alias                    = sanitize_title( isset( $input['map_category_to_club'] ) && is_scalar( $input['map_category_to_club'] ) ? (string) $input['map_category_to_club'] : '' );
		$clean['map_category_to_club'] = '' === $club_alias ? '' : $club_alias;

		if ( $clean['archive_slug'] !== $current['archive_slug'] || $clean['feed_slug'] !== $current['feed_slug'] ) {
			update_option( self::FLUSH_FLAG, 1, false );
		}

		return $clean;
	}
}
