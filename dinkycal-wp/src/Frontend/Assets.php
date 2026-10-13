<?php
/**
 * Frontend assets: the small neutral stylesheet, loaded only when a list is rendered.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Admin\EventMetabox;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues `assets/css/dinkycal.css`; switch it off with `add_filter( 'dinkycal_enqueue_styles', '__return_false' )`.
 */
final class Assets {

	public const STYLE_HANDLE = 'dinkycal';

	/**
	 * Enqueue the stylesheet (idempotent).
	 */
	public static function enqueue(): void {
		/**
		 * Filters whether the plugin's basic stylesheet is loaded.
		 *
		 * @param bool $enqueue Whether to enqueue the stylesheet.
		 */
		if ( ! apply_filters( 'dinkycal_enqueue_styles', true ) ) {
			return;
		}

		wp_enqueue_style( self::STYLE_HANDLE, DINKYCAL_URL . 'assets/css/dinkycal.css', array(), EventMetabox::asset_version( 'assets/css/dinkycal.css' ) );
	}
}
