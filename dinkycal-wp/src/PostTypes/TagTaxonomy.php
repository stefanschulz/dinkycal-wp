<?php
/**
 * Event tag taxonomy.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\PostTypes;

use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `dinkycal_tag` (non-hierarchical, any number per event): extra properties such as "Club" or "Open air".
 * The standard WordPress tag box is used for the input.
 */
final class TagTaxonomy {

	public const NAME = 'dinkycal_tag';

	/**
	 * Register the taxonomy.
	 */
	public function register(): void {
		register_taxonomy(
			self::NAME,
			EventPostType::NAME,
			array(
				'labels'            => array(
					'name'                       => _x( 'Tags', 'taxonomy general name', 'dinkycal' ),
					'singular_name'              => _x( 'Tag', 'taxonomy singular name', 'dinkycal' ),
					'menu_name'                  => __( 'Tags', 'dinkycal' ),
					'all_items'                  => __( 'All Tags', 'dinkycal' ),
					'edit_item'                  => __( 'Edit Tag', 'dinkycal' ),
					'add_new_item'               => __( 'Add New Tag', 'dinkycal' ),
					'search_items'               => __( 'Search Tags', 'dinkycal' ),
					'not_found'                  => __( 'No tags found.', 'dinkycal' ),
					'separate_items_with_commas' => __( 'Separate tags with commas', 'dinkycal' ),
					'choose_from_most_used'      => __( 'Choose from the most used tags', 'dinkycal' ),
					'add_or_remove_items'        => __( 'Add or remove tags', 'dinkycal' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rest_base'         => 'dinkycal-tags',
				'rewrite'           => array(
					'slug'       => Settings::archive_slug() . '/tag',
					'with_front' => false,
				),
				'capabilities'      => array(
					'manage_terms' => 'manage_dinkycal_tags',
					'edit_terms'   => 'edit_dinkycal_tags',
					'delete_terms' => 'delete_dinkycal_tags',
					'assign_terms' => 'assign_dinkycal_tags',
				),
			)
		);
	}
}
