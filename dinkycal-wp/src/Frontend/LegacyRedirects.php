<?php
/**
 * Optional redirects from the addresses of the old website (setting "Redirect old addresses").
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * `/news/Termine.html` → list, `/news/Termine<year>.html` → archive of that year, `/atom/Termine.xml` → feed.
 * Only runs when WordPress would answer "not found" anyway and the setting is on.
 */
final class LegacyRedirects {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
	}

	/**
	 * Redirect a known old address.
	 */
	public function maybe_redirect(): void {
		if ( ! is_404() || ! (bool) Settings::get( 'legacy_redirects' ) ) {
			return;
		}

		global $wp;

		$target = self::target( isset( $wp->request ) ? (string) $wp->request : '' );

		if ( '' !== $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}

	/**
	 * New address for an old path (without leading slash), or an empty string.
	 *
	 * @param string $path Request path.
	 */
	public static function target( string $path ): string {
		$path    = strtolower( trim( $path, '/' ) );
		$archive = home_url( '/' . Settings::archive_slug() . '/' );

		if ( 'news/termine.html' === $path ) {
			return $archive;
		}

		if ( 1 === preg_match( '#^news/termine(\d{4})\.html$#', $path, $match ) ) {
			return add_query_arg(
				array(
					'ansicht' => 'archiv',
					'von'     => $match[1] . '-01-01',
					'bis'     => $match[1] . '-12-31',
				),
				$archive
			);
		}

		if ( 'atom/termine.xml' === $path ) {
			return home_url( '/' . Settings::archive_slug() . '/feed/atom/' );
		}

		return '';
	}
}
