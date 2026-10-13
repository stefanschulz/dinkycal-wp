<?php
/**
 * Dev helper: demo events and demo pages with every block and the usual shortcode variants (idempotent).
 *
 * Run: docker compose -f .docker/docker-compose.yml run --rm -T wpcli wp eval-file /repo/.docker/seed-demo.php
 *
 * - imports the schallwende sample data (15 events) once,
 * - creates "Demo ..." events relative to today (next days, running, cancelled, sold out, postponed, past, with image),
 * - creates the pages "Demo: ..." (slug demo-*) and prints their addresses.
 * Re-running replaces the "Demo" events and pages; the sample data stays untouched (the import never overwrites).
 */

use Dinkycal\WP\Transfer\Service;

$dinkycal_day = static fn ( int $offset ): string => gmdate( 'Y-m-d', strtotime( wp_date( 'Y-m-d' ) . ' ' . ( $offset >= 0 ? '+' : '' ) . $offset . ' days' ) );

// 1. Sample data.
Service::import( DINKYCAL_DIR . 'samples/beispieldaten-schallwende.json', false );

// 2. Remove earlier demo content.
foreach ( array( 'dinkycal_event', 'dinkycal_venue', 'page' ) as $dinkycal_type ) {
	$dinkycal_old = get_posts(
		array(
			'post_type'      => $dinkycal_type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			's'              => 'Demo',
		)
	);

	foreach ( $dinkycal_old as $dinkycal_old_id ) {
		if ( str_starts_with( get_the_title( $dinkycal_old_id ), 'Demo' ) ) {
			wp_delete_post( $dinkycal_old_id, true );
		}
	}
}

// 3. A venue and a placeholder image.
$dinkycal_venue = wp_insert_post(
	array(
		'post_type'   => 'dinkycal_venue',
		'post_status' => 'publish',
		'post_title'  => 'Demo Kulturhaus',
	)
);
update_post_meta( $dinkycal_venue, '_dinkycal_address', 'Musterstraße 12, 44787 Bochum' );

$dinkycal_image = 0;

if ( function_exists( 'imagecreatetruecolor' ) ) {
	$dinkycal_canvas = imagecreatetruecolor( 1200, 675 );
	imagefilledrectangle( $dinkycal_canvas, 0, 0, 1200, 675, (int) imagecolorallocate( $dinkycal_canvas, 11, 58, 82 ) );
	imagefilledellipse( $dinkycal_canvas, 600, 337, 420, 420, (int) imagecolorallocate( $dinkycal_canvas, 37, 166, 205 ) );
	$dinkycal_file = wp_tempnam( 'demo.png' );
	imagepng( $dinkycal_canvas, $dinkycal_file );

	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$dinkycal_sideload = media_handle_sideload(
		array(
			'name'     => 'demo-event.png',
			'tmp_name' => $dinkycal_file,
		),
		0,
		'Demo image'
	);
	$dinkycal_image    = is_wp_error( $dinkycal_sideload ) ? 0 : (int) $dinkycal_sideload;
}

// 4. Demo events: title, from, to, time from, time to, performers, category, notice, club, with venue, with image, price/ticket.
$dinkycal_events = array(
	array( 'Demo Heute Abend', 0, 0, '20:00', '22:30', 'Demo Trio', 'konzerte', '', false, true, true, true ),
	array( 'Demo Morgen ohne Uhrzeit', 1, 1, '', '', '', 'konzerte', '', false, false, false, false ),
	array( 'Demo Vereinstreffen', 3, 3, '18:00', '', 'Mitglieder', 'verein', '', true, true, false, false ),
	array( 'Demo Abgesagtes Konzert', 4, 4, '19:30', '', 'Absagenband', 'konzerte', 'cancelled', false, true, true, false ),
	array( 'Demo Ausverkauftes Konzert', 5, 5, '20:00', '', 'Ausverkauft Quartett', 'konzerte', 'soldout', false, true, true, true ),
	array( 'Demo Verschobenes Konzert', 6, 6, '20:00', '', 'Verschoben Duo', 'konzerte', 'postponed', false, false, false, false ),
	array( 'Demo Programmänderung', 7, 7, '19:00', '21:00', 'Wechsel Ensemble', 'konzerte', 'changed', false, true, false, true ),
	array( 'Demo Festival über mehrere Tage', 9, 11, '', '', 'Verschiedene Künstler', 'musikfestival', '', false, true, true, true ),
	array( 'Demo Läuft gerade (mehrtägig)', -1, 2, '', '', 'Residency', 'konzerte', '', false, false, false, false ),
	array( 'Demo Über Mitternacht', 12, 13, '22:00', '02:00', 'Nachtschicht', 'party', '', false, true, false, false ),
	array( 'Demo Vereinsabend mit sehr langem Titel zur Prüfung des Umbruchs auf schmalen Bildschirmen', 14, 14, '19:00', '', 'Dirk Scussel, Stefan Erbe, Michael Brückner, Hans-Dieter Schmidt, Volker Lankow, Oliver Schupp', 'verein', '', true, true, false, false ),
	array( 'Demo Archiv letzte Woche', -7, -7, '20:00', '', 'Archiv Band', 'konzerte', '', false, true, true, false ),
	array( 'Demo Archiv letzter Monat', -35, -35, '', '', '', 'konzerte', '', false, false, false, false ),
	array( 'Demo Entwurf ohne Veröffentlichung', 20, 20, '20:00', '', '', 'konzerte', '', false, false, false, false ),
);

