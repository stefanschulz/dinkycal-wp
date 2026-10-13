<?php
/**
 * Event slugs: no clash with the plugin's own addresses, and the event date as the tie-breaker.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Slug strategy (specification 04, section 9): an event with the title of an existing one gets
 * `<slug>-<date>` instead of `<slug>-2`. Words that belong to the plugin's own addresses are reserved.
 */
final class Slugs {

	/**
	 * Slugs an event may not use: `/termine/kategorie/…`, `/termine/feed.ics`, `/termine/<slug>/ics/`, paging, feeds.
	 */
	public const RESERVED = array( 'kategorie', 'feed', 'feed-ics', 'ics', 'page', 'embed', 'amp' );

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'wp_unique_post_slug_is_bad_flat_slug', array( $this, 'is_reserved' ), 10, 3 );
		add_filter( 'wp_unique_post_slug', array( $this, 'prefer_date_suffix' ), 10, 6 );
	}

	/**
	 * Reserved words make WordPress append a number.
	 *
	 * @param bool   $is_bad    Whether the slug is already rejected.
	 * @param string $slug      Candidate slug.
	 * @param string $post_type Post type.
	 */
	public function is_reserved( bool $is_bad, string $slug, string $post_type ): bool {
		if ( EventPostType::NAME === $post_type && in_array( $slug, self::RESERVED, true ) ) {
			return true;
		}

		return $is_bad;
	}

	/**
	 * When WordPress had to make the slug unique, try `<original>-<date>` first.
	 *
	 * @param string $slug          Unique slug chosen by WordPress.
	 * @param int    $post_id       Post ID.
	 * @param string $post_status   Post status.
	 * @param string $post_type     Post type.
	 * @param int    $post_parent   Parent ID.
	 * @param string $original_slug Slug before it was made unique.
	 */
	public function prefer_date_suffix( string $slug, int $post_id, string $post_status, string $post_type, int $post_parent, string $original_slug ): string {
		unset( $post_status, $post_parent );

		if ( EventPostType::NAME !== $post_type || $slug === $original_slug || in_array( $original_slug, self::RESERVED, true ) ) {
			return $slug;
		}

		$date = $this->date_for( $post_id );

		if ( '' === $date ) {
			return $slug;
		}

		$candidate = $original_slug . '-' . $date;

		return $this->is_free( $candidate, $post_id ) ? $candidate : $slug;
	}

	/**
	 * After the event's date is known (the form saves it after the post itself), replace a numeric suffix that
	 * WordPress added for uniqueness by the date.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function apply_date_suffix( int $post_id ): void {
		$post = get_post( $post_id );

		if ( null === $post || EventPostType::NAME !== $post->post_type || '' === $post->post_name ) {
			return;
		}

		$base = sanitize_title( $post->post_title );

		// Only a suffix WordPress generated: "<title-slug>-<number>" while the title itself does not end that way.
		if ( '' === $base || $post->post_name === $base || 1 !== preg_match( '/^' . preg_quote( $base, '/' ) . '-\d{1,3}$/', $post->post_name ) ) {
			return;
		}

		$date = EventMeta::get( $post_id )['date_from'];

		if ( '' === $date ) {
			return;
		}

		$candidate = $base . '-' . $date;

		if ( $candidate === $post->post_name || ! ( new self() )->is_free( $candidate, $post_id ) ) {
			return;
		}

		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => $candidate,
			)
		);
	}

	/**
	 * The event date for a post: the submitted form value, else the stored one.
	 *
	 * @param int $post_id Post ID.
	 */
	private function date_for( int $post_id ): string {
		// Only a hint for the slug; the value is validated and nothing is written. The form itself is nonce-checked when saving.
		$form = isset( $_POST['dinkycal'] ) && is_array( $_POST['dinkycal'] ) ? wp_unslash( $_POST['dinkycal'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
		$date = Validation::date( $form['date_from'] ?? '' );

		if ( '' === $date && $post_id > 0 ) {
			$date = EventMeta::get( $post_id )['date_from'];
		}

		return $date;
	}

	/**
	 * Whether no other event uses a slug.
	 *
	 * @param string $slug    Slug.
	 * @param int    $post_id Event that may keep it.
	 */
	private function is_free( string $slug, int $post_id ): bool {
		$existing = get_posts(
			array(
				'name'           => $slug,
				'post_type'      => EventPostType::NAME,
				'post_status'    => 'any',
				'post__not_in'   => array( $post_id ),
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		return array() === $existing && ! in_array( $slug, self::RESERVED, true );
	}
}
