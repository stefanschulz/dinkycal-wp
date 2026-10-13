<?php
/**
 * Venue meta registration.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Venues;

use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\VenuePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `_dinkycal_address` (REST-visible, sanitized, capability-checked).
 */
final class VenueMeta {

	/**
	 * Register the meta field.
	 */
	public function register(): void {
		register_post_meta(
			VenuePostType::NAME,
			VenueRepository::ADDRESS_META,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => static fn ( $value ) => Validation::text( $value, 255 ),
				'auth_callback'     => static fn ( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
			)
		);
	}
}
