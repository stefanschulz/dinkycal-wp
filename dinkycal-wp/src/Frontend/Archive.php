<?php
/**
 * The event archive (`/termine/`): main query, templates, robots.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\TagTaxonomy;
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
		add_filter( 'taxonomy_template_hierarchy', array( $this, 'template_hierarchy' ) );
		add_filter( 'template_include', array( $this, 'classic_template' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
	}

	/**
	 * Whether a query is the event archive or the page of an event category or tag.
	 *
	 * @param \WP_Query $query Query.
	 */
	private function is_event_archive( \WP_Query $query ): bool {
		return $query->is_post_type_archive( EventPostType::NAME ) || $query->is_tax( array( CategoryTaxonomy::NAME, TagTaxonomy::NAME ) );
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
		// The term of a category or tag page is already part of the query.
		$fixed_category = '' !== (string) $query->get( CategoryTaxonomy::NAME );
		$fixed_tag      = '' !== (string) $query->get( TagTaxonomy::NAME );
		$paged          = $request['paged'] > 1 ? $request['paged'] : max( 1, (int) $query->get( 'paged' ) );
		$args           = EventQuery::args(
			array(
				'scope'          => '' !== $request['scope'] ? $request['scope'] : Renderer::default_scope(),
				'category'       => $fixed_category ? '' : $request['category'],
				'tag'            => $fixed_tag ? '' : $request['tag'],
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
	 * Show category and tag pages with the event archive template unless the theme has one for the taxonomy.
	 *
	 * @param string[] $templates Template file names, most specific first.
	 * @return string[]
	 */
	public function template_hierarchy( array $templates ): array {
		if ( ! is_tax( array( CategoryTaxonomy::NAME, TagTaxonomy::NAME ) ) || in_array( self::TEMPLATE_SLUG . '.php', $templates, true ) ) {
			return $templates;
		}

		$generic = array_search( 'taxonomy.php', $templates, true );
		array_splice( $templates, false === $generic ? count( $templates ) : (int) $generic, 0, array( self::TEMPLATE_SLUG . '.php' ) );

		return $templates;
	}

	/**
	 * Fallback for classic themes without their own `archive-dinkycal_event.php`.
	 *
	 * @param string $template Template chosen by WordPress.
	 */
	public function classic_template( string $template ): string {
		$is_tax = is_tax( array( CategoryTaxonomy::NAME, TagTaxonomy::NAME ) );

		if ( wp_is_block_theme() || ! ( $is_tax || is_post_type_archive( EventPostType::NAME ) ) ) {
			return $template;
		}

		$own  = array( self::TEMPLATE_SLUG . '.php' );
		$term = $is_tax ? get_queried_object() : null;

		if ( $term instanceof \WP_Term ) {
			$own[] = 'taxonomy-' . $term->taxonomy . '-' . $term->slug . '.php';
			$own[] = 'taxonomy-' . $term->taxonomy . '.php';
		}

		if ( '' !== locate_template( $own ) ) {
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
		if ( ( is_post_type_archive( EventPostType::NAME ) || is_tax( array( CategoryTaxonomy::NAME, TagTaxonomy::NAME ) ) ) && Params::is_noindex( Params::from_request() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}

		return $robots;
	}
}
