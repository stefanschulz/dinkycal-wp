<?php
/**
 * Frontend assets: the small neutral stylesheet, loaded only when a list is rendered.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Admin\EventMetabox;
use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues `assets/css/dinkycal.css`; switch it off with `add_filter( 'dinkycal_enqueue_styles', '__return_false' )`.
 */
final class Assets {

	public const STYLE_HANDLE        = 'dinkycal';
	public const SINGLE_STYLE_HANDLE = 'dinkycal-single';
	public const SKIN_HANDLE         = 'dinkycal-skin';
	public const MAP_HANDLE          = 'dinkycal-map';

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
		self::enqueue_skin();
	}

	/**
	 * Enqueue the chosen skin on top of the basic stylesheet (Settings > Appearance; filter `dinkycal_skin`).
	 *
	 * @param bool $single Whether the stylesheet of the detail page is loaded as well.
	 */
	private static function enqueue_skin( bool $single = false ): void {
		/**
		 * Filters the skin: `none` or `schallwende`.
		 *
		 * @param string $skin Skin from the settings.
		 */
		$skin = apply_filters( 'dinkycal_skin', (string) Settings::get( 'skin' ) );

		if ( 'schallwende' !== $skin ) {
			return;
		}

		// The skin comes last so that it wins over the layout of the detail page.
		wp_deregister_style( self::SKIN_HANDLE );
		wp_enqueue_style( self::SKIN_HANDLE, DINKYCAL_URL . 'assets/css/skin-schallwende.css', $single ? array( self::STYLE_HANDLE, self::SINGLE_STYLE_HANDLE ) : array( self::STYLE_HANDLE ), EventMetabox::asset_version( 'assets/css/skin-schallwende.css' ) );
	}

	/**
	 * Enqueue the stylesheet of the detail page (idempotent; follows the same filter).
	 */
	public static function enqueue_single(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented above.
		if ( ! apply_filters( 'dinkycal_enqueue_styles', true ) ) {
			return;
		}

		wp_enqueue_style( self::SINGLE_STYLE_HANDLE, DINKYCAL_URL . 'assets/css/dinkycal-single.css', array( self::STYLE_HANDLE ), EventMetabox::asset_version( 'assets/css/dinkycal-single.css' ) );
		self::enqueue_skin( true );

		if ( 'click' === Settings::get( 'map_mode' ) ) {
			wp_enqueue_script( self::MAP_HANDLE, DINKYCAL_URL . 'assets/js/map.js', array(), EventMetabox::asset_version( 'assets/js/map.js' ), array( 'strategy' => 'defer' ) );
		}
	}
}
