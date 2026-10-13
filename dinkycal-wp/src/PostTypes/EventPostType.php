<?php
/**
 * Event post type.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\PostTypes;

use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `dinkycal_event`.
 */
final class EventPostType {

	public const NAME = 'dinkycal_event';

	/**
	 * Register the post type.
	 */
	public function register(): void {
		$slug = Settings::archive_slug();

		register_post_type(
			self::NAME,
			array(
				'labels'              => array(
					'name'               => _x( 'Events', 'post type general name', 'dinkycal' ),
					'singular_name'      => _x( 'Event', 'post type singular name', 'dinkycal' ),
					'menu_name'          => _x( 'Events', 'admin menu', 'dinkycal' ),
					'add_new'            => _x( 'Add New', 'event', 'dinkycal' ),
					'add_new_item'       => __( 'Add New Event', 'dinkycal' ),
					'new_item'           => __( 'New Event', 'dinkycal' ),
					'edit_item'          => __( 'Edit Event', 'dinkycal' ),
					'view_item'          => __( 'View Event', 'dinkycal' ),
					'view_items'         => __( 'View Events', 'dinkycal' ),
					'all_items'          => __( 'All Events', 'dinkycal' ),
					'search_items'       => __( 'Search Events', 'dinkycal' ),
					'not_found'          => __( 'No events found.', 'dinkycal' ),
					'not_found_in_trash' => __( 'No events found in Trash.', 'dinkycal' ),
					'archives'           => __( 'Event Archive', 'dinkycal' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'rest_base'           => 'dinkycal-events',
				'menu_position'       => 21,
				'menu_icon'           => 'dashicons-calendar-alt',
				'has_archive'         => $slug,
				'rewrite'             => array(
					'slug'       => $slug,
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'author', 'custom-fields' ),
				'capability_type'     => array( 'dinkycal_event', 'dinkycal_events' ),
				'map_meta_cap'        => true,
				'taxonomies'          => array( CategoryTaxonomy::NAME ),
			)
		);
	}
}
