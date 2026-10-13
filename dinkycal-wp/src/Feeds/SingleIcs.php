<?php
/**
 * The iCalendar file of one event (`/termine/<slug>/ics/`, `?format=ics`): "Add to calendar".
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Feeds;

use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Rewrite;

defined( 'ABSPATH' ) || exit;

/**
 * Works without JavaScript: the button on the detail page is a plain link to this file.
 */
final class SingleIcs {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 1 );
	}

	/**
	 * Address of the file for an event.
	 *
	 * @param \WP_Post $post Event.
	 */
	public static function url( \WP_Post $post ): string {
		$permalink = (string) get_permalink( $post );

		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			return trailingslashit( $permalink ) . 'ics/';
		}

		return add_query_arg( 'format', 'ics', $permalink );
	}

	/**
	 * Whether the request asks for the iCalendar file.
	 */
	private function is_requested(): bool {
		if ( '1' === (string) get_query_var( Rewrite::QUERY_VAR_ICS ) ) {
			return true;
		}

		// Read-only switch on a public page: no nonce needed.
		return is_singular( EventPostType::NAME ) && isset( $_GET['format'] ) && 'ics' === $_GET['format']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Serve the file and end the request; unpublished or protected events answer 404 like any missing page.
	 */
	public function maybe_serve(): void {
		if ( ! $this->is_requested() ) {
			return;
		}

		$post     = get_queried_object();
		$response = $post instanceof \WP_Post ? $this->response( $post ) : null;

		if ( null === $response ) {
			global $wp_query;

			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();

			return;
		}

		status_header( 200 );

		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}

		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped by IcalWriter.
		exit;
	}

	/**
	 * Build the response for an event; null when it must not be shown.
	 *
	 * @param \WP_Post $post Event.
	 * @return array{headers: array<string, string>, body: string}|null
	 */
	public function response( \WP_Post $post ): ?array {
		if ( EventPostType::NAME !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return null;
		}

		$data = IcalEvent::data( $post );

		if ( '' === $data['date_from'] ) {
			return null;
		}

		$body = IcalWriter::calendar(
			array( $data ),
			sprintf(
				/* translators: %s: site name */
				__( '%s – Events', 'dinkycal' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			),
			DINKYCAL_VERSION,
			strtoupper( substr( get_locale(), 0, 2 ) )
		);

		$name = '' !== $post->post_name ? $post->post_name : 'event';

		return array(
			'headers' => array(
				'Content-Type'        => 'text/calendar; charset=utf-8',
				'Content-Disposition' => 'attachment; filename="' . sanitize_file_name( $name ) . '.ics"',
				'Cache-Control'       => 'public, max-age=' . FeedEndpoint::MAX_AGE,
				'X-Robots-Tag'        => 'noindex',
			),
			'body'    => $body,
		);
	}
}
