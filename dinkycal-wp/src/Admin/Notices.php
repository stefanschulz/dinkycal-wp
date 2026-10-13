<?php
/**
 * Admin notices that survive a redirect (stored per user in a short-lived transient).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Plain-language messages for editors.
 */
final class Notices {

	public const AJAX_NONCE = 'dinkycal_pending_notices';

	private const TTL = 300;

	/**
	 * Register the output hook.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'wp_ajax_dinkycal_pending_notices', array( $this, 'ajax_pending' ) );
	}

	/**
	 * Queue a notice for the current user.
	 *
	 * @param string $level `error`, `warning`, `success` or `info`.
	 * @param string $text  Message (plain text).
	 */
	public static function add( string $level, string $text ): void {
		$user_id = get_current_user_id();

		if ( 0 === $user_id ) {
			return;
		}

		$level = in_array( $level, array( 'error', 'warning', 'success', 'info' ), true ) ? $level : 'info';
		$all   = self::pending( $user_id );

		$all[] = array(
			'level' => $level,
			'text'  => $text,
		);

		set_transient( self::key( $user_id ), $all, self::TTL );
	}

	/**
	 * Queue several validation messages.
	 *
	 * @param list<array{level: string, text: string}> $messages Messages from the validation.
	 */
	public static function add_all( array $messages ): void {
		foreach ( $messages as $message ) {
			self::add( 'error' === $message['level'] ? 'error' : 'warning', $message['text'] );
		}
	}

	/**
	 * Print and clear the queued notices.
	 */
	public function render(): void {
		// The block editor saves the meta boxes with a background request (a POST that redirects to a GET of the
		// edit screen) and throws the page it gets back away. Showing the notices there would consume them before
		// the user can see them, so only real page loads (Sec-Fetch-Dest: document) print them.
		$fetch_dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';

		if ( '' !== $fetch_dest && 'document' !== $fetch_dest ) {
			return;
		}

		$user_id = get_current_user_id();
		$pending = self::pending( $user_id );

		if ( array() === $pending ) {
			return;
		}

		delete_transient( self::key( $user_id ) );

		foreach ( $pending as $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible dinkycal-notice"%3$s><p>%2$s</p></div>',
				esc_attr( $notice['level'] ),
				esc_html( $notice['text'] ),
				'error' === $notice['level'] ? ' role="alert"' : ''
			);
		}
	}

	/**
	 * Return and clear the queued notices of the current user.
	 *
	 * @return list<array{level: string, text: string}>
	 */
	public static function take(): array {
		$user_id = get_current_user_id();
		$pending = self::pending( $user_id );

		if ( array() !== $pending ) {
			delete_transient( self::key( $user_id ) );
		}

		return $pending;
	}

	/**
	 * AJAX: hand the queued notices to the block editor, which shows them as snackbars after saving
	 * meta boxes (the editor does not reload the page).
	 */
	public function ajax_pending(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		wp_send_json_success( self::take() );
	}

	/**
	 * Notices waiting for a user.
	 *
	 * @param int $user_id User ID.
	 * @return list<array{level: string, text: string}>
	 */
	private static function pending( int $user_id ): array {
		$stored = 0 === $user_id ? false : get_transient( self::key( $user_id ) );

		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Transient key.
	 *
	 * @param int $user_id User ID.
	 */
	private static function key( int $user_id ): string {
		return 'dinkycal_notices_' . $user_id;
	}
}
