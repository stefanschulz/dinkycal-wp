<?php
/**
 * Renders event lists (archive, block, shortcode) with the markup contract of specification 04.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Feeds\FeedEndpoint;
use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * One renderer for every output path, so the markup exists exactly once.
 */
final class Renderer {

	public const LAYOUTS = array( 'list', 'cards' );

	/**
	 * Default configuration of a list.
	 *
	 * @return array{scope: string, category: string, club: bool, tag: string, limit: int, show_filter: bool, show_search: bool, show_pagination: bool, group_by_month: bool, show_details_link: bool, show_image: bool, show_performers: bool, layout: string, archive: bool}
	 */
	public static function defaults(): array {
		return array(
			'scope'             => 'past' === Settings::get( 'default_scope' ) ? 'past' : 'upcoming',
			'category'          => '',
			'club'              => false,
			'tag'               => '',
			'limit'             => 5,
			'show_filter'       => false,
			'show_search'       => false,
			'show_pagination'   => false,
			'group_by_month'    => false,
			'show_details_link' => false,
			'show_image'        => false,
			'show_performers'   => true,
			'layout'            => 'list',
			'archive'           => false,
		);
	}

	/**
	 * Configuration of the archive page, from the settings.
	 *
	 * @return array{scope: string, category: string, club: bool, tag: string, limit: int, show_filter: bool, show_search: bool, show_pagination: bool, group_by_month: bool, show_details_link: bool, show_image: bool, show_performers: bool, layout: string, archive: bool}
	 */
	public static function archive_config(): array {
		return array_merge(
			self::defaults(),
			array(
				'limit'           => max( 1, min( 100, (int) Settings::get( 'per_page' ) ) ),
				'show_filter'     => true,
				'show_search'     => (bool) Settings::get( 'show_search' ),
				'show_pagination' => true,
				'group_by_month'  => (bool) Settings::get( 'group_by_month' ),
				'archive'         => true,
			)
		);
	}

	/**
	 * Merge and validate configuration values (shortcode attributes, block attributes).
	 *
	 * @param array<string, mixed> $atts Values (snake_case keys of {@see Renderer::defaults()}).
	 * @return array{scope: string, category: string, club: bool, tag: string, limit: int, show_filter: bool, show_search: bool, show_pagination: bool, group_by_month: bool, show_details_link: bool, show_image: bool, show_performers: bool, layout: string, archive: bool}
	 */
	public static function normalize( array $atts ): array {
		$config = array_merge( self::defaults(), array_intersect_key( $atts, self::defaults() ) );

		$category = is_scalar( $config['category'] ) ? strtolower( trim( (string) $config['category'] ) ) : '';

		return array(
			'scope'             => 'past' === $config['scope'] ? 'past' : 'upcoming',
			'category'          => 1 === preg_match( '/^[a-z0-9_-]{1,100}$/', $category ) ? $category : '',
			'club'              => Validation::bool( $config['club'] ),
			'tag'               => self::slug( $config['tag'] ),
			'limit'             => max( 1, min( 100, (int) $config['limit'] ) ),
			'show_filter'       => Validation::bool( $config['show_filter'] ),
			'show_search'       => Validation::bool( $config['show_search'] ),
			'show_pagination'   => Validation::bool( $config['show_pagination'] ),
			'group_by_month'    => Validation::bool( $config['group_by_month'] ),
			'show_details_link' => Validation::bool( $config['show_details_link'] ),
			'show_image'        => Validation::bool( $config['show_image'] ),
			'show_performers'   => Validation::bool( $config['show_performers'] ),
			'layout'            => in_array( $config['layout'], self::LAYOUTS, true ) ? (string) $config['layout'] : 'list',
			'archive'           => Validation::bool( $config['archive'] ),
		);
	}

	/**
	 * A tag slug from a configuration value, or an empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function slug( mixed $value ): string {
		$slug = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';

		return 1 === preg_match( '/^[a-z0-9_-]{1,100}$/', $slug ) ? $slug : '';
	}

	/**
	 * Render a list for a block or shortcode (own query).
	 *
	 * @param array<string, mixed> $atts Configuration values.
	 */
	public static function events( array $atts ): string {
		$config      = self::normalize( $atts );
		$interactive = $config['show_filter'] || $config['show_search'] || $config['show_pagination'];

		if ( $config['archive'] ) {
			// The archive takes scope, filters, paging and grouping from the settings and the URL; the block only
			// decides how each event looks.
			return self::archive( array_intersect_key( $config, array_flip( array( 'layout', 'show_details_link', 'show_image', 'show_performers' ) ) ) );
		}

		$request = $interactive ? Params::from_request() : Params::parse( array() );
		$params  = array(
			'scope'    => '' !== $request['scope'] ? $request['scope'] : $config['scope'],
			'category' => '' !== $request['category'] ? $request['category'] : $config['category'],
			'tag'      => '' !== $request['tag'] ? $request['tag'] : $config['tag'],
			'club'     => $request['club'] || $config['club'],
			'search'   => $request['search'],
			'from'     => $request['from'],
			'to'       => $request['to'],
			'paged'    => $request['paged'],
		);

		$query = new \WP_Query(
			EventQuery::args(
				array(
					'scope'          => $params['scope'],
					'category'       => $params['category'],
					'club'           => $params['club'],
					'tag'            => $params['tag'],
					'search'         => $params['search'],
					'from'           => $params['from'],
					'to'             => $params['to'],
					'limit'          => $config['limit'],
					'paged'          => $params['paged'],
					'hide_cancelled' => ! (bool) Settings::get( 'show_cancelled_in_lists' ),
				)
			)
		);

		return self::render_list( $config, $query, $params, self::base_url() );
	}

