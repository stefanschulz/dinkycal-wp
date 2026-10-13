<?php
/**
 * Event detail page for classic themes (used when the theme has no `single-dinkycal_event.php`).
 *
 * Copy to `<theme>/single-dinkycal_event.php` to adapt the page frame; override only the event with
 * `<theme>/dinkycal/event-single.php`.
 *
 * @package Dinkycal\WP
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="site-main dinkycal-single">
	<?php
	while ( have_posts() ) {
		the_post();
		echo \Dinkycal\WP\Frontend\SingleRenderer::render( get_post() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its templates.
	}
	?>
</main>
<?php
get_footer();
