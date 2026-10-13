<?php
/**
 * Minimal Open Graph and description metadata for event pages, only when no SEO plugin does it.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Feeds\IcalWriter;
use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Switch off with `add_filter( 'dinkycal_open_graph', '__return_false' )`; it switches itself off when
 * Yoast SEO, Rank Math, The SEO Framework or All in One SEO is active.
 */
final class OpenGraph {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print' ), 5 );
	}

	/**
	 * Whether an SEO plugin takes care of the metadata.
	 */
	public static function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * Print the tags on event detail pages.
	 */
	public function print(): void {
		if ( ! is_singular( EventPostType::NAME ) || self::seo_plugin_active() || ! apply_filters( 'dinkycal_open_graph', true ) ) {
			return;
		}

		$post = get_queried_object();

		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return;
		}

		$description = self::description( $post );
		$image       = get_the_post_thumbnail_url( $post, 'large' );
		$tags        = array(
			array( 'property', 'og:type', 'website' ),
			array( 'property', 'og:title', IcalWriter::html_to_text( $post->post_title ) ),
			array( 'property', 'og:url', (string) get_permalink( $post ) ),
			array( 'property', 'og:site_name', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
		);

		if ( '' !== $description ) {
			$tags[] = array( 'name', 'description', $description );
			$tags[] = array( 'property', 'og:description', $description );
		}

		if ( is_string( $image ) && '' !== $image ) {
			$tags[] = array( 'property', 'og:image', $image );
		}

		foreach ( $tags as $tag ) {
			printf( '<meta %1$s="%2$s" content="%3$s">' . "\n", esc_attr( $tag[0] ), esc_attr( $tag[1] ), esc_attr( $tag[2] ) );
		}
	}

	/**
	 * Short plain-text description.
	 *
	 * @param \WP_Post $post Event.
	 */
	public static function description( \WP_Post $post ): string {
		$source = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$text   = trim( (string) preg_replace( '/\s+/u', ' ', IcalWriter::html_to_text( strip_shortcodes( $source ) ) ) );

		return mb_strlen( $text ) > 200 ? rtrim( mb_substr( $text, 0, 199 ) ) . '…' : $text;
	}
}
