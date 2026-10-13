<?php
/**
 * Pagination links (they keep all filters).
 *
 * Override in your theme as `dinkycal/events-pagination.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context `links`: the prepared link markup from paginate_links().
 */

defined( 'ABSPATH' ) || exit;
?>
<nav class="dinkycal-pagination" aria-label="<?php echo esc_attr__( 'Pages', 'dinkycal' ); ?>">
	<ul class="dinkycal-pagination-list">
		<?php foreach ( $context['links'] as $dinkycal_link ) : ?>
			<li><?php echo wp_kses_post( $dinkycal_link ); ?></li>
		<?php endforeach; ?>
	</ul>
</nav>
