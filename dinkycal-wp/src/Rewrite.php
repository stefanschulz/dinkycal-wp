<?php
/**
 * Rewrite rules of the calendar endpoints: `/termine/feed.ics` and `/termine/<slug>/ics/`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the rules and query variables. Rules are flushed on activation only (and when the slugs change),
 * never on every request.
 */
final class Rewrite {

	public const QUERY_VAR_FEED = 'dinkycal_feed';
	public const QUERY_VAR_ICS  = 'dinkycal_ics';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( self::class, 'add_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
	}

	/**
	 * Add the rules (also called by the activator right before flushing).
	 */
	public static function add_rules(): void {
		$archive = preg_quote( Settings::archive_slug(), '#' );
		$feed    = preg_quote( Settings::feed_slug(), '#' );

		add_rewrite_rule( '^' . $archive . '/' . $feed . '/?$', 'index.php?' . self::QUERY_VAR_FEED . '=ics', 'top' );
		add_rewrite_rule( '^' . $archive . '/([^/]+)/ics/?$', 'index.php?dinkycal_event=$matches[1]&' . self::QUERY_VAR_ICS . '=1', 'top' );
	}

	/**
	 * Allow the query variables.
	 *
	 * @param string[] $vars Query variables.
	 * @return string[]
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR_FEED;
		$vars[] = self::QUERY_VAR_ICS;

		return $vars;
	}
}
