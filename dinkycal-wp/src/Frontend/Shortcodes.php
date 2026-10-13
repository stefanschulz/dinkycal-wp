<?php
/**
 * Shortcodes `[dinkycal_events]`, `[dinkycal_event]` and `[dinkycal_next_event]`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Classic-editor counterparts of the blocks.
 */
final class Shortcodes {

	/**
	 * `[dinkycal_events]` attribute → configuration key.
	 */
	private const LIST_MAP = array(
		'scope'      => 'scope',
		'category'   => 'category',
		'club'       => 'club',
		'tag'        => 'tag',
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
	 * `[dinkycal_event]` and `[dinkycal_next_event]` attribute → card configuration key.
	 */
	private const CARD_MAP = array(
		'label'      => 'label',
		'category'   => 'category',
		'club'       => 'club',
		'tag'        => 'tag',
		'performers' => 'show_performers',
		'details'    => 'show_details_link',
		'image'      => 'show_image',
		'heading'    => 'heading_level',
	);

	/**
	 * Register the shortcodes.
	 */
	public function register(): void {
		add_shortcode( 'dinkycal_events', array( $this, 'render' ) );
		add_shortcode( 'dinkycal_event', array( $this, 'render_event' ) );
		add_shortcode( 'dinkycal_next_event', array( $this, 'render_next_event' ) );
	}

	/**
	 * `[dinkycal_events category="verein" limit="6" scope="upcoming" club="1" details="1"]`.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function render( array|string $atts = array() ): string {
		return Renderer::events( self::map( $atts, self::LIST_MAP ) );
	}

	/**
	 * `[dinkycal_event id="12"]`: one event as a card.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function render_event( array|string $atts = array() ): string {
		$atts = is_array( $atts ) ? $atts : array();

		return Cards::event( isset( $atts['id'] ) ? absint( $atts['id'] ) : 0, self::map( $atts, self::CARD_MAP ) );
	}

	/**
	 * `[dinkycal_next_event label="Next concert" category="konzerte"]`: the next upcoming event as a hero card.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function render_next_event( array|string $atts = array() ): string {
		return Cards::next( self::map( $atts, self::CARD_MAP ) );
	}

	/**
	 * Translate shortcode attributes into configuration keys.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @param array<string, string>        $map  Attribute → key.
	 * @return array<string, string>
	 */
	private static function map( array|string $atts, array $map ): array {
		$atts   = is_array( $atts ) ? $atts : array();
		$config = array();

		foreach ( $map as $attribute => $key ) {
			if ( isset( $atts[ $attribute ] ) ) {
				$config[ $key ] = $atts[ $attribute ];
			}
		}

		return $config;
	}
}
