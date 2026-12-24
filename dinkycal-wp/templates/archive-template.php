<?php
/**
 * Event archive for classic themes (used when the theme has no `archive-dinkycal_event.php`).
 *
 * Copy to `<theme>/archive-dinkycal_event.php` to adapt the page frame; override only the list with
 * `<theme>/dinkycal/events-list.php`.
 *
 * @package Dinkycal\WP
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="site-main dinkycal-archive">
	<header class="page-header">
		<h1 class="page-title"><?php is_tax() ? single_term_title() : post_type_archive_title(); ?></h1>
	</header>
	<?php echo \Dinkycal\WP\Frontend\Renderer::archive(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its templates. ?>
</main>
<?php
get_footer();
