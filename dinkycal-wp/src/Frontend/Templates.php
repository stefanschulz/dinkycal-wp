<?php
/**
 * Template loading with theme overrides (`<theme>/dinkycal/<name>.php`).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Locates and renders the plugin templates.
 */
final class Templates {

	public const THEME_DIR = 'dinkycal';

	/**
	 * Path of a template: theme override first, then the plugin's own.
	 *
	 * @param string $name Template name without `.php`, e.g. `event-item`.
	 */
	public static function locate( string $name ): string {
		$name  = preg_replace( '/[^a-z0-9_-]/i', '', $name ) ?? '';
		$theme = locate_template( array( self::THEME_DIR . '/' . $name . '.php' ) );
		$path  = '' !== $theme ? $theme : DINKYCAL_DIR . 'templates/' . $name . '.php';

		/**
		 * Filters the path of a plugin template.
		 *
		 * @param string $path Template path.
		 * @param string $name Template name.
		 */
		$filtered = apply_filters( 'dinkycal_template_path', $path, $name );

		return is_string( $filtered ) ? $filtered : $path;
	}

	/**
	 * Render a template and return its output. The data is available as `$context`.
	 *
	 * @param string               $name    Template name.
	 * @param array<string, mixed> $context Template data.
	 */
	public static function render( string $name, array $context = array() ): string {
		$path = self::locate( $name );

		if ( ! is_file( $path ) ) {
			return '';
		}

		ob_start();
		( static function ( string $dinkycal_template, array $context ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $context is read by the included template.
			include $dinkycal_template;
		} )( $path, $context );

		return (string) ob_get_clean();
	}
}
