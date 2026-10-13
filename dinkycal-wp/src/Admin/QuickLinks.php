<?php
/**
 * Links to the public events page, so editors do not have to look for it.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Frontend\Renderer;
use Dinkycal\WP\PostTypes\EventPostType;

defined( 'ABSPATH' ) || exit;

/**
 * "View events page" in the Events menu and under the site name in the admin bar.
 */
final class QuickLinks {

	/**
	 * Register hooks (the admin bar also shows on the website, so this is not admin-only).
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_link' ), 99 );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_link' ), 90 );
	}

	/**
	 * Add the link as the last entry of the Events menu.
	 */
	public function add_menu_link(): void {
		global $submenu;

		$parent = 'edit.php?post_type=' . EventPostType::NAME;

		if ( ! isset( $submenu[ $parent ] ) || ! current_user_can( 'edit_dinkycal_events' ) ) {
			return;
		}

		// A full URL as the menu slug makes WordPress link straight to it.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- core offers no API for external submenu links.
		$submenu[ $parent ][] = array( __( 'View events page', 'dinkycal' ), 'edit_dinkycal_events', Renderer::archive_url() );
	}

	/**
	 * Add the link below the site name in the admin bar.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar.
	 */
	public function add_admin_bar_link( \WP_Admin_Bar $admin_bar ): void {
		if ( ! current_user_can( 'edit_dinkycal_events' ) ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'dinkycal-events-page',
				'title'  => __( 'Events page', 'dinkycal' ),
				'href'   => Renderer::archive_url(),
			)
		);
	}
}
