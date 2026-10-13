<?php
/**
 * Server-side render of the `dinkycal/events` block.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core.
	\Dinkycal\WP\Frontend\Blocks\EventsBlock::render( $attributes ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the list templates.
);
