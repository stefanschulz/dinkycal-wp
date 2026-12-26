<?php
/**
 * Category and tag screens: the list alone with an "Add New …" button; the form on its own page (like events and venues).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\TagTaxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress shows the add form next to the term list. Editing a category already opens a page of its own, so the list
 * gets an "Add New Category" button that leads to the same kind of page (the same screen with only the form, saved
 * with an ordinary request instead of the inline Ajax add).
 */
final class CategoryScreen {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'after-' . CategoryTaxonomy::NAME . '-table', array( $this, 'delete_hint' ) );
		add_action( 'delete_' . CategoryTaxonomy::NAME, array( $this, 'report_events_without_category' ), 10, 4 );
	}

	/**
	 * Say below the list what deleting a category does to its events.
	 */
	public function delete_hint(): void {
		echo '<p class="description dinkycal-delete-hint">' . esc_html__( 'Events of a deleted category are not deleted: published ones stay online without a category. Assign them to another category first.', 'dinkycal' ) . '</p>';
	}

	/**
	 * After a category was deleted: how many published events are now without one.
	 *
	 * @param int                $term       Term ID.
	 * @param int                $tt_id      Term taxonomy ID.
	 * @param \WP_Term|\WP_Error $deleted    The deleted term.
	 * @param int[]              $object_ids Events that had the category.
	 */
	public function report_events_without_category( int $term, int $tt_id, $deleted, array $object_ids ): void {
		$count = 0;

		foreach ( $object_ids as $id ) {
			if ( in_array( get_post_status( (int) $id ), array( 'publish', 'private' ), true ) && array() === wp_get_object_terms( (int) $id, CategoryTaxonomy::NAME, array( 'fields' => 'ids' ) ) ) {
				++$count;
			}
		}

		if ( 0 === $count || ! $deleted instanceof \WP_Term ) {
			return;
		}

		Notices::add(
			'warning',
			sprintf(
				/* translators: 1: category name, 2: number of events */
				_n(
					'The category "%1$s" was deleted. %2$d published event now has no category.',
					'The category "%1$s" was deleted. %2$d published events now have no category.',
					$count,
					'dinkycal'
				),
				wp_specialchars_decode( $deleted->name, ENT_QUOTES ),
				$count
			)
		);
	}

	/**
	 * The taxonomy of the current list/add screen (categories or tags), or an empty string.
	 */
	private function taxonomy(): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null === $screen || 'edit-tags' !== $screen->base || ! in_array( $screen->taxonomy, array( CategoryTaxonomy::NAME, TagTaxonomy::NAME ), true ) ) {
			return '';
		}

		return $screen->taxonomy;
	}

	/**
	 * Whether the current screen is the list/add screen of categories or tags.
	 */
	private function on_screen(): bool {
		return '' !== $this->taxonomy();
	}

	/**
	 * Whether the form-only page was asked for.
	 */
	private function adding(): bool {
		return isset( $_GET['dinkycal_add'] ) && '1' === $_GET['dinkycal_add']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display switch only.
	}

	/**
	 * Body class for the stylesheet.
	 *
	 * @param string $classes Space separated classes.
	 */
	public function body_class( string $classes ): string {
		if ( ! $this->on_screen() ) {
			return $classes;
		}

		return $classes . ( $this->adding() ? ' dinkycal-cat-add' : ' dinkycal-cat-list' );
	}

	/**
	 * Load the small stylesheet and script on the category screen.
	 */
	public function enqueue(): void {
		if ( ! $this->on_screen() ) {
			return;
		}

		$name     = $this->taxonomy();
		$taxonomy = get_taxonomy( $name );

		if ( false === $taxonomy ) {
			return;
		}

		wp_enqueue_style( 'dinkycal-admin-categories', DINKYCAL_URL . 'assets/css/admin-categories.css', array(), EventMetabox::asset_version( 'assets/css/admin-categories.css' ) );
		wp_enqueue_script( 'dinkycal-admin-categories', DINKYCAL_URL . 'assets/js/admin-categories.js', array( 'jquery', 'admin-tags' ), EventMetabox::asset_version( 'assets/js/admin-categories.js' ), true );

		$list_url = add_query_arg(
			array(
				'taxonomy'  => $name,
				'post_type' => EventPostType::NAME,
			),
			admin_url( 'edit-tags.php' )
		);

		wp_localize_script(
			'dinkycal-admin-categories',
			'dinkycalCategories',
			array(
				'mode'    => $this->adding() ? 'add' : 'list',
				'title'   => $taxonomy->labels->add_new_item,
				'addUrl'  => add_query_arg( 'dinkycal_add', '1', $list_url ),
				'listUrl' => $list_url,
				'back'    => TagTaxonomy::NAME === $name ? __( '← All tags', 'dinkycal' ) : __( '← All categories', 'dinkycal' ),
			)
		);
	}
}
