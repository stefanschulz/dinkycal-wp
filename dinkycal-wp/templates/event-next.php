<?php
/**
 * The "next event" hero card.
 *
 * Override in your theme as `dinkycal/event-next.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context `view` (event view model, plus `performers_short`) and `config` (`label`, `heading_level`, ...).
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_view    = $context['view'];
$dinkycal_config  = $context['config'];
$dinkycal_class   = implode( ' ', array_merge( array( 'dinkycal-next', 'dinkycal-event' ), \Dinkycal\WP\Frontend\EventView::modifiers( $dinkycal_view ) ) );
$dinkycal_heading = 'h' . (int) $dinkycal_config['heading_level'];
$dinkycal_label   = '' !== $dinkycal_config['label'] ? $dinkycal_config['label'] : __( 'Next event', 'dinkycal' );
?>
<article class="<?php echo esc_attr( $dinkycal_class ); ?>">
	<p class="dinkycal-next-label"><?php echo esc_html( $dinkycal_label ); ?></p>
	<?php if ( '' !== $dinkycal_view['date_from'] ) : ?>
		<div class="dinkycal-event-datebox" aria-hidden="true">
			<span class="dinkycal-event-day"><?php echo esc_html( $dinkycal_view['day'] ); ?></span>
			<span class="dinkycal-event-month"><?php echo esc_html( $dinkycal_view['month'] ); ?></span>
			<span class="dinkycal-event-year"><?php echo esc_html( $dinkycal_view['year'] ); ?></span>
		</div>
	<?php endif; ?>
	<div class="dinkycal-event-body">
		<<?php echo esc_html( $dinkycal_heading ); ?> class="dinkycal-event-title"><a href="<?php echo esc_url( $dinkycal_view['url'] ); ?>"><?php echo esc_html( $dinkycal_view['title'] ); ?></a></<?php echo esc_html( $dinkycal_heading ); ?>>
		<?php foreach ( array_slice( $dinkycal_view['tags'], 0, 3 ) as $dinkycal_pill ) : ?>
			<a class="dinkycal-badge dinkycal-badge--tag<?php echo $dinkycal_pill['club'] ? ' dinkycal-badge--club' : ''; ?> dinkycal-badge--tag-<?php echo esc_attr( sanitize_html_class( $dinkycal_pill['slug'] ) ); ?>" href="<?php echo esc_url( $dinkycal_pill['url'] ); ?>"><?php echo esc_html( $dinkycal_pill['name'] ); ?></a>
		<?php endforeach; ?>
		<?php if ( '' !== $dinkycal_view['notice_text'] ) : ?>
			<span class="dinkycal-badge dinkycal-badge--<?php echo esc_attr( sanitize_html_class( $dinkycal_view['notice'] ) ); ?>"><?php echo esc_html( $dinkycal_view['notice_text'] ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $dinkycal_view['date_text'] ) : ?>
			<p class="dinkycal-event-date"><time datetime="<?php echo esc_attr( $dinkycal_view['iso'] ); ?>"><?php echo esc_html( $dinkycal_view['date_text'] ); ?></time></p>
		<?php endif; ?>
		<?php if ( '' !== $dinkycal_view['venue_title'] ) : ?>
			<p class="dinkycal-event-location"><span class="dinkycal-event-venue"><?php echo esc_html( $dinkycal_view['venue_title'] ); ?></span></p>
		<?php endif; ?>
		<?php if ( ! empty( $dinkycal_config['show_performers'] ) && '' !== $dinkycal_view['performers_short'] ) : ?>
			<p class="dinkycal-event-performers"><?php echo esc_html( $dinkycal_view['performers_short'] ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $dinkycal_config['show_details_link'] ) ) : ?>
			<p class="dinkycal-next-more"><a class="dinkycal-btn dinkycal-event-details" href="<?php echo esc_url( $dinkycal_view['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: event title */ __( 'Details: %s', 'dinkycal' ), $dinkycal_view['title'] ) ); ?>"><?php esc_html_e( 'Details', 'dinkycal' ); ?></a></p>
		<?php endif; ?>
	</div>
</article>
