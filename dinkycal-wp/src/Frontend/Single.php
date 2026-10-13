<?php
/**
 * The event detail page: templates for block themes and classic themes, and the block that prints it.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks for `/termine/<slug>/`.
 */
final class Single {

	public const TEMPLATE_SLUG = 'single-dinkycal_event';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'init', array( $this, 'register_block_template' ), 20 );
		add_filter( 'template_include', array( $this, 'classic_template' ) );
	}

	/**
	 * Register the block `dinkycal/event-single` (prints the detail page of the current event).
	 */
	public function register_block(): void {
		register_block_type( DINKYCAL_DIR . 'blocks/event-single' );
	}

	/**
	 * Provide the single template for block themes (overridable in the theme or the site editor).
	 */
	public function register_block_template(): void {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		register_block_template(
			'dinkycal//' . self::TEMPLATE_SLUG,
			array(
				'title'       => __( 'Single event', 'dinkycal' ),
				'description' => __( 'Shows one event with date, venue, tickets and description.', 'dinkycal' ),
				'content'     => '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->'
					. '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->'
					. '<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">'
					. '<!-- wp:dinkycal/event-single /-->'
					. '</main><!-- /wp:group -->'
					. '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->',
			)
		);
	}

	/**
	 * Fallback for classic themes without their own `single-dinkycal_event.php`.
	 *
	 * @param string $template Template chosen by WordPress.
	 */
	public function classic_template( string $template ): string {
		if ( wp_is_block_theme() || ! is_singular( EventPostType::NAME ) ) {
			return $template;
		}

		if ( '' !== locate_template( array( self::TEMPLATE_SLUG . '.php' ) ) ) {
			return $template;
		}

		return Templates::locate( 'single-template' );
	}
}
