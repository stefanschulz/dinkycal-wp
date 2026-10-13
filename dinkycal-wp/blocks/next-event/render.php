<?php
/**
 * Server-side render of the `dinkycal/next-event` block.
 *
 * Prints nothing at all (no wrapper element, so no empty space) when there is no upcoming event.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_html = \Dinkycal\WP\Frontend\Blocks\NextEventBlock::render( $attributes );

if ( '' === $dinkycal_html ) {
	return;
}

printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core.
	$dinkycal_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
);
