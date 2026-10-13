<?php
/**
 * Event meta: registration, reading and writing.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Meta;

use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Single access point for the `_dinkycal_*` post meta of events.
 */
final class EventMeta {

	/**
	 * Register all meta fields (REST-visible, sanitized, capability-checked).
	 */
	public function register(): void {
		foreach ( Fields::ALL as $field ) {
			register_post_meta(
				EventPostType::NAME,
				Fields::key( $field ),
				array(
					'type'              => $this->type_of( $field ),
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static fn ( $value ) => Validation::sanitize_single( $field, $value ),
					'auth_callback'     => static fn ( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
				)
			);
		}
	}

	/**
	 * Read all fields of an event with typed defaults.
	 *
	 * @param int $post_id Event ID.
	 * @return array{date_from: string, date_to: string, time_from: string, time_to: string, venue_id: int, location: string, address: string, performers: string, price: string, price_amount: string, ticket_label: string, ticket_url: string, links: list<array{label: string, url: string}>, club_event: bool, notice: string, notice_text: string, tour: string, source_id: string}
	 */
	public static function get( int $post_id ): array {
		$all = get_post_meta( $post_id );
		$raw = static function ( string $field ) use ( $all ): string {
			$key = Fields::key( $field );

			return isset( $all[ $key ][0] ) && is_scalar( $all[ $key ][0] ) ? (string) $all[ $key ][0] : '';
		};

		$date_from = $raw( 'date_from' );
		$date_to   = $raw( 'date_to' );
		$dropped   = false;

		return array(
			'date_from'    => $date_from,
			'date_to'      => '' !== $date_to ? $date_to : $date_from,
			'time_from'    => $raw( 'time_from' ),
			'time_to'      => $raw( 'time_to' ),
			'venue_id'     => absint( $raw( 'venue_id' ) ),
			'location'     => $raw( 'location' ),
			'address'      => $raw( 'address' ),
			'performers'   => $raw( 'performers' ),
			'price'        => $raw( 'price' ),
			'price_amount' => $raw( 'price_amount' ),
			'ticket_label' => $raw( 'ticket_label' ),
			'ticket_url'   => $raw( 'ticket_url' ),
			'links'        => Validation::links( Validation::decode_links( $raw( 'links' ) ), $dropped ),
			'club_event'   => '1' === $raw( 'club_event' ),
			'notice'       => $raw( 'notice' ),
			'notice_text'  => $raw( 'notice_text' ),
			'tour'         => $raw( 'tour' ),
			'source_id'    => $raw( 'source_id' ),
		);
	}

	/**
	 * Write validated values. Empty values are deleted (except the always-stored fields).
	 *
	 * @param int                  $post_id Event ID.
	 * @param array<string, mixed> $values  Values from {@see Validation::validate()}.
	 */
	public static function save( int $post_id, array $values ): void {
		foreach ( $values as $field => $value ) {
			if ( ! in_array( $field, Fields::ALL, true ) ) {
				continue;
			}

			$key = Fields::key( $field );

			if ( 'links' === $field ) {
				$value = is_array( $value ) ? Validation::encode_links( $value ) : $value;
			} elseif ( 'club_event' === $field ) {
				$value = $value ? '1' : '';
			}

			$empty = '' === $value || 0 === $value || false === $value || null === $value;

			if ( $empty && ! in_array( $field, Fields::ALWAYS_STORED, true ) ) {
				delete_post_meta( $post_id, $key );
				continue;
			}

			update_post_meta( $post_id, $key, is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/**
	 * REST/schema type of a field.
	 *
	 * @param string $field Field name.
	 */
	private function type_of( string $field ): string {
		return match ( $field ) {
			'venue_id'   => 'integer',
			'club_event' => 'boolean',
			default      => 'string',
		};
	}
}
