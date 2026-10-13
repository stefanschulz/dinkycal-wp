<?php
/**
 * Filter chips: real links, no JavaScript needed.
 *
 * Override in your theme as `dinkycal/events-chips.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context `chips` (label, url, current), `has_reset`, `reset_url`.
 */

defined( 'ABSPATH' ) || exit;
?>
<nav class="dinkycal-chips" aria-label="<?php echo esc_attr__( 'Filter events', 'dinkycal' ); ?>">
	<?php foreach ( $context['chips'] as $dinkycal_chip ) : ?>
		<a class="dinkycal-chip" href="<?php echo esc_url( $dinkycal_chip['url'] ); ?>"<?php echo $dinkycal_chip['current'] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $dinkycal_chip['label'] ); ?></a>
	<?php endforeach; ?>
	<?php if ( $context['has_reset'] ) : ?>
		<a class="dinkycal-chip dinkycal-chip--reset" href="<?php echo esc_url( $context['reset_url'] ); ?>"><?php esc_html_e( 'Reset filters', 'dinkycal' ); ?></a>
	<?php endif; ?>
</nav>