	/**
	 * Render the archive from the main query (set up by {@see Archive}).
	 *
	 * @param array<string, mixed>|null $config Configuration; the archive defaults when null.
	 */
	public static function archive( ?array $config = null ): string {
		global $wp_query;

		$config  = null === $config ? self::archive_config() : array_merge( self::archive_config(), $config );
		$request = Params::from_request();
		$params  = array_merge(
			$request,
			array(
				'scope' => '' !== $request['scope'] ? $request['scope'] : self::default_scope(),
				'paged' => max( 1, (int) $wp_query->get( 'paged' ) ),
			)
		);

		// On a category or tag page the term is a filter like any other, so form, chips and paging keep it.
		foreach ( array(
			'category' => CategoryTaxonomy::NAME,
			'tag'      => TagTaxonomy::NAME,
		) as $key => $taxonomy ) {
			$slug = (string) $wp_query->get( $taxonomy );

			if ( '' !== $slug ) {
				$params[ $key ] = $slug;
			}
		}

		return self::render_list( $config, $wp_query, $params, self::base_url( true ) );
	}

	/**
	 * Scope used when the URL does not name one.
	 */
	public static function default_scope(): string {
		return 'past' === Settings::get( 'default_scope' ) ? 'past' : 'upcoming';
	}

	/**
	 * Render a list for a prepared query.
	 *
	 * @param array<string, mixed> $config   Configuration.
	 * @param \WP_Query            $query    Query with the events.
	 * @param array<string, mixed> $params   Active URL parameters.
	 * @param string               $base_url URL the filters and pagination links point to.
	 */
	public static function render_list( array $config, \WP_Query $query, array $params, string $base_url ): string {
		Assets::enqueue();

		/** @var \WP_Post[] $posts */
		$posts = array_values( array_filter( $query->posts, static fn ( $post ) => $post instanceof \WP_Post ) );

		self::prime_caches( $posts, (bool) $config['show_image'], $query );

		$today    = Time::today();
		$card     = 'cards' === $config['layout'];
		$template = $card ? 'event-card' : 'event-item';
		$groups   = array();

		foreach ( $posts as $post ) {
			$view = EventView::build( $post, $today );
			$key  = $config['group_by_month'] ? (string) $view['month_key'] : '';

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'heading' => $config['group_by_month'] ? (string) $view['month_heading'] : '',
					'items'   => array(),
				);
			}

			$html = Templates::render(
				$template,
				array(
					'view'   => $view,
					'config' => $config,
				)
			);

