<?php
/**
 * Server-side render of the `dinkycal/event-single` block.
 *
 * @package Dinkycal\WP
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Block content.
 * @var \WP_Block            $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

$dinkycal_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
$dinkycal_post    = $dinkycal_post_id > 0 ? get_post( $dinkycal_post_id ) : null;

if ( null === $dinkycal_post || 'dinkycal_event' !== $dinkycal_post->post_type ) {
	return;
}

printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core.
	\Dinkycal\WP\Frontend\SingleRenderer::render( $dinkycal_post ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the templates.
);
