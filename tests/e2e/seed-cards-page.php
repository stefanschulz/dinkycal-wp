<?php
/**
 * E2E fixture: a page "E2E Cards" with the "next event" block and the single-event block.
 * Needs the events of seed-frontend.php. Run: wp eval-file /repo/tests/e2e/seed-cards-page.php
 */

$dinkycal_detail = get_posts(
	array(
		'post_type'      => 'dinkycal_event',
		'title'          => 'E2E Detail',
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'fields'         => 'ids',
	)
);

$dinkycal_detail_id = array() !== $dinkycal_detail ? (int) $dinkycal_detail[0] : 0;

$dinkycal_content = '<!-- wp:dinkycal/next-event {"label":"Next concert"} /-->'
	. '<!-- wp:paragraph --><p>Between the blocks.</p><!-- /wp:paragraph -->'
	. '<!-- wp:dinkycal/event {"eventId":' . $dinkycal_detail_id . ',"headingLevel":2} /-->';

$dinkycal_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'E2E Cards',
		'post_name'    => 'e2e-cards',
		'post_content' => $dinkycal_content,
	)
);

echo 'page ' . $dinkycal_page . ' with event ' . $dinkycal_detail_id . PHP_EOL;
