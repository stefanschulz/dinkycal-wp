<?php
/**
 * One event as a card (layout "cards", also used for "next event" and related events).
 *
 * Override in your theme as `dinkycal/event-card.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context `view` (event view model) and `config`.
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_view    = $context['view'];
$dinkycal_config  = $context['config'];
$dinkycal_class   = implode( ' ', array_merge( array( 'dinkycal-card', 'dinkycal-event' ), \Dinkycal\WP\Frontend\EventView::modifiers( $dinkycal_view ) ) );
$dinkycal_tag     = ! empty( $dinkycal_config['standalone'] ) ? 'article' : 'li';
$dinkycal_heading = ! empty( $dinkycal_config['standalone'] ) ? 'h' . (int) ( $dinkycal_config['heading_level'] ?? 3 ) : 'h3';
?>
<<?php echo esc_html( $dinkycal_tag ); ?> class="<?php echo esc_attr( $dinkycal_class ); ?>">
	<?php if ( ! empty( $dinkycal_config['show_image'] ) && '' !== $dinkycal_view['thumbnail'] ) : ?>
		<div class="dinkycal-event-image"><?php echo wp_kses_post( $dinkycal_view['thumbnail'] ); ?></div>
	<?php endif; ?>
	<div class="dinkycal-event-body">
		<?php if ( '' !== $dinkycal_view['date_text'] ) : ?>
			<p class="dinkycal-event-date"><time datetime="<?php echo esc_attr( $dinkycal_view['iso'] ); ?>"><?php echo esc_html( $dinkycal_view['date_text'] ); ?></time></p>
		<?php endif; ?>
		<<?php echo esc_html( $dinkycal_heading ); ?> class="dinkycal-event-title"><a href="<?php echo esc_url( $dinkycal_view['url'] ); ?>"><?php echo esc_html( $dinkycal_view['title'] ); ?></a></<?php echo esc_html( $dinkycal_heading ); ?>>
		<?php foreach ( array_slice( $dinkycal_view['tags'], 0, 3 ) as $dinkycal_pill ) : ?>
			<a class="dinkycal-badge dinkycal-badge--tag<?php echo $dinkycal_pill['club'] ? ' dinkycal-badge--club' : ''; ?> dinkycal-badge--tag-<?php echo esc_attr( sanitize_html_class( $dinkycal_pill['slug'] ) ); ?>" href="<?php echo esc_url( $dinkycal_pill['url'] ); ?>"><?php echo esc_html( $dinkycal_pill['name'] ); ?></a>
		<?php endforeach; ?>
		<?php if ( '' !== $dinkycal_view['notice_text'] ) : ?>
			<span class="dinkycal-badge dinkycal-badge--<?php echo esc_attr( sanitize_html_class( $dinkycal_view['notice'] ) ); ?>"><?php echo esc_html( $dinkycal_view['notice_text'] ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $dinkycal_view['venue_title'] ) : ?>
			<p class="dinkycal-event-location"><span class="dinkycal-event-venue"><?php echo esc_html( $dinkycal_view['venue_title'] ); ?></span></p>
		<?php endif; ?>
		<?php if ( ! empty( $dinkycal_config['show_performers'] ) && '' !== $dinkycal_view['performers'] ) : ?>
			<p class="dinkycal-event-performers"><?php echo esc_html( $dinkycal_view['performers'] ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $dinkycal_config['show_details_link'] ) ) : ?>
			<p class="dinkycal-event-more"><a class="dinkycal-event-details" href="<?php echo esc_url( $dinkycal_view['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: event title */ __( 'Details: %s', 'dinkycal' ), $dinkycal_view['title'] ) ); ?>"><?php esc_html_e( 'Info →', 'dinkycal' ); ?></a></p>
		<?php endif; ?>
	</div>
</<?php echo esc_html( $dinkycal_tag ); ?>>
