<?php
/**
 * Public template functions for themes.
 *
 * @package Dinkycal\WP
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'dinkycal_breadcrumb_items' ) ) {
	/**
	 * Breadcrumb trail of an event: Home > Events > event title. The theme decides how to print it.
	 *
	 * @param int|null $post_id Event ID; the current post when null.
	 * @return list<array{label: string, url: string}> The last item (the event) has an empty URL.
	 */
	function dinkycal_breadcrumb_items( ?int $post_id = null ): array {
		$post = get_post( $post_id ?? 0 );

		$items = array(
			array(
				'label' => __( 'Home', 'dinkycal' ),
				'url'   => home_url( '/' ),
			),
		);

		$object = get_post_type_object( 'dinkycal_event' );

		$items[] = array(
			'label' => null !== $object ? $object->labels->name : __( 'Events', 'dinkycal' ),
			'url'   => \Dinkycal\WP\Frontend\Renderer::archive_url(),
		);

		if ( null !== $post && 'dinkycal_event' === $post->post_type ) {
			$items[] = array(
				'label' => get_the_title( $post ),
				'url'   => '',
			);
		}

		/**
		 * Filters the breadcrumb items of an event.
		 *
		 * @param array<int, array{label: string, url: string}> $items   Breadcrumb items.
		 * @param \WP_Post|null                                 $post    Event.
		 */
		$filtered = apply_filters( 'dinkycal_breadcrumb_items', $items, $post );

		return is_array( $filtered ) ? array_values( $filtered ) : $items;
	}
}
