<?php
/**
 * Activation and deactivation.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lifecycle handlers. Both are idempotent.
 */
final class Activator {

	/**
	 * Activation: register types, roles, default terms and settings, then flush rewrite rules once.
	 */
	public static function activate(): void {
		Plugin::register_content_types();
		Rewrite::add_rules();
		Capabilities::grant();
		self::seed_terms();
		Tags::ensure_club_tag();

		add_option( Settings::OPTION, Settings::defaults(), '', false );
		update_option( Plugin::DB_VERSION_OPTION, DINKYCAL_VERSION, false );

		flush_rewrite_rules();
	}

	/**
	 * Deactivation: remove role capabilities, drop rewrite rules. Data stays untouched.
	 */
	public static function deactivate(): void {
		Capabilities::revoke();

		unregister_post_type( EventPostType::NAME );
		unregister_post_type( VenuePostType::NAME );
		unregister_taxonomy( CategoryTaxonomy::NAME );
		unregister_taxonomy( TagTaxonomy::NAME );

		flush_rewrite_rules();
	}

	/**
	 * Create the default categories if they do not exist (matched by slug, so renamed terms are left alone).
	 */
	private static function seed_terms(): void {
		$defaults = array(
			'konzerte' => __( 'Concerts & Festivals', 'dinkycal' ),
			'verein'   => __( 'Club', 'dinkycal' ),
		);

		foreach ( $defaults as $slug => $name ) {
			if ( term_exists( $slug, CategoryTaxonomy::NAME ) ) {
				continue;
			}

			wp_insert_term( $name, CategoryTaxonomy::NAME, array( 'slug' => $slug ) );
		}
	}
}
