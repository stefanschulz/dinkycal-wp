<?php
/**
 * Block `dinkycal/events`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend\Blocks;

use Dinkycal\WP\Frontend\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered event list block (no JavaScript build; see `blocks/events/edit.js` for the editor UI).
 */
final class EventsBlock {

	/**
	 * Block attribute → configuration key of the renderer.
	 */
	private const MAP = array(
		'scope'           => 'scope',
		'category'        => 'category',
		'clubOnly'        => 'club',
		'tag'             => 'tag',
		'limit'           => 'limit',
		'showFilter'      => 'show_filter',
		'showSearch'      => 'show_search',
		'showPagination'  => 'show_pagination',
		'groupByMonth'    => 'group_by_month',
		'showDetailsLink' => 'show_details_link',
		'showImage'       => 'show_image',
		'showPerformers'  => 'show_performers',
		'layout'          => 'layout',
		'archive'         => 'archive',
	);

	/**
	 * Register the block type from `blocks/events/block.json`.
	 */
	public function register(): void {
		register_block_type( DINKYCAL_DIR . 'blocks/events' );
	}

	/**
	 * Render the block.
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

		return Renderer::events( $config );
	}
}
