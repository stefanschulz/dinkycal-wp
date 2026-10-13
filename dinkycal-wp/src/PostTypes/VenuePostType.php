<?php
/**
 * Venue post type.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `dinkycal_venue` (admin-only; venues appear in the frontend only through events).
 */
final class VenuePostType {

	public const NAME = 'dinkycal_venue';

	/**
	 * Register the post type.
	 */
	public function register(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'              => array(
					'name'               => _x( 'Venues', 'post type general name', 'dinkycal' ),
					'singular_name'      => _x( 'Venue', 'post type singular name', 'dinkycal' ),
					'menu_name'          => _x( 'Venues', 'admin menu', 'dinkycal' ),
					'add_new'            => _x( 'Add New', 'venue', 'dinkycal' ),
					'add_new_item'       => __( 'Add New Venue', 'dinkycal' ),
					'new_item'           => __( 'New Venue', 'dinkycal' ),
					'edit_item'          => __( 'Edit Venue', 'dinkycal' ),
					'view_item'          => __( 'View Venue', 'dinkycal' ),
					'all_items'          => __( 'Venues', 'dinkycal' ),
					'search_items'       => __( 'Search Venues', 'dinkycal' ),
					'not_found'          => __( 'No venues found.', 'dinkycal' ),
					'not_found_in_trash' => __( 'No venues found in Trash.', 'dinkycal' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=' . EventPostType::NAME,
				'show_in_rest'        => true,
				'rest_base'           => 'dinkycal-venues',
				'has_archive'         => false,
				'rewrite'             => false,
				'supports'            => array( 'title', 'editor', 'revisions' ),
				'capability_type'     => array( 'dinkycal_venue', 'dinkycal_venues' ),
				'map_meta_cap'        => true,
			)
		);
	}
}
