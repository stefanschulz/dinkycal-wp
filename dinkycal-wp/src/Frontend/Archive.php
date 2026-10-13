<?php
/**
 * The event archive (`/termine/`): main query, templates, robots.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the list parameters to the archive's main query and provides the templates for block themes
 * (a registered block template) and classic themes (a plugin template as fallback).
 */
final class Archive {

	public const TEMPLATE_SLUG = 'archive-dinkycal_event';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'pre_get_posts', array( $this, 'pre_get_posts' ) );
		add_action( 'init', array( $this, 'register_block_template' ), 20 );
		add_filter( 'template_include', array( $this, 'classic_template' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
	}

	/**
	 * Whether a query is the event archive or an event category archive.
	 *
	 * @param \WP_Query $query Query.
	 */
	private function is_event_archive( \WP_Query $query ): bool {
		return $query->is_post_type_archive( EventPostType::NAME ) || $query->is_tax( CategoryTaxonomy::NAME );
	}

	/**
	 * Apply scope, filters, search, ordering and paging to the main query of the archive.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function pre_get_posts( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $this->is_event_archive( $query ) ) {
			return;
		}

		$request = Params::from_request();
		$is_tax  = $query->is_tax( CategoryTaxonomy::NAME );
		$paged   = $request['paged'] > 1 ? $request['paged'] : max( 1, (int) $query->get( 'paged' ) );
		$args    = EventQuery::args(
			array(
				'scope'          => '' !== $request['scope'] ? $request['scope'] : Renderer::default_scope(),
				'category'       => $is_tax ? '' : $request['category'],
				'club'           => $request['club'],
				'search'         => $request['search'],
				'from'           => $request['from'],
				'to'             => $request['to'],
				'hide_cancelled' => ! (bool) Settings::get( 'show_cancelled_in_lists' ),
			)
		);

		$query->set( 'meta_query', $args['meta_query'] );
		$query->set( 'orderby', $args['orderby'] );
		$query->set( 'posts_per_page', max( 1, min( 100, (int) Settings::get( 'per_page' ) ) ) );
		$query->set( 'paged', $paged );
		$query->set( 'ignore_sticky_posts', true );

		if ( isset( $args['tax_query'] ) ) {
			$query->set( 'tax_query', $args['tax_query'] );
		}

		if ( isset( $args[ EventQuery::QUERY_ARG_SEARCH ] ) ) {
			$query->set( EventQuery::QUERY_ARG_SEARCH, $args[ EventQuery::QUERY_ARG_SEARCH ] );
		}
	}

	/**
	 * Provide the archive template for block themes (overridable in the theme or the site editor).
	 */
	public function register_block_template(): void {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		register_block_template(
			'dinkycal//' . self::TEMPLATE_SLUG,
			array(
				'title'       => __( 'Event archive', 'dinkycal' ),
				'description' => __( 'Lists upcoming and past events with filters.', 'dinkycal' ),
				'content'     => '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->'
					. '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->'
					. '<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">'
					. '<!-- wp:query-title {"type":"archive","showPrefix":false} /-->'
					. '<!-- wp:dinkycal/events {"archive":true} /-->'
					. '</main><!-- /wp:group -->'
					. '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->',
			)
		);
	}

	/**
	 * Fallback for classic themes without their own `archive-dinkycal_event.php`.
	 *
	 * @param string $template Template chosen by WordPress.
	 */
	public function classic_template( string $template ): string {
		if ( wp_is_block_theme() || ! is_post_type_archive( EventPostType::NAME ) ) {
			return $template;
		}

		if ( '' !== locate_template( array( self::TEMPLATE_SLUG . '.php' ) ) ) {
			return $template;
		}

		return Templates::locate( 'archive-template' );
	}

	/**
	 * Keep filtered result pages (search, date range) out of search engines.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public function robots( array $robots ): array {
		if ( ( is_post_type_archive( EventPostType::NAME ) || is_tax( CategoryTaxonomy::NAME ) ) && Params::is_noindex( Params::from_request() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}

		return $robots;
	}
}
