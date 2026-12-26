<?php
/**
 * Uninstall: remove role capabilities and options; delete content only if the setting says so.
 *
 * @package Dinkycal\WP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/autoload.php';

use Dinkycal\WP\Capabilities;
use Dinkycal\WP\Plugin;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Venues\Position;

if ( (bool) Settings::get( 'uninstall_delete_data' ) ) {
	Plugin::register_content_types();

	global $wpdb;

	$dinkycal_post_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			EventPostType::NAME,
			VenuePostType::NAME
		)
	);

	// The plugin's hooks are not registered here, so the map pictures of the venues are removed first.
	foreach ( $dinkycal_post_ids as $dinkycal_post_id ) {
		Position::forget( (int) $dinkycal_post_id );
		wp_delete_post( (int) $dinkycal_post_id, true );
	}

	foreach ( array( CategoryTaxonomy::NAME, TagTaxonomy::NAME ) as $dinkycal_taxonomy ) {
		$dinkycal_terms = get_terms(
			array(
				'taxonomy'   => $dinkycal_taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( is_array( $dinkycal_terms ) ) {
			foreach ( $dinkycal_terms as $dinkycal_term_id ) {
				wp_delete_term( (int) $dinkycal_term_id, $dinkycal_taxonomy );
			}
		}
	}
}

Capabilities::revoke();

delete_option( Settings::OPTION );
delete_option( Plugin::DB_VERSION_OPTION );

flush_rewrite_rules();
