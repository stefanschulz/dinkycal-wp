<?php
/**
 * One event in the list layout.
 *
 * Override in your theme as `dinkycal/event-item.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context `view` (event view model, see EventView::build()) and `config`.
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_view   = $context['view'];
$dinkycal_config = $context['config'];
$dinkycal_class  = implode( ' ', array_merge( array( 'dinkycal-event' ), \Dinkycal\WP\Frontend\EventView::modifiers( $dinkycal_view ) ) );
?>
<li class="<?php echo esc_attr( $dinkycal_class ); ?>">
	<?php if ( '' !== $dinkycal_view['date_from'] ) : ?>
		<div class="dinkycal-event-datebox" aria-hidden="true">
			<span class="dinkycal-event-day"><?php echo esc_html( $dinkycal_view['day'] ); ?></span>
			<span class="dinkycal-event-month"><?php echo esc_html( $dinkycal_view['month'] ); ?></span>
			<span class="dinkycal-event-year"><?php echo esc_html( $dinkycal_view['year'] ); ?></span>
		</div>
	<?php endif; ?>
	<div class="dinkycal-event-body">
		<?php if ( ! empty( $dinkycal_config['show_image'] ) && '' !== $dinkycal_view['thumbnail'] ) : ?>
			<div class="dinkycal-event-image"><?php echo wp_kses_post( $dinkycal_view['thumbnail'] ); ?></div>
		<?php endif; ?>
		<h3 class="dinkycal-event-title"><a href="<?php echo esc_url( $dinkycal_view['url'] ); ?>"><?php echo esc_html( $dinkycal_view['title'] ); ?></a></h3>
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
			<p class="dinkycal-event-location"><span class="dinkycal-event-venue"><?php echo esc_html( $dinkycal_view['venue_title'] ); ?></span><?php echo '' !== $dinkycal_view['venue_address'] ? '<span class="dinkycal-event-address">, ' . esc_html( $dinkycal_view['venue_address'] ) . '</span>' : ''; ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $dinkycal_config['show_performers'] ) && '' !== $dinkycal_view['performers'] ) : ?>
			<p class="dinkycal-event-performers"><?php echo esc_html( $dinkycal_view['performers'] ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $dinkycal_view['category'] ) : ?>
			<p class="dinkycal-event-category"><?php echo esc_html( $dinkycal_view['category'] ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( ! empty( $dinkycal_config['show_details_link'] ) ) : ?>
		<div class="dinkycal-event-more">
			<a class="dinkycal-event-details" href="<?php echo esc_url( $dinkycal_view['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: event title */ __( 'Details: %s', 'dinkycal' ), $dinkycal_view['title'] ) ); ?>"><?php esc_html_e( 'Info →', 'dinkycal' ); ?></a>
		</div>
	<?php endif; ?>
</li>
