<?php
/**
 * Single-event cards: the "next event" hero and a chosen event.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Output for the blocks `dinkycal/next-event` and `dinkycal/event` and their shortcodes. Both return an empty
 * string when there is nothing to show, so no empty container is left behind.
 */
final class Cards {

	public const PERFORMERS_LENGTH = 80;

	/**
	 * Defaults of a card.
	 *
	 * @return array{label: string, category: string, club: bool, tag: string, show_details_link: bool, show_image: bool, heading_level: int}
	 */
	public static function defaults(): array {
		return array(
			'label'             => '',
			'category'          => '',
			'club'              => false,
			'tag'               => '',
			'show_details_link' => true,
			'show_image'        => false,
			'heading_level'     => 3,
		);
	}

	/**
	 * Merge and validate card configuration.
	 *
	 * @param array<string, mixed> $atts Values (snake_case keys of {@see Cards::defaults()}).
	 * @return array{label: string, category: string, club: bool, tag: string, show_details_link: bool, show_image: bool, heading_level: int}
	 */
	public static function normalize( array $atts ): array {
		$config   = array_merge( self::defaults(), array_intersect_key( $atts, self::defaults() ) );
		$category = is_scalar( $config['category'] ) ? strtolower( trim( (string) $config['category'] ) ) : '';

		return array(
			'label'             => is_scalar( $config['label'] ) ? sanitize_text_field( (string) $config['label'] ) : '',
			'category'          => 1 === preg_match( '/^[a-z0-9_-]{1,100}$/', $category ) ? $category : '',
			'club'              => Validation::bool( $config['club'] ),
			'tag'               => is_scalar( $config['tag'] ) && 1 === preg_match( '/^[a-z0-9_-]{1,100}$/', strtolower( trim( (string) $config['tag'] ) ) ) ? strtolower( trim( (string) $config['tag'] ) ) : '',
			'show_details_link' => Validation::bool( $config['show_details_link'] ),
			'show_image'        => Validation::bool( $config['show_image'] ),
			'heading_level'     => max( 2, min( 5, (int) $config['heading_level'] ) ),
		);
	}

	/**
	 * The next upcoming event that is not cancelled, as a hero card.
	 *
	 * "Upcoming" includes events that are on right now (end date today or later). The output depends on the
	 * date, so page caches should keep it at most until midnight, see {@see Cache}.
	 *
	 * @param array<string, mixed> $atts Configuration.
	 */
	public static function next( array $atts = array() ): string {
		$config = self::normalize( $atts );

		Cache::announce();

		$args                  = EventQuery::args(
			array(
				'scope'          => EventQuery::SCOPE_UPCOMING,
				'category'       => $config['category'],
				'club'           => $config['club'],
				'tag'            => $config['tag'],
				'limit'          => 1,
				'hide_cancelled' => true,
			)
		);
		$args['no_found_rows'] = true;
		$posts                 = ( new \WP_Query( $args ) )->posts;

		if ( array() === $posts || ! $posts[0] instanceof \WP_Post ) {
			return '';
		}

		return self::render( 'event-next', $posts[0], $config );
	}

	/**
	 * One chosen event as a card; nothing for events that are not public.
	 *
	 * @param int                  $event_id Event ID.
	 * @param array<string, mixed> $atts     Configuration.
	 */
	public static function event( int $event_id, array $atts = array() ): string {
		$post = $event_id > 0 ? get_post( $event_id ) : null;

		if ( ! $post instanceof \WP_Post || EventPostType::NAME !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}

		return self::render( 'event-card', $post, array_merge( self::normalize( $atts ), array( 'standalone' => true ) ) );
	}

	/**
	 * Render an event with a template.
	 *
	 * @param string               $template Template name.
	 * @param \WP_Post             $post     Event.
	 * @param array<string, mixed> $config   Card configuration.
	 */
	private static function render( string $template, \WP_Post $post, array $config ): string {
		Assets::enqueue();

		$view = EventView::build( $post, Time::today() );

		$html = Templates::render(
			$template,
			array(
				'view'   => $view,
				'config' => $config,
			)
		);

		/** This filter is documented in src/Frontend/Renderer.php. */
		return (string) apply_filters( 'dinkycal_event_item_html', $html, $view, $config );
	}
}
