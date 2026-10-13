<?php
/**
 * E2E fixture for the frontend list: events relative to today, all titles start with "E2E ".
 * Run: wp eval-file /repo/tests/e2e/seed-frontend.php
 */

$dinkycal_day = static fn ( int $offset ): string => gmdate( 'Y-m-d', strtotime( wp_date( 'Y-m-d' ) . ' ' . ( $offset >= 0 ? '+' : '' ) . $offset . ' days' ) );

$dinkycal_events = array(
	array( 'E2E Konzert A', 1, 1, '20:00', 'Lunaar', 'konzerte', '', false ),
	array( 'E2E Vereinstreff', 2, 2, '', '', 'verein', '', true ),
	array( 'E2E Abgesagt', 3, 3, '19:00', '', 'konzerte', 'cancelled', false ),
	array( 'E2E Festival', 4, 6, '', 'Various Artists', 'konzerte', '', false ),
	array( 'E2E Konzert B', 8, 8, '21:00', '', 'konzerte', '', false ),
	array( 'E2E Konzert C', 9, 9, '', '', 'konzerte', '', false ),
	array( 'E2E Vereinsabend', 10, 10, '18:00', '', 'verein', '', true ),
	array( 'E2E Archiv Alt', -10, -10, '20:00', '', 'konzerte', '', false ),
	array( 'E2E Archiv Älter', -40, -40, '', '', 'konzerte', '', false ),
);

foreach ( $dinkycal_events as $dinkycal_event ) {
	[ $dinkycal_title, $dinkycal_from, $dinkycal_to, $dinkycal_time, $dinkycal_performers, $dinkycal_category, $dinkycal_notice, $dinkycal_club ] = $dinkycal_event;

	$dinkycal_id = wp_insert_post(
		array(
			'post_type'   => 'dinkycal_event',
			'post_status' => 'publish',
			'post_title'  => $dinkycal_title,
		)
	);

	update_post_meta( $dinkycal_id, '_dinkycal_date_from', $dinkycal_day( $dinkycal_from ) );
	update_post_meta( $dinkycal_id, '_dinkycal_date_to', $dinkycal_day( $dinkycal_to ) );
	update_post_meta( $dinkycal_id, '_dinkycal_time_from', $dinkycal_time );

	if ( '' !== $dinkycal_performers ) {
		update_post_meta( $dinkycal_id, '_dinkycal_performers', $dinkycal_performers );
	}

	if ( '' !== $dinkycal_notice ) {
		update_post_meta( $dinkycal_id, '_dinkycal_notice', $dinkycal_notice );
	}

	if ( $dinkycal_club ) {
		update_post_meta( $dinkycal_id, '_dinkycal_club_event', '1' );
	}

	wp_set_object_terms( $dinkycal_id, array( $dinkycal_category ), 'dinkycal_category' );
}

echo count( $dinkycal_events ) . " events seeded\n";

// One event with every field, for the detail page tests (no category, far enough in the future not to disturb the list tests).
$dinkycal_detail = wp_insert_post(
	array(
		'post_type'    => 'dinkycal_event',
		'post_status'  => 'publish',
		'post_title'   => 'E2E Detail',
		'post_content' => '<!-- wp:paragraph --><p>Ambient and more.</p><!-- /wp:paragraph -->',
	)
);

$dinkycal_meta = array(
	'date_from'    => $dinkycal_day( 30 ),
	'date_to'      => $dinkycal_day( 30 ),
	'time_from'    => '19:30',
	'time_to'      => '22:00',
	'location'     => 'E2E Halle',
	'address'      => 'Teststraße 1, 44801 Bochum',
	'performers'   => 'Meesha, Axess & Maxxess',
	'price'        => '€ 33,00 VVK · € 40,00 AK',
	'ticket_label' => 'Tickets',
	'ticket_url'   => 'https://example.org/tickets',
	'links'        => wp_json_encode( array( array( 'label' => 'Organizer', 'url' => 'https://example.org/organizer' ) ) ),
);

foreach ( $dinkycal_meta as $dinkycal_key => $dinkycal_value ) {
	update_post_meta( $dinkycal_detail, '_dinkycal_' . $dinkycal_key, $dinkycal_value );
}

echo "detail event " . $dinkycal_detail . " seeded" . PHP_EOL;
