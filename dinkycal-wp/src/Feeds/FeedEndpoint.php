<?php
/**
 * The subscribable iCalendar feed (`/termine/feed.ics`).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Feeds;

use Dinkycal\WP\Frontend\Params;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Rewrite;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Serves published events only (cancelled ones included, with `STATUS:CANCELLED`), with `ETag`/`Last-Modified`
 * and `304 Not Modified`, so calendar apps can poll cheaply.
 */
final class FeedEndpoint {

	public const DEFAULT_LIMIT = 500;
	public const MAX_LIMIT     = 1000;
	public const MAX_AGE       = 900;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 1 );
	}

	/**
	 * Address of the feed (pretty address when permalinks are on, otherwise the query variable).
	 *
	 * @param array<string, string> $args Optional `kategorie`, `verein`, `scope`, `limit`.
	 */
	public static function url( array $args = array() ): string {
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			$url = home_url( '/' . Settings::archive_slug() . '/' . Settings::feed_slug() );
		} else {
			$url = add_query_arg( Rewrite::QUERY_VAR_FEED, 'ics', home_url( '/' ) );
		}

		return array() === $args ? $url : add_query_arg( $args, $url );
	}

	/**
	 * Serve the feed when the request is for it, and end the request.
	 */
	public function maybe_serve(): void {
		if ( 'ics' !== get_query_var( Rewrite::QUERY_VAR_FEED ) ) {
			return;
		}

		$response = $this->response( self::request_headers(), Params::from_request() + array( 'raw' => self::raw_options() ) );

		status_header( $response['status'] );

		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}

		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped by IcalWriter.
		exit;
	}

	/**
	 * Build the response.
	 *
	 * @param array<string, string> $request_headers `If-None-Match` and `If-Modified-Since` (lower-case names), if sent.
	 * @param array<string, mixed>  $params          Parsed list parameters (category, club) plus `raw` => `scope` and `limit`.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	public function response( array $request_headers, array $params ): array {
		$posts = $this->events( $params );
		$body  = IcalWriter::calendar(
			array_map( array( IcalEvent::class, 'data' ), $posts ),
			sprintf(
				/* translators: %s: site name */
				__( '%s – Events', 'dinkycal' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			),
			DINKYCAL_VERSION,
			strtoupper( substr( get_locale(), 0, 2 ) )
		);

		$last_modified = 0;

		foreach ( $posts as $post ) {
			$last_modified = max( $last_modified, (int) strtotime( $post->post_modified_gmt . ' UTC' ) );
		}

		$last_modified = $last_modified > 0 ? $last_modified : time();
		$etag          = '"' . md5( $body ) . '"';
		$headers       = array(
			'Content-Type'        => 'text/calendar; charset=utf-8',
			'Content-Disposition' => 'inline; filename="termine.ics"',
			'ETag'                => $etag,
			'Last-Modified'       => gmdate( 'D, d M Y H:i:s', $last_modified ) . ' GMT',
			'Cache-Control'       => 'public, max-age=' . self::MAX_AGE,
			'X-Robots-Tag'        => 'noindex',
		);

		if ( self::not_modified( $request_headers, $etag, $last_modified ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => $body,
		);
	}

	/**
	 * The events of the feed: published, not password protected, cancelled ones included.
	 *
	 * Default scope: events that ended at most twelve months ago, plus all upcoming ones, so subscribers keep
	 * recent past events. `scope=upcoming|past|all` narrows or widens that.
	 *
	 * @param array<string, mixed> $params Parsed list parameters plus `raw`.
	 * @return \WP_Post[]
	 */
	public function events( array $params ): array {
		$raw   = is_array( $params['raw'] ?? null ) ? $params['raw'] : array();
		$scope = isset( $raw['scope'] ) && is_string( $raw['scope'] ) ? $raw['scope'] : '';
		$limit = isset( $raw['limit'] ) ? absint( $raw['limit'] ) : self::DEFAULT_LIMIT;
		$limit = $limit > 0 ? min( self::MAX_LIMIT, $limit ) : self::DEFAULT_LIMIT;

		$query = array(
			'scope'    => EventQuery::SCOPE_ALL,
			'category' => (string) ( $params['category'] ?? '' ),
			'club'     => ! empty( $params['club'] ),
		);

		if ( in_array( $scope, array( 'upcoming', 'past' ), true ) ) {
			$query['scope'] = 'upcoming' === $scope ? EventQuery::SCOPE_UPCOMING : EventQuery::SCOPE_PAST;
		} elseif ( 'all' !== $scope ) {
			$query['from'] = gmdate( 'Y-m-d', (int) strtotime( Time::today() . ' -12 months' ) );
		}

		$args                   = EventQuery::args( $query );
		$args['posts_per_page'] = $limit;
		$args['no_found_rows']  = true;
		$args['has_password']   = false;
		$args['orderby']        = array(
			'dinkycal_date_from' => 'ASC',
			'dinkycal_time_from' => 'ASC',
			'title'              => 'ASC',
		);

		if ( EventQuery::SCOPE_PAST === $query['scope'] ) {
			$args['orderby']['dinkycal_date_from'] = 'DESC';
			$args['orderby']['dinkycal_time_from'] = 'DESC';
		}

		return array_values( array_filter( ( new \WP_Query( $args ) )->posts, static fn ( $post ) => $post instanceof \WP_Post && EventPostType::NAME === $post->post_type ) );
	}

	/**
	 * Whether the client already has the current version (`If-None-Match`, else `If-Modified-Since`).
	 *
	 * @param array<string, string> $request_headers Request headers (lower-case names).
	 * @param string                $etag            Current entity tag.
	 * @param int                   $last_modified   Current modification time.
	 */
	public static function not_modified( array $request_headers, string $etag, int $last_modified ): bool {
		$none_match = trim( $request_headers['if-none-match'] ?? '' );

		if ( '' !== $none_match ) {
			foreach ( explode( ',', $none_match ) as $candidate ) {
				$candidate = trim( preg_replace( '#^W/#', '', trim( $candidate ) ) ?? '' );

				if ( '*' === $candidate || $candidate === $etag ) {
					return true;
				}
			}

			return false;
		}

		$since = trim( $request_headers['if-modified-since'] ?? '' );

		if ( '' === $since ) {
			return false;
		}

		$since_time = strtotime( $since );

		return false !== $since_time && $since_time >= $last_modified;
	}

	/**
	 * Conditional request headers of the current request.
	 *
	 * @return array<string, string>
	 */
	private static function request_headers(): array {
		$headers = array();

		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) {
			$headers['if-none-match'] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) );
		}

		if ( isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) {
			$headers['if-modified-since'] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) );
		}

		return $headers;
	}

	/**
	 * `scope` and `limit` of the request.
	 *
	 * @return array<string, string>
	 */
	private static function raw_options(): array {
		// Public, read-only options of a feed URL: no nonce needed, both values are validated in events().
		return array(
			'scope' => isset( $_GET['scope'] ) && is_string( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'limit' => isset( $_GET['limit'] ) && is_string( $_GET['limit'] ) ? sanitize_text_field( wp_unslash( $_GET['limit'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}
}
