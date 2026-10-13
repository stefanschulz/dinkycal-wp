<?php
/**
 * Event meta field names.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * The binding list of event meta fields (see specification 02).
 */
final class Fields {

	public const PREFIX = '_dinkycal_';

	public const MAX_LINKS = 8;

	/**
	 * All meta fields without prefix.
	 */
	public const ALL = array(
		'date_from',
		'date_to',
		'time_from',
		'time_to',
		'venue_id',
		'location',
		'address',
		'performers',
		'price',
		'price_amount',
		'ticket_label',
		'ticket_url',
		'links',
		'club_event',
		'notice',
		'notice_text',
		'tour',
		'source_id',
	);

	/**
	 * Fields that are always stored for an event (even when empty), so list queries can join on them.
	 */
	public const ALWAYS_STORED = array( 'date_from', 'date_to', 'time_from' );

	/**
	 * Full meta key for a field.
	 *
	 * @param string $field Field name without prefix.
	 */
	public static function key( string $field ): string {
		return self::PREFIX . $field;
	}
}