			/**
			 * Filters the HTML of one event in a list.
			 *
			 * @param string               $html   Item markup.
			 * @param array<string, mixed> $view   Event view model.
			 * @param array<string, mixed> $config List configuration.
			 */
			$groups[ $key ]['items'][] = (string) apply_filters( 'dinkycal_event_item_html', $html, $view, $config );
		}

		$context = array(
			'config'      => $config,
			'params'      => $params,
			'groups'      => array_values( $groups ),
			'is_empty'    => array() === $posts,
			'card'        => $card,
			'filter'      => $config['show_filter'] || $config['show_search'] ? self::filter_html( $config, $params, $base_url ) : '',
			'chips'       => $config['show_filter'] ? self::chips_html( $params, $base_url ) : '',
			'pagination'  => $config['show_pagination'] ? self::pagination_html( $query, $params, $base_url ) : '',
			'archive_url' => self::archive_url(),
			'feed_url'    => ! empty( $config['archive'] ) ? FeedEndpoint::url() : '',
		);

		return Templates::render( 'events-list', $context );
	}

	/**
	 * Load venues, categories and thumbnails of all listed events at once (no N+1).
	 *
	 * @param \WP_Post[] $posts      Events.
	 * @param bool       $thumbnails Whether thumbnails are needed.
	 * @param \WP_Query  $query      The query the posts came from.
	 */
	private static function prime_caches( array $posts, bool $thumbnails, \WP_Query $query ): void {
		$venue_ids = array();

		foreach ( $posts as $post ) {
			$venue_id = absint( get_post_meta( $post->ID, Fields::key( 'venue_id' ), true ) );

			if ( $venue_id > 0 ) {
				$venue_ids[ $venue_id ] = $venue_id;
			}
		}

		if ( array() !== $venue_ids ) {
			// WP_Query primes the post, meta and term caches of the venues it returns.
			new \WP_Query(
				array(
					'post_type'      => VenuePostType::NAME,
					'post_status'    => 'any',
					'post__in'       => array_values( $venue_ids ),
					'posts_per_page' => count( $venue_ids ),
					'no_found_rows'  => true,
					'orderby'        => 'none',
				)
			);
		}

		if ( $thumbnails ) {
			update_post_thumbnail_cache( $query );
		}
	}

	/**
	 * URL of the event archive.
	 */
	public static function archive_url(): string {
		$url = get_post_type_archive_link( EventPostType::NAME );

		return is_string( $url ) ? $url : home_url( '/' );
	}

	/**
	 * Base URL for filter and pagination links: the archive, or the current page for blocks and shortcodes.
	 *
	 * @param bool $archive Whether the list is the archive itself.
	 */
	private static function base_url( bool $archive = false ): string {
		if ( ! $archive && is_singular() ) {
			$url = get_permalink();

			if ( is_string( $url ) ) {
				return $url;
			}
		}

		return self::archive_url();
	}

	/**
	 * Build a URL with the given parameters.
	 *
	 * @param string               $base_url Base URL.
	 * @param array<string, mixed> $params   Parsed parameters.
	 * @param array<string, mixed> $override Values replacing the active ones.
	 */
	private static function url( string $base_url, array $params, array $override = array() ): string {
		/** @var array{scope: string, category: string, tag: string, club: bool, search: string, from: string, to: string, paged: int} $merged */
		$merged = array_merge( $params, $override );

		return add_query_arg( Params::to_query( $merged, self::default_scope() ), $base_url );
	}

	/**
	 * Filter chips (Upcoming, Club events, Archive) as real links.
	 *
	 * @param array<string, mixed> $params   Active parameters.
	 * @param string               $base_url Base URL.
	 */
	private static function chips_html( array $params, string $base_url ): string {
		$scope = (string) $params['scope'];
		$club  = (bool) $params['club'];

		$chips = array(
			array(
				'label'   => __( 'Upcoming', 'dinkycal' ),
				'url'     => self::url(
					$base_url,
					$params,
					array(
						'scope' => 'upcoming',
						'club'  => false,
						'paged' => 1,
					)
				),
				'current' => 'upcoming' === $scope && ! $club,
			),
			array(
				'label'   => __( 'Club events', 'dinkycal' ),
				'url'     => self::url(
					$base_url,
					$params,
					array(
						'scope' => 'upcoming',
						'club'  => true,
						'paged' => 1,
					)
				),
				'current' => 'upcoming' === $scope && $club,
			),
			array(
				'label'   => __( 'Archive', 'dinkycal' ),
				'url'     => self::url(
					$base_url,
					$params,
					array(
						'scope' => 'past',
						'club'  => false,
						'paged' => 1,
					)
				),
				'current' => 'past' === $scope,
			),
		);

		return Templates::render(
			'events-chips',
			array(
				'chips'     => $chips,
				'has_reset' => Params::has_filters( $params ),
				'reset_url' => add_query_arg( Params::to_query( array_merge( Params::parse( array() ), array( 'scope' => $scope ) ), self::default_scope() ), $base_url ),
			)
		);
	}

	/**
	 * Search and filter form (GET, no JavaScript needed).
	 *
	 * @param array<string, mixed> $config   Configuration.
	 * @param array<string, mixed> $params   Active parameters.
	 * @param string               $base_url Form target.
	 */
	private static function filter_html( array $config, array $params, string $base_url ): string {
		$terms = get_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => true,
			)
		);

		$tags = get_terms(
			array(
				'taxonomy'   => TagTaxonomy::NAME,
				'hide_empty' => true,
			)
		);

		return Templates::render(
			'events-filter',
			array(
				'action'      => $base_url,
				'params'      => $params,
				'categories'  => is_array( $terms ) ? $terms : array(),
				'tags'        => is_array( $tags ) ? $tags : array(),
				'show_search' => (bool) $config['show_search'],
				'hidden'      => Params::to_query(
					array_merge(
						Params::parse( array() ),
						array(
							'scope' => (string) $params['scope'],
							'club'  => (bool) $params['club'],
						)
					),
					self::default_scope()
				),
			)
		);
	}

	/**
	 * Pagination that keeps all filters.
	 *
	 * @param \WP_Query            $query    Query.
	 * @param array<string, mixed> $params   Active parameters.
	 * @param string               $base_url Base URL.
	 */
	private static function pagination_html( \WP_Query $query, array $params, string $base_url ): string {
		$total = (int) $query->max_num_pages;

		if ( $total < 2 ) {
			return '';
		}

		$marker = '999999999';
		$base   = str_replace( $marker, '%#%', self::url( $base_url, $params, array( 'paged' => (int) $marker ) ) );
		$links  = paginate_links(
			array(
				'base'      => $base,
				'format'    => '',
				'total'     => $total,
				'current'   => max( 1, (int) $params['paged'] ),
				'type'      => 'array',
				'prev_text' => __( '← Previous', 'dinkycal' ),
				'next_text' => __( 'Next →', 'dinkycal' ),
			)
		);

		return Templates::render( 'events-pagination', array( 'links' => is_array( $links ) ? $links : array() ) );
	}
}
