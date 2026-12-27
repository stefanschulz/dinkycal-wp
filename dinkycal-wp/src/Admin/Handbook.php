<?php
/**
 * The editors' handbook as an admin page (Events > Handbook).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Support\MiniMarkdown;

defined( 'ABSPATH' ) || exit;

/**
 * German for German-speaking users, English for everyone else: `docs/redaktion.md` and `docs/editors.md`, copied
 * into the release ZIP from `.doc/USER_GUIDE.md` and `.doc/USER_GUIDE.en.md` (a development checkout uses the
 * originals). Visible to everyone who may edit events.
 */
final class Handbook {

	public const SLUG = 'dinkycal-handbook';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
	}

	/**
	 * Add the page below Events.
	 */
	public function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . EventPostType::NAME,
			__( 'Handbook', 'dinkycal' ),
			__( 'Handbook', 'dinkycal' ),
			'edit_dinkycal_events',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Path of the handbook in the language of the current user, or an empty string.
	 */
	public static function source(): string {
		list( $packed, $original ) = str_starts_with( get_user_locale(), 'de' )
			? array( 'redaktion.md', 'USER_GUIDE.md' )
			: array( 'editors.md', 'USER_GUIDE.en.md' );

		foreach ( array( DINKYCAL_DIR . 'docs/' . $packed, dirname( DINKYCAL_DIR ) . '/.doc/' . $original ) as $path ) {
			if ( is_readable( $path ) && filesize( $path ) > 0 ) {
				return $path;
			}
		}

		return '';
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'edit_dinkycal_events' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		$source = self::source();
		$text   = '' !== $source ? (string) file_get_contents( $source ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file of the plugin.

		echo '<div class="wrap dinkycal-handbook">';

		if ( '' === $text ) {
			echo '<h1>' . esc_html__( 'Handbook', 'dinkycal' ) . '</h1><p>' . esc_html__( 'The handbook file is missing from this installation.', 'dinkycal' ) . '</p>';
		} else {
			echo wp_kses_post( MiniMarkdown::to_html( $text ) );
		}

		echo '</div>';
	}
}
