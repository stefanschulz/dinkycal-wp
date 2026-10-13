<?php
/**
 * Dev helper: adds an "Events" link to the site's block-theme navigation (idempotent).
 *
 * Run: docker compose -f .docker/docker-compose.yml run --rm wpcli wp eval-file /repo/.docker/add-events-nav-link.php
 *
 * On a real site, editors do this once in the Site Editor (Navigation > Add link > Events archive URL).
 */

$dinkycal_url   = get_post_type_archive_link( 'dinkycal_event' );
$dinkycal_posts = get_posts(
	array(
		'post_type'   => 'wp_navigation',
		'post_status' => 'publish',
		'numberposts' => 1,
	)
);

if ( ! $dinkycal_url || array() === $dinkycal_posts ) {
	echo "No navigation post or no events archive found.\n";
	return;
}

$dinkycal_nav = $dinkycal_posts[0];

if ( str_contains( $dinkycal_nav->post_content, $dinkycal_url ) ) {
	echo "Events link already in the navigation.\n";
	return;
}

$dinkycal_link = '<!-- wp:navigation-link ' . wp_json_encode(
	array(
		'label' => __( 'Events', 'dinkycal' ),
		'url'   => $dinkycal_url,
		'kind'  => 'custom',
	),
	JSON_UNESCAPED_SLASHES
) . ' /-->';

wp_update_post(
	array(
		'ID'           => $dinkycal_nav->ID,
		'post_content' => $dinkycal_nav->post_content . "\n" . $dinkycal_link,
	)
);

echo "Events link added to navigation {$dinkycal_nav->ID}.\n";
