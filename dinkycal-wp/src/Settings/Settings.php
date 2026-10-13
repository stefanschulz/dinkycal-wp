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
			'map_mode'                => 'link',
			'club_event_label'        => '',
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

		return '' === $slug ? 'feed.ics' : $slug;
	}
}