$dinkycal_ids = array();

foreach ( $dinkycal_events as $dinkycal_event ) {
	[ $dinkycal_title, $dinkycal_from, $dinkycal_to, $dinkycal_time, $dinkycal_end, $dinkycal_performers, $dinkycal_category, $dinkycal_notice, $dinkycal_club, $dinkycal_with_venue, $dinkycal_with_image, $dinkycal_with_price ] = $dinkycal_event;

	$dinkycal_id = wp_insert_post(
		array(
			'post_type'    => 'dinkycal_event',
			'post_status'  => str_contains( $dinkycal_title, 'Entwurf' ) ? 'draft' : 'publish',
			'post_title'   => $dinkycal_title,
			'post_content' => '<!-- wp:paragraph --><p>Beschreibung für ' . esc_html( $dinkycal_title ) . '. Ein Absatz Fließtext mit <strong>Hervorhebung</strong>.</p><!-- /wp:paragraph -->',
		)
	);

	$dinkycal_meta = array(
		'date_from' => $dinkycal_day( $dinkycal_from ),
		'date_to'   => $dinkycal_day( $dinkycal_to ),
		'time_from' => $dinkycal_time,
	);

	if ( '' !== $dinkycal_end ) {
		$dinkycal_meta['time_to'] = $dinkycal_end;
	}

	if ( '' !== $dinkycal_performers ) {
		$dinkycal_meta['performers'] = $dinkycal_performers;
	}

	if ( '' !== $dinkycal_notice ) {
		$dinkycal_meta['notice'] = $dinkycal_notice;
	}

	if ( $dinkycal_with_venue ) {
		$dinkycal_meta['venue_id'] = (string) $dinkycal_venue;
	} else {
		$dinkycal_meta['location'] = 'Demo Freitext-Ort';
		$dinkycal_meta['address']  = 'Beispielweg 3, 50667 Köln';
	}

	if ( $dinkycal_with_price ) {
		$dinkycal_meta['price']        = '€ 15,00 VVK · € 18,00 AK';
		$dinkycal_meta['ticket_label'] = 'Tickets';
		$dinkycal_meta['ticket_url']   = 'https://example.org/tickets';
		$dinkycal_meta['links']        = wp_json_encode( array( array( 'label' => 'Veranstalter', 'url' => 'https://example.org/veranstalter' ) ) );
	}

	foreach ( $dinkycal_meta as $dinkycal_key => $dinkycal_value ) {
		update_post_meta( $dinkycal_id, '_dinkycal_' . $dinkycal_key, $dinkycal_value );
	}

	wp_set_object_terms( $dinkycal_id, array( $dinkycal_category ), 'dinkycal_category' );

	if ( $dinkycal_club ) {
		\Dinkycal\WP\Tags::set_club( $dinkycal_id, true );
	}

	// A few extra tags to show several pills and the tag filter.
	if ( str_contains( $dinkycal_title, 'Festival' ) ) {
		wp_set_object_terms( $dinkycal_id, array( 'Open air', 'Familie' ), 'dinkycal_tag', true );
	}

	if ( str_contains( $dinkycal_title, 'Heute Abend' ) ) {
		wp_set_object_terms( $dinkycal_id, array( 'Open air' ), 'dinkycal_tag', true );
	}

	if ( $dinkycal_with_image && $dinkycal_image > 0 ) {
		set_post_thumbnail( $dinkycal_id, $dinkycal_image );
	}

	$dinkycal_ids[ $dinkycal_title ] = $dinkycal_id;
}

