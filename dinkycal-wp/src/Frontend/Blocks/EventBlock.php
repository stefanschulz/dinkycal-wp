<?php
/**
 * Block `dinkycal/event`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend\Blocks;

use Dinkycal\WP\Frontend\Cards;

defined( 'ABSPATH' ) || exit;

/**
 * One chosen event as a compact card; renders nothing when the event is gone or not public.
 */
final class EventBlock {

	/**
	 * Block attribute → card configuration key.
	 */
	private const MAP = array(
		'showPerformers'  => 'show_performers',
		'showDetailsLink' => 'show_details_link',
		'showImage'       => 'show_image',
		'headingLevel'    => 'heading_level',
	);

	/**
	 * Register the block type from `blocks/event/block.json`.
	 */
	public function register(): void {
		register_block_type( DINKYCAL_DIR . 'blocks/event' );
	}

	/**
	 * Render the block (without wrapper; an empty string when there is nothing to show).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render( array $attributes ): string {
		$config = array();

		foreach ( self::MAP as $attribute => $key ) {
			if ( array_key_exists( $attribute, $attributes ) ) {
				$config[ $key ] = $attributes[ $attribute ];
			}
		}

		return Cards::event( isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0, $config );
	}
}
