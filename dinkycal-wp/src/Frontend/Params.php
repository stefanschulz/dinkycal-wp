<?php
/**
 * URL parameters of the event list (specification 04, section 2).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Frontend;

use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Parses, validates and rebuilds the public list parameters. Pure logic (no WordPress calls), so it is
 * unit-testable. Invalid or oversized values are ignored, never reported as errors.
 */
final class Params {

	/**
	 * Names of the public URL parameters.
	 */
	public const KEYS = array( 'ansicht', 'kategorie', 'schlagwort', 'verein', 'q', 'von', 'bis', 'seite' );

	public const MAX_SEARCH_LENGTH = 100;
	public const MAX_PAGE          = 1000;

	/**
	 * Parse raw (already unslashed) request values.
	 *
	 * @param array<string, mixed> $raw Request values, keyed by URL parameter name.
	 * @return array{scope: string, category: string, tag: string, club: bool, search: string, from: string, to: string, paged: int}
	 */
	public static function parse( array $raw ): array {
		$value = static fn ( string $key ): string => isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';

		$slug     = static fn ( string $key ): string => 1 === preg_match( '/^[a-z0-9_-]{1,100}$/', strtolower( $value( $key ) ) ) ? strtolower( $value( $key ) ) : '';
		$category = $slug( 'kategorie' );
		// Not `tag`: that name belongs to WordPress' own post tags.
		$tag = $slug( 'schlagwort' );

		$search = trim( (string) preg_replace( '/\s+/u', ' ', preg_replace( '/<[^>]*>/', '', $value( 'q' ) ) ) );
		$search = mb_substr( $search, 0, self::MAX_SEARCH_LENGTH );

		$from = $value( 'von' );
		$to   = $value( 'bis' );
		$page = $value( 'seite' );

		return array(
			'scope'    => 'archiv' === $value( 'ansicht' ) ? 'past' : ( 'kommend' === $value( 'ansicht' ) ? 'upcoming' : '' ),
			'category' => $category,
			'tag'      => $tag,
			'club'     => '1' === $value( 'verein' ),
			'search'   => $search,
			'from'     => Time::is_valid_date( $from ) ? $from : '',
			'to'       => Time::is_valid_date( $to ) ? $to : '',
			'paged'    => 1 === preg_match( '/^\d{1,4}$/', $page ) ? max( 1, min( self::MAX_PAGE, (int) $page ) ) : 1,
		);
	}

	/**
	 * Parameters of the current request.
	 *
	 * @return array{scope: string, category: string, tag: string, club: bool, search: string, from: string, to: string, paged: int}
	 */
	public static function from_request(): array {
		// Public, read-only list filters: no nonce needed. Every value is validated in parse().
		$raw = array();

		foreach ( self::KEYS as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$raw[ $key ] = wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		return self::parse( $raw );
	}

	/**
	 * URL query arguments for a parameter set; defaults are left out.
	 *
	 * @param array{scope: string, category: string, tag: string, club: bool, search: string, from: string, to: string, paged: int} $params        Parsed parameters.
	 * @param string                                                                                                  $default_scope Scope that needs no parameter (`upcoming` or `past`).
	 * @return array<string, string>
	 */
	public static function to_query( array $params, string $default_scope = 'upcoming' ): array {
		$query = array();

		if ( '' !== $params['scope'] && $params['scope'] !== $default_scope ) {
			$query['ansicht'] = 'past' === $params['scope'] ? 'archiv' : 'kommend';
		}

		if ( '' !== $params['category'] ) {
			$query['kategorie'] = $params['category'];
		}

		if ( '' !== $params['tag'] ) {
			$query['schlagwort'] = $params['tag'];
		}

		if ( $params['club'] ) {
			$query['verein'] = '1';
		}

		if ( '' !== $params['search'] ) {
			$query['q'] = $params['search'];
		}

		if ( '' !== $params['from'] ) {
			$query['von'] = $params['from'];
		}

		if ( '' !== $params['to'] ) {
			$query['bis'] = $params['to'];
		}

		if ( $params['paged'] > 1 ) {
			$query['seite'] = (string) $params['paged'];
		}

		return $query;
	}

	/**
	 * Whether a filter besides the scope is active (shows the "reset" link).
	 *
	 * @param array{scope: string, category: string, tag: string, club: bool, search: string, from: string, to: string, paged: int} $params Parsed parameters.
	 */
	public static function has_filters( array $params ): bool {
		return '' !== $params['category'] || '' !== $params['tag'] || $params['club'] || '' !== $params['search'] || '' !== $params['from'] || '' !== $params['to'];
	}

	/**
	 * Whether the parameters ask for a result that must not be indexed (search or date range).
	 *
	 * @param array{scope: string, category: string, tag: string, club: bool, search: string, from: string, to: string, paged: int} $params Parsed parameters.
	 */
	public static function is_noindex( array $params ): bool {
		return '' !== $params['search'] || '' !== $params['from'] || '' !== $params['to'];
	}
}