echo count( $dinkycal_events ) . " demo events created\n";

// 5. Demo pages.
$dinkycal_heading = static fn ( string $text, int $level = 2 ): string => '<!-- wp:heading {"level":' . $level . '} --><h' . $level . ' class="wp-block-heading">' . esc_html( $text ) . '</h' . $level . '><!-- /wp:heading -->';
$dinkycal_note    = static fn ( string $text ): string => '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';
$dinkycal_block   = static fn ( string $name, array $attrs = array() ): string => '<!-- wp:dinkycal/' . $name . ( array() === $attrs ? '' : ' ' . wp_json_encode( $attrs ) ) . ' /-->';
// The caption shows the shortcode as text: [[...]] is WordPress' escape, quotes stay unencoded so nothing runs twice.
$dinkycal_code    = static fn ( string $shortcode ): string => '<!-- wp:paragraph --><p><code>[' . htmlspecialchars( $shortcode, ENT_NOQUOTES ) . ']</code></p><!-- /wp:paragraph -->' . '<!-- wp:shortcode -->' . $shortcode . '<!-- /wp:shortcode -->';
$dinkycal_one     = $dinkycal_ids['Demo Heute Abend'];
$dinkycal_cancel  = $dinkycal_ids['Demo Abgesagtes Konzert'];
$dinkycal_long    = $dinkycal_ids['Demo Vereinsabend mit sehr langem Titel zur Prüfung des Umbruchs auf schmalen Bildschirmen'];

