<?php
/**
 * Event detail page.
 *
 * Override in your theme as `dinkycal/event-single.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context {
 *     @type array       $view        Event view model (see EventView::build()).
 *     @type array|null  $ticket      Main button: label, url.
 *     @type array       $links       Info links: label, url.
 *     @type array|null  $alert       Notice: text, role.
 *     @type string      $map_url     OpenStreetMap link ('' = none).
 *     @type array|null  $map_picture Stored map picture of the venue (src, width, height, alt).
 *     @type array|null  $calendar    "Add to calendar": url and data attributes.
 *     @type array|null  $figure      Featured image: html, caption.
 *     @type string      $content     Description (filtered).
 *     @type array|null  $map         Click-to-load map (`query`, `css`, `js`), null otherwise.
 *     @type string[]    $tour        Cards of further upcoming dates of the tour.
 *     @type string[]    $related     Cards of further events.
 *     @type string      $archive_url URL of the event archive.
 *     @type string[]    $modifiers   CSS modifiers.
 * }
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_view           = $context['view'];
$dinkycal_meta           = $dinkycal_view['meta'];
$dinkycal_class          = implode( ' ', array_merge( array( 'dinkycal-event-single' ), $context['modifiers'] ) );
$dinkycal_calendar_attrs = '';

if ( null !== $context['calendar'] ) {
	foreach ( $context['calendar']['attributes'] as $dinkycal_attr => $dinkycal_attr_value ) {
		$dinkycal_calendar_attrs .= ' ' . esc_attr( $dinkycal_attr ) . ( '' !== $dinkycal_attr_value ? '="' . esc_attr( $dinkycal_attr_value ) . '"' : '' );
	}
}

$dinkycal_lead = array_filter( array( $dinkycal_view['start_text'], $dinkycal_view['venue_title'] ), static fn ( $part ) => '' !== $part );
?>
<article class="<?php echo esc_attr( $dinkycal_class ); ?>">
	<header>
		<h1 class="dinkycal-event-title"><?php echo esc_html( $dinkycal_view['title'] ); ?></h1>
		<?php if ( array() !== $dinkycal_lead ) : ?>
			<p class="dinkycal-event-lead"><?php echo esc_html( implode( ' · ', $dinkycal_lead ) ); ?></p>
		<?php endif; ?>
		<?php if ( array() !== $dinkycal_view['tags'] ) : ?>
			<p class="dinkycal-tags">
				<?php foreach ( $dinkycal_view['tags'] as $dinkycal_pill ) : ?>
					<a class="dinkycal-badge dinkycal-badge--tag<?php echo $dinkycal_pill['club'] ? ' dinkycal-badge--club' : ''; ?> dinkycal-badge--tag-<?php echo esc_attr( sanitize_html_class( $dinkycal_pill['slug'] ) ); ?>" href="<?php echo esc_url( $dinkycal_pill['url'] ); ?>"><?php echo esc_html( $dinkycal_pill['name'] ); ?></a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<?php if ( null !== $context['alert'] ) : ?>
			<p class="dinkycal-alert dinkycal-alert--<?php echo esc_attr( sanitize_html_class( $dinkycal_view['notice'] ) ); ?>" role="<?php echo esc_attr( $context['alert']['role'] ); ?>"><?php echo esc_html( $context['alert']['text'] ); ?></p>
		<?php endif; ?>
	</header>

	<div class="dinkycal-event-layout">
		<div class="dinkycal-event-main">
			<?php if ( null !== $context['figure'] ) : ?>
				<figure class="dinkycal-event-image">
					<?php echo wp_kses_post( $context['figure']['html'] ); ?>
					<?php if ( '' !== $context['figure']['caption'] ) : ?>
						<figcaption><?php echo esc_html( $context['figure']['caption'] ); ?></figcaption>
					<?php endif; ?>
				</figure>
			<?php endif; ?>

			<dl class="dinkycal-facts">
				<?php if ( '' !== $dinkycal_view['date_from'] ) : ?>
					<dt><?php esc_html_e( 'Date', 'dinkycal' ); ?></dt>
					<dd>
						<time datetime="<?php echo esc_attr( $dinkycal_view['date_from'] ); ?>"><?php echo esc_html( $dinkycal_view['start_text'] ); ?></time>
						<?php if ( $dinkycal_view['multi_day'] ) : ?>
							– <time datetime="<?php echo esc_attr( $dinkycal_view['date_to'] ); ?>"><?php echo esc_html( $dinkycal_view['end_text'] ); ?></time>
						<?php endif; ?>
					</dd>
				<?php endif; ?>
				<?php if ( '' !== $dinkycal_view['time_text'] ) : ?>
					<dt><?php esc_html_e( 'Time', 'dinkycal' ); ?></dt>
					<dd><?php echo esc_html( $dinkycal_view['time_text'] ); ?></dd>
				<?php endif; ?>
				<?php if ( '' !== $dinkycal_view['venue_title'] ) : ?>
					<dt><?php esc_html_e( 'Venue', 'dinkycal' ); ?></dt>
					<dd><strong><?php echo esc_html( $dinkycal_view['venue_title'] ); ?></strong>
					<?php
					if ( '' !== $dinkycal_view['venue_address'] ) :
						?>
						<br><?php echo esc_html( $dinkycal_view['venue_address'] ); ?><?php endif; ?></dd>
				<?php endif; ?>
				<?php if ( '' !== $dinkycal_view['performers'] ) : ?>
					<dt><?php esc_html_e( 'With', 'dinkycal' ); ?></dt>
					<dd><?php echo esc_html( $dinkycal_view['performers'] ); ?></dd>
				<?php endif; ?>
				<?php if ( '' !== $dinkycal_view['price'] ) : ?>
					<dt><?php esc_html_e( 'Admission', 'dinkycal' ); ?></dt>
					<dd><?php echo esc_html( $dinkycal_view['price'] ); ?></dd>
				<?php endif; ?>
				<?php if ( array() !== $context['links'] ) : ?>
					<dt><?php esc_html_e( 'Info', 'dinkycal' ); ?></dt>
					<dd>
						<?php foreach ( $context['links'] as $dinkycal_index => $dinkycal_link ) : ?>
							<?php echo 0 === $dinkycal_index ? '' : ' · '; ?><a class="dinkycal-link" rel="noopener" href="<?php echo esc_url( $dinkycal_link['url'] ); ?>"><?php echo esc_html( $dinkycal_link['label'] ); ?></a>
						<?php endforeach; ?>
					</dd>
				<?php endif; ?>
			</dl>

			<?php if ( '' !== $context['content'] ) : ?>
				<div class="dinkycal-event-description"><?php echo $context['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the_content filter output. ?></div>
			<?php endif; ?>

			<?php if ( '' !== $context['map_url'] ) : ?>
				<?php if ( null !== $context['map_picture'] ) : ?>
					<figure class="dinkycal-map">
						<a rel="noopener" href="<?php echo esc_url( $context['map_url'] ); ?>">
							<img src="<?php echo esc_url( $context['map_picture']['src'] ); ?>" width="<?php echo esc_attr( (string) $context['map_picture']['width'] ); ?>" height="<?php echo esc_attr( (string) $context['map_picture']['height'] ); ?>" alt="<?php echo esc_attr( $context['map_picture']['alt'] ); ?>" loading="lazy">
						</a>
						<figcaption class="dinkycal-map-credit"><a rel="noopener" href="https://www.openstreetmap.org/copyright">&copy; OpenStreetMap</a></figcaption>
					</figure>
				<?php endif; ?>
				<p class="dinkycal-event-map-link"><a rel="noopener" href="<?php echo esc_url( $context['map_url'] ); ?>"><?php esc_html_e( 'Find the venue on a map (OpenStreetMap)', 'dinkycal' ); ?></a></p>
			<?php endif; ?>
		</div>

		<aside class="dinkycal-event-actions" aria-label="<?php echo esc_attr__( 'Actions', 'dinkycal' ); ?>">
			<h2><?php esc_html_e( 'Join in', 'dinkycal' ); ?></h2>
			<?php if ( null !== $context['calendar'] ) : ?>
				<a class="dinkycal-btn" href="<?php echo esc_url( $context['calendar']['url'] ); ?>"<?php echo $dinkycal_calendar_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built. ?>><?php esc_html_e( 'Add to calendar', 'dinkycal' ); ?></a>
			<?php endif; ?>
			<?php if ( null !== $context['ticket'] ) : ?>
				<a class="dinkycal-btn dinkycal-btn--primary" rel="noopener" href="<?php echo esc_url( $context['ticket']['url'] ); ?>"><?php echo esc_html( $context['ticket']['label'] ); ?></a>
			<?php endif; ?>
			<a class="dinkycal-back" href="<?php echo esc_url( $context['archive_url'] ); ?>"><?php esc_html_e( '← All events', 'dinkycal' ); ?></a>
		</aside>
	</div>

	<?php if ( array() !== $context['tour'] ) : ?>
		<section class="dinkycal-tour" aria-labelledby="dinkycal-tour-title">
			<h2 id="dinkycal-tour-title"><?php esc_html_e( 'More dates of this tour', 'dinkycal' ); ?></h2>
			<ol class="dinkycal-card-list">
				<?php
				foreach ( $context['tour'] as $dinkycal_card ) {
					echo $dinkycal_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template.
				}
				?>
			</ol>
		</section>
	<?php endif; ?>

	<?php if ( array() !== $context['related'] ) : ?>
		<section class="dinkycal-related" aria-labelledby="dinkycal-related-title">
			<h2 id="dinkycal-related-title"><?php esc_html_e( 'More events', 'dinkycal' ); ?></h2>
			<ol class="dinkycal-card-list">
				<?php
				foreach ( $context['related'] as $dinkycal_card ) {
					echo $dinkycal_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template.
				}
				?>
			</ol>
		</section>
	<?php endif; ?>
</article>
