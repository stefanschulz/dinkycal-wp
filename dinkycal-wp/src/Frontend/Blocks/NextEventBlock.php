<?php
/**
 * Block `dinkycal/next-event`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend\Blocks;

use Dinkycal\WP\Frontend\Cards;

defined( 'ABSPATH' ) || exit;

/**
 * The next upcoming event as a hero card; renders nothing when there is none.
 */
final class NextEventBlock {

	/**
	 * Block attribute → card configuration key.
	 */
	private const MAP = array(
		'label'           => 'label',
		'category'        => 'category',
		'clubOnly'        => 'club',
		'tag'             => 'tag',
		'showPerformers'  => 'show_performers',
		'showDetailsLink' => 'show_details_link',
		'headingLevel'    => 'heading_level',
	);

	/**
	 * Register the block type from `blocks/next-event/block.json`.
	 */
	public function register(): void {
		register_block_type( DINKYCAL_DIR . 'blocks/next-event' );
	}

	/**
	 * Render the block (without wrapper; an empty string when there is no event).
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

		return Cards::next( $config );
	}
}
