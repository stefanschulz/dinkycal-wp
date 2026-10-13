<?php
/**
 * Shortcode `[dinkycal_events]`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * `[dinkycal_events category="verein" limit="6" scope="upcoming" club="1" details="1" ...]`.
 */
final class Shortcodes {

	/**
	 * Shortcode attribute → configuration key.
	 */
	private const MAP = array(
		'scope'      => 'scope',
		'category'   => 'category',
		'club'       => 'club',
		'limit'      => 'limit',
		'filter'     => 'show_filter',
		'search'     => 'show_search',
		'pagination' => 'show_pagination',
		'month'      => 'group_by_month',
		'details'    => 'show_details_link',
		'image'      => 'show_image',
		'performers' => 'show_performers',
		'layout'     => 'layout',
	);

	/**
	 * Register the shortcode.
	 */
	public function register(): void {
		add_shortcode( 'dinkycal_events', array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function render( array|string $atts = array() ): string {
		$atts   = is_array( $atts ) ? $atts : array();
		$config = array();

		foreach ( self::MAP as $attribute => $key ) {
			if ( isset( $atts[ $attribute ] ) ) {
				$config[ $key ] = $atts[ $attribute ];
			}
		}

		return Renderer::events( $config );
	}
}