$dinkycal_pages = array(
	'demo-startseite'  => array(
		'Demo: Startseite',
		$dinkycal_heading( 'Nächster Termin' )
		. $dinkycal_block( 'next-event', array( 'label' => 'Nächstes Konzert' ) )
		. $dinkycal_heading( 'Die nächsten Termine' )
		. $dinkycal_block( 'events', array( 'limit' => 6, 'showDetailsLink' => true ) )
		. $dinkycal_note( 'Mehr im Archiv unter /termine/.' ),
	),
	'demo-bloecke'     => array(
		'Demo: Blöcke',
		$dinkycal_heading( 'Block „Termine“' )
		. $dinkycal_heading( 'Standard (5 kommende Termine)', 3 ) . $dinkycal_block( 'events' )
		. $dinkycal_heading( 'Mit „Info →“-Link, Bild und Monatsüberschriften', 3 ) . $dinkycal_block( 'events', array( 'limit' => 8, 'showDetailsLink' => true, 'showImage' => true, 'groupByMonth' => true ) )
		. $dinkycal_heading( 'Ohne Mitwirkende', 3 ) . $dinkycal_block( 'events', array( 'limit' => 3, 'showPerformers' => false ) )
		. $dinkycal_heading( 'Nur Vereinsveranstaltungen', 3 ) . $dinkycal_block( 'events', array( 'clubOnly' => true, 'limit' => 5 ) )
		. $dinkycal_heading( 'Tag „open-air“', 3 ) . $dinkycal_block( 'events', array( 'tag' => 'open-air', 'limit' => 5 ) )
		. $dinkycal_heading( 'Kategorie „Konzerte“', 3 ) . $dinkycal_block( 'events', array( 'category' => 'konzerte', 'limit' => 4 ) )
		. $dinkycal_heading( 'Karten', 3 ) . $dinkycal_block( 'events', array( 'layout' => 'cards', 'limit' => 6, 'showImage' => true, 'showDetailsLink' => true ) )
		. $dinkycal_heading( 'Archiv (vergangene Termine)', 3 ) . $dinkycal_block( 'events', array( 'scope' => 'past', 'limit' => 5 ) )
		. $dinkycal_heading( 'Mit Filter, Suche und Seitenlinks', 3 ) . $dinkycal_block( 'events', array( 'limit' => 5, 'showFilter' => true, 'showSearch' => true, 'showPagination' => true ) )
		. $dinkycal_heading( 'Block „Nächster Termin“' )
		. $dinkycal_heading( 'Standard', 3 ) . $dinkycal_block( 'next-event' )
		. $dinkycal_heading( 'Eigene Beschriftung, Überschrift h2', 3 ) . $dinkycal_block( 'next-event', array( 'label' => 'Nächstes Konzert', 'headingLevel' => 2 ) )
		. $dinkycal_heading( 'Nur Vereinsveranstaltungen, ohne Button', 3 ) . $dinkycal_block( 'next-event', array( 'clubOnly' => true, 'showDetailsLink' => false ) )
		. $dinkycal_heading( 'Kategorie „Party“, ohne Mitwirkende', 3 ) . $dinkycal_block( 'next-event', array( 'category' => 'party', 'showPerformers' => false ) )
		. $dinkycal_heading( 'Block „Einzelner Termin“' )
		. $dinkycal_heading( 'Standard', 3 ) . $dinkycal_block( 'event', array( 'eventId' => $dinkycal_one ) )
		. $dinkycal_heading( 'Mit Bild, Überschrift h4', 3 ) . $dinkycal_block( 'event', array( 'eventId' => $dinkycal_one, 'showImage' => true, 'headingLevel' => 4 ) )
		. $dinkycal_heading( 'Abgesagter Termin', 3 ) . $dinkycal_block( 'event', array( 'eventId' => $dinkycal_cancel ) )
		. $dinkycal_heading( 'Sehr langer Titel, ohne Info-Link', 3 ) . $dinkycal_block( 'event', array( 'eventId' => $dinkycal_long, 'showDetailsLink' => false ) ),
	),
	'demo-shortcodes'  => array(
		'Demo: Shortcodes',
		$dinkycal_heading( '[dinkycal_events]' )
		. $dinkycal_code( '[dinkycal_events]' )
		. $dinkycal_code( '[dinkycal_events limit="3" details="1"]' )
		. $dinkycal_code( '[dinkycal_events club="1" limit="4" month="1"]' )
		. $dinkycal_code( '[dinkycal_events tag="open-air" limit="4"]' )
		. $dinkycal_code( '[dinkycal_events category="konzerte" limit="4" performers="0"]' )
		. $dinkycal_code( '[dinkycal_events layout="cards" limit="6" image="1" details="1"]' )
		. $dinkycal_code( '[dinkycal_events scope="past" limit="5"]' )
		. $dinkycal_code( '[dinkycal_events limit="5" filter="1" search="1" pagination="1"]' )
		. $dinkycal_heading( '[dinkycal_next_event]' )
		. $dinkycal_code( '[dinkycal_next_event]' )
		. $dinkycal_code( '[dinkycal_next_event label="Nächstes Konzert" heading="2"]' )
		. $dinkycal_code( '[dinkycal_next_event club="1" details="0"]' )
		. $dinkycal_code( '[dinkycal_next_event category="party" performers="0"]' )
		. $dinkycal_heading( '[dinkycal_event]' )
		. $dinkycal_code( '[dinkycal_event id="' . $dinkycal_one . '"]' )
		. $dinkycal_code( '[dinkycal_event id="' . $dinkycal_one . '" image="1" heading="4"]' )
		. $dinkycal_code( '[dinkycal_event id="' . $dinkycal_cancel . '" details="0"]' )
		. $dinkycal_code( '[dinkycal_event id="999999"]' ) . $dinkycal_note( '(Der Termin 999999 gibt es nicht: darunter darf nichts erscheinen.)' ),
	),
	'demo-leer'        => array(
		'Demo: Leere Zustände',
		$dinkycal_heading( 'Liste ohne Treffer' ) . $dinkycal_block( 'events', array( 'category' => 'sport' ) )
		. $dinkycal_heading( 'Nächster Termin ohne Treffer (darunter darf nichts stehen)' ) . $dinkycal_block( 'next-event', array( 'category' => 'sport' ) )
		. $dinkycal_note( 'Ende der Seite.' )
		. $dinkycal_code( '[dinkycal_events category="sport"]' ),
	),
);

foreach ( $dinkycal_pages as $dinkycal_slug => [ $dinkycal_title, $dinkycal_content ] ) {
	$dinkycal_page = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $dinkycal_title,
			'post_name'    => $dinkycal_slug,
			'post_content' => wp_slash( $dinkycal_content ), // wp_insert_post unslashes: keep the backslash escapes of the block comment JSON.
		)
	);

	echo get_permalink( $dinkycal_page ) . "\n";
}

echo get_post_type_archive_link( 'dinkycal_event' ) . "\n";
