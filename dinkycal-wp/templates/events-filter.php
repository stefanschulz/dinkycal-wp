<?php
/**
 * Search and filter form (GET).
 *
 * Override in your theme as `dinkycal/events-filter.php`.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $context `action`, `params`, `categories`, `tags`, `show_search`, `hidden` (query arguments to carry along).
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_params = $context['params'];
?>
<form class="dinkycal-filter" method="get" action="<?php echo esc_url( $context['action'] ); ?>" role="search" aria-label="<?php echo esc_attr__( 'Search events', 'dinkycal' ); ?>">
	<?php foreach ( $context['hidden'] as $dinkycal_name => $dinkycal_value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $dinkycal_name ); ?>" value="<?php echo esc_attr( $dinkycal_value ); ?>">
	<?php endforeach; ?>
	<?php if ( $context['show_search'] ) : ?>
		<p class="dinkycal-filter-field">
			<label for="dinkycal-q"><?php esc_html_e( 'Search', 'dinkycal' ); ?></label>
			<input type="search" id="dinkycal-q" name="q" value="<?php echo esc_attr( $dinkycal_params['search'] ); ?>" maxlength="100">
		</p>
	<?php endif; ?>
	<?php if ( array() !== $context['categories'] ) : ?>
		<p class="dinkycal-filter-field">
			<label for="dinkycal-kategorie"><?php esc_html_e( 'Category', 'dinkycal' ); ?></label>
			<select id="dinkycal-kategorie" name="kategorie">
				<option value=""><?php esc_html_e( 'All categories', 'dinkycal' ); ?></option>
				<?php foreach ( $context['categories'] as $dinkycal_term ) : ?>
					<option value="<?php echo esc_attr( $dinkycal_term->slug ); ?>"<?php selected( $dinkycal_params['category'], $dinkycal_term->slug ); ?>><?php echo esc_html( $dinkycal_term->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
	<?php endif; ?>
	<?php if ( array() !== $context['tags'] ) : ?>
		<p class="dinkycal-filter-field">
			<label for="dinkycal-schlagwort"><?php esc_html_e( 'Tag', 'dinkycal' ); ?></label>
			<select id="dinkycal-schlagwort" name="schlagwort">
				<option value=""><?php esc_html_e( 'All tags', 'dinkycal' ); ?></option>
				<?php foreach ( $context['tags'] as $dinkycal_term ) : ?>
					<option value="<?php echo esc_attr( $dinkycal_term->slug ); ?>"<?php selected( $dinkycal_params['tag'], $dinkycal_term->slug ); ?>><?php echo esc_html( $dinkycal_term->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
	<?php endif; ?>
	<p class="dinkycal-filter-field">
		<label for="dinkycal-von"><?php esc_html_e( 'From', 'dinkycal' ); ?></label>
		<input type="date" id="dinkycal-von" name="von" value="<?php echo esc_attr( $dinkycal_params['from'] ); ?>">
	</p>
	<p class="dinkycal-filter-field">
		<label for="dinkycal-bis"><?php esc_html_e( 'To', 'dinkycal' ); ?></label>
		<input type="date" id="dinkycal-bis" name="bis" value="<?php echo esc_attr( $dinkycal_params['to'] ); ?>">
	</p>
	<p class="dinkycal-filter-submit"><button type="submit" class="dinkycal-btn"><?php esc_html_e( 'Show events', 'dinkycal' ); ?></button></p>
</form>
