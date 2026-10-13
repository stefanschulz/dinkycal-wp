<?php
/**
 * Event category taxonomy.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\PostTypes;

use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `dinkycal_category` (non-hierarchical).
 */
final class CategoryTaxonomy {

	public const NAME = 'dinkycal_category';

	/**
	 * Register the taxonomy.
	 */
	public function register(): void {
		register_taxonomy(
			self::NAME,
			EventPostType::NAME,
			array(
				'labels'            => array(
					'name'          => _x( 'Categories', 'taxonomy general name', 'dinkycal' ),
					'singular_name' => _x( 'Category', 'taxonomy singular name', 'dinkycal' ),
					'menu_name'     => __( 'Categories', 'dinkycal' ),
					'all_items'     => __( 'All Categories', 'dinkycal' ),
					'edit_item'     => __( 'Edit Category', 'dinkycal' ),
					'add_new_item'  => __( 'Add New Category', 'dinkycal' ),
					'search_items'  => __( 'Search Categories', 'dinkycal' ),
					'not_found'     => __( 'No categories found.', 'dinkycal' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'meta_box_cb'       => false,
				'show_in_rest'      => true,
				'rest_base'         => 'dinkycal-categories',
				'rewrite'           => array(
					'slug'       => Settings::archive_slug() . '/kategorie',
					'with_front' => false,
				),
				'capabilities'      => array(
					'manage_terms' => 'manage_dinkycal_categories',
					'edit_terms'   => 'edit_dinkycal_categories',
					'delete_terms' => 'delete_dinkycal_categories',
					'assign_terms' => 'assign_dinkycal_categories',
				),
			)
		);
	}
}
