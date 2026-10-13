<?php
/**
 * Cache hints for output that depends on the current date.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * "Next event" changes at midnight (site time zone). The plugin keeps no transients of its own; page caches
 * and CDNs get the information they need: the filter `dinkycal_cache_ttl` and the action
 * `dinkycal_date_dependent_output`.
 */
final class Cache {

	public const MIN_TTL = 60;

	/**
	 * Seconds until the next midnight in the site's time zone, at least a minute (so a cache never gets 0).
	 *
	 * @param \DateTimeImmutable|null $now Time to measure from; now when null.
	 */
	public static function ttl( ?\DateTimeImmutable $now = null ): int {
		$now      = $now ?? new \DateTimeImmutable( 'now', wp_timezone() );
		$midnight = $now->setTime( 0, 0 )->modify( '+1 day' );
		$seconds  = max( self::MIN_TTL, $midnight->getTimestamp() - $now->getTimestamp() );

		/**
		 * Filters how long output that depends on the current date may be cached, in seconds.
		 *
		 * @param int $seconds Seconds until midnight (site time zone).
		 */
		$filtered = apply_filters( 'dinkycal_cache_ttl', $seconds );

		return is_numeric( $filtered ) ? max( 1, (int) $filtered ) : $seconds;
	}

	/**
	 * Tell cache integrations that the page contains date-dependent output.
	 */
	public static function announce(): void {
		/**
		 * Fires when output that depends on the current date is rendered.
		 *
		 * @param int $ttl Seconds the page may be cached (see {@see Cache::ttl()}).
		 */
		do_action( 'dinkycal_date_dependent_output', self::ttl() );
	}
}
