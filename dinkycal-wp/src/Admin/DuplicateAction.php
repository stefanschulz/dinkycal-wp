<?php
/**
 * "Duplicate" action: copies an event as a new draft.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Admin-post handler `dinkycal_duplicate`. The copy is always a draft (DinkyCal 1.5.1).
 */
final class DuplicateAction {

	private const ACTION = 'dinkycal_duplicate';

	/**
	 * Register the handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Nonce-protected URL of the action.
	 *
	 * @param int $post_id Event to copy.
	 */
	public static function url( int $post_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'post'   => $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $post_id
		);
	}

	/**
	 * Handle the request and redirect to the copy.
	 */
	public function handle(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		check_admin_referer( self::ACTION . '_' . $post_id );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to copy this event.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		$copy_id = self::duplicate( $post_id );

		if ( 0 === $copy_id ) {
			wp_die( esc_html__( 'The event could not be copied.', 'dinkycal' ), '', array( 'response' => 404 ) );
		}

		Notices::add( 'success', __( 'Copy saved as a draft. Please check the data and publish it.', 'dinkycal' ) );

		wp_safe_redirect( (string) get_edit_post_link( $copy_id, 'raw' ) );
		exit;
	}

	/**
	 * Copy an event as a draft: content, thumbnail, category and all event fields (except the import source).
	 *
	 * @param int $post_id Event to copy.
	 * @return int ID of the copy, 0 on failure.
	 */
	public static function duplicate( int $post_id ): int {
		$source = get_post( $post_id );

		if ( null === $source || EventPostType::NAME !== $source->post_type ) {
			return 0;
		}

		$copy_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => EventPostType::NAME,
					'post_status'  => 'draft',
					'post_title'   => $source->post_title,
					'post_content' => $source->post_content,
					'post_excerpt' => $source->post_excerpt,
					'post_author'  => get_current_user_id(),
				)
			),
			true
		);

		if ( is_wp_error( $copy_id ) || 0 === $copy_id ) {
			return 0;
		}

		$skip = array( Fields::key( 'source_id' ) );

		foreach ( get_post_meta( $post_id ) as $key => $values ) {
			if ( ! str_starts_with( $key, Fields::PREFIX ) || in_array( $key, $skip, true ) ) {
				continue;
			}

			foreach ( $values as $value ) {
				add_post_meta( $copy_id, $key, wp_slash( $value ) );
			}
		}

		$thumbnail = get_post_thumbnail_id( $post_id );

		if ( $thumbnail ) {
			set_post_thumbnail( $copy_id, (int) $thumbnail );
		}

		$terms = wp_get_object_terms( $post_id, CategoryTaxonomy::NAME, array( 'fields' => 'ids' ) );

		if ( is_array( $terms ) && array() !== $terms ) {
			wp_set_object_terms( $copy_id, array_map( 'intval', $terms ), CategoryTaxonomy::NAME );
		}

		$tags = wp_get_object_terms( $post_id, TagTaxonomy::NAME, array( 'fields' => 'ids' ) );

		if ( is_array( $tags ) && array() !== $tags ) {
			wp_set_object_terms( $copy_id, array_map( 'intval', $tags ), TagTaxonomy::NAME );
		}

		return (int) $copy_id;
	}
}
