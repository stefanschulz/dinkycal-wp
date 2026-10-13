<?php
/**
 * Custom capabilities for events, venues and categories.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Capability list and role assignment (Administrator and Editor; never Author).
 */
final class Capabilities {

	/**
	 * Roles that manage events.
	 */
	public const ROLES = array( 'administrator', 'editor' );

	/**
	 * Primitive capabilities of a custom post type capability set.
	 *
	 * @param string $plural Plural capability base, e.g. `dinkycal_events`.
	 * @return string[]
	 */
	public static function for_post_type( string $plural ): array {
		$caps = array();

		foreach ( array( 'edit', 'edit_others', 'publish', 'read_private', 'delete', 'delete_private', 'delete_published', 'delete_others', 'edit_private', 'edit_published' ) as $prefix ) {
			$caps[] = $prefix . '_' . $plural;
		}

		return $caps;
	}

	/**
	 * Every capability the plugin defines.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_merge(
			self::for_post_type( 'dinkycal_events' ),
			self::for_post_type( 'dinkycal_venues' ),
			array(
				'manage_dinkycal_categories',
				'edit_dinkycal_categories',
				'delete_dinkycal_categories',
				'assign_dinkycal_categories',
				'manage_dinkycal_tags',
				'edit_dinkycal_tags',
				'delete_dinkycal_tags',
				'assign_dinkycal_tags',
			)
		);
	}

	/**
	 * Grant all capabilities to the managing roles (idempotent).
	 */
	public static function grant(): void {
		foreach ( self::ROLES as $role_name ) {
			$role = get_role( $role_name );

			if ( null === $role ) {
				continue;
			}

			foreach ( self::all() as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Remove all capabilities from the managing roles (idempotent).
	 */
	public static function revoke(): void {
		foreach ( self::ROLES as $role_name ) {
			$role = get_role( $role_name );

			if ( null === $role ) {
				continue;
			}

			foreach ( self::all() as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}
}
