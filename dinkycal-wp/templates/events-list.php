<?php
/**
 * Event list wrapper: filter, chips, the grouped list, pagination.
 *
 * Override in your theme as `dinkycal/events-list.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context {
 *     @type array  $config     List configuration.
 *     @type array  $groups     Groups of `heading` and `items` (item markup).
 *     @type bool   $is_empty   Whether there are no events.
 *     @type bool   $card       Whether the card layout is used.
 *     @type string $filter     Filter form markup.
 *     @type string $chips      Chip navigation markup.
 *     @type string $pagination Pagination markup.
 *     @type string $archive_url URL of the event archive.
 *     @type string $feed_url   URL of the iCalendar feed ('' = no link).
 * }
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_config = $context['config'];
$dinkycal_list   = $context['card'] ? 'dinkycal-card-list' : 'dinkycal-event-list';
?>
<section class="dinkycal-events<?php echo $context['card'] ? ' dinkycal-events--cards' : ''; ?>" aria-label="<?php echo esc_attr__( 'Events', 'dinkycal' ); ?>">
	<?php
	echo $context['filter']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template.
	echo $context['chips']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template.
	?>

	<?php if ( $context['is_empty'] ) : ?>
		<p class="dinkycal-empty">
			<?php esc_html_e( 'There are currently no events.', 'dinkycal' ); ?>
			<?php if ( empty( $dinkycal_config['archive'] ) ) : ?>
				<a href="<?php echo esc_url( $context['archive_url'] ); ?>"><?php esc_html_e( 'Show all events', 'dinkycal' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php foreach ( $context['groups'] as $dinkycal_group ) : ?>
		<?php if ( '' !== $dinkycal_group['heading'] ) : ?>
			<h2 class="dinkycal-month-heading"><?php echo esc_html( $dinkycal_group['heading'] ); ?></h2>
		<?php endif; ?>
		<ol class="<?php echo esc_attr( $dinkycal_list ); ?>">
			<?php
			foreach ( $dinkycal_group['items'] as $dinkycal_item ) {
				echo $dinkycal_item; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template.
			}
			?>
		</ol>
	<?php endforeach; ?>

	<?php if ( '' !== $context['feed_url'] ) : ?>
		<p class="dinkycal-feed-link"><a href="<?php echo esc_url( $context['feed_url'] ); ?>"><?php esc_html_e( 'Subscribe to the calendar (iCal)', 'dinkycal' ); ?></a></p>
	<?php endif; ?>

	<?php echo $context['pagination']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template. ?>
</section>
