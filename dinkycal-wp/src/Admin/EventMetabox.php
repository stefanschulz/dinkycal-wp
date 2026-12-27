<?php
/**
 * Event form: tabs below the title, boxes in the sidebar, saving and screen assets.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\Frontend\Slugs;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\Meta\Notice;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Tours\Tours;

defined( 'ABSPATH' ) || exit;

/**
 * Editing UI for the event fields (classic edit screen).
 */
final class EventMetabox {

	private const NONCE_ACTION = 'dinkycal_save_event';
	private const NONCE_FIELD  = 'dinkycal_event_nonce';
	private const FORM_KEY     = 'dinkycal';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes_' . EventPostType::NAME, array( $this, 'add_metabox' ) );
		add_action( 'edit_form_after_title', array( $this, 'render' ) );
		// The description sits inside a tab: WordPress's sticky toolbar (grey, for a full-page editor) does not fit there.
		add_filter( 'wp_editor_expand', static fn ( bool $expand, string $type ): bool => EventPostType::NAME === $type ? false : $expand, 10, 2 );
		add_action( 'save_post_' . EventPostType::NAME, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Boxes of the right column. The other fields follow the title (see render()), with the description among them.
	 */
	public function add_metabox(): void {
		add_meta_box( 'dinkycal_category', __( 'Category', 'dinkycal' ), array( $this, 'render_classification' ), EventPostType::NAME, 'side', 'high' );
		add_meta_box( 'dinkycal_notice', __( 'Notice', 'dinkycal' ), array( $this, 'render_notice' ), EventPostType::NAME, 'side', 'default' );
		remove_meta_box( 'postcustom', EventPostType::NAME, 'normal' );
		// The box only: the author is still recorded, and Quick Edit can change it.
		remove_meta_box( 'authordiv', EventPostType::NAME, 'normal' );
		// The editor is placed in the first tab instead.
		remove_post_type_support( EventPostType::NAME, 'editor' );
	}

	/**
	 * Load the admin CSS/JS on the event edit screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen || EventPostType::NAME !== $screen->post_type ) {
			return;
		}

				wp_enqueue_style( 'dinkycal-admin', DINKYCAL_URL . 'assets/css/admin.css', array(), self::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'dinkycal-venue-picker', DINKYCAL_URL . 'assets/js/venue-picker.js', array(), self::asset_version( 'assets/js/venue-picker.js' ), true );
		wp_localize_script(
			'dinkycal-venue-picker',
			'dinkycalVenuePicker',
			array(
				'none'      => __( '— none (use the free text below) —', 'dinkycal' ),
				/* translators: %d: number of venues */
				'found'     => __( '%d venues found', 'dinkycal' ),
				'foundOne'  => __( '1 venue found', 'dinkycal' ),
				'foundNone' => __( 'No venue found', 'dinkycal' ),
				'error'     => __( 'The venue could not be saved. Please try again.', 'dinkycal' ),
				'needName'  => __( 'Please enter a name for the venue.', 'dinkycal' ),
			)
		);
		wp_enqueue_script( 'dinkycal-admin-event', DINKYCAL_URL . 'assets/js/admin-event.js', array(), self::asset_version( 'assets/js/admin-event.js' ), true );
		wp_localize_script(
			'dinkycal-admin-event',
			'dinkycalEvent',
			array(
				'cancelledHint' => __( 'The event stays visible and is marked as cancelled.', 'dinkycal' ),
			)
		);
	}

	/**
	 * Cache-busting version from the file's modification time.
	 *
	 * @param string $relative_path Path inside the plugin folder.
	 */
	public static function asset_version( string $relative_path ): string {
		$mtime = @filemtime( DINKYCAL_DIR . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- missing file falls back to the plugin version.

		return false !== $mtime ? (string) $mtime : DINKYCAL_VERSION;
	}

	/**
	 * Tabs below the title: details with the description, venue, tour.
	 *
	 * @param \WP_Post $post Event.
	 */
	public function render( \WP_Post $post ): void {
		if ( EventPostType::NAME !== $post->post_type ) {
			return;
		}

		$meta = EventMeta::get( $post->ID );
		$tabs = array(
			'details' => __( 'Details', 'dinkycal' ),
			'venue'   => __( 'Venue', 'dinkycal' ),
			'tour'    => __( 'Tour', 'dinkycal' ),
		);

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		echo '<div class="dinkycal-box"><nav class="nav-tab-wrapper" data-dinkycal-tabs>';

		foreach ( $tabs as $id => $label ) {
			printf( '<a class="nav-tab" id="dinkycal-tabname-%1$s" href="#dinkycal-tab-%1$s">%2$s</a>', esc_attr( $id ), esc_html( $label ) );
		}

		echo '</nav><div class="dinkycal-fields">';

		echo '<div class="dinkycal-tab" id="dinkycal-tab-details">';
		echo '<p class="description">' . esc_html__( 'The publication date in the sidebar is not the date of the event. Enter the date of the event here.', 'dinkycal' ) . '</p>';
		$this->render_when( $meta );
		$this->render_links( $meta );
		$this->section_start( __( 'Description', 'dinkycal' ) );
		wp_editor( $post->post_content, 'content', array( 'textarea_rows' => 12 ) );
		$this->section_end();
		echo '</div>';

		echo '<div class="dinkycal-tab" id="dinkycal-tab-venue">';
		$this->render_where( $meta );
		echo '</div>';

		echo '<div class="dinkycal-tab" id="dinkycal-tab-tour">';
		$this->render_tour( $post, $meta );
		echo '</div></div></div>';
	}

	/**
	 * Section "When".
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	private function render_when( array $meta ): void {
		$this->section_start( __( 'When', 'dinkycal' ) );
		echo '<div class="dinkycal-row">';
		$this->input( 'date_from', __( 'Date from *', 'dinkycal' ), 'date', (string) $meta['date_from'], array( 'aria-required' => 'true' ) );
		$this->input( 'date_to', __( 'Date to', 'dinkycal' ), 'date', $meta['date_to'] === $meta['date_from'] ? '' : (string) $meta['date_to'] );
		$this->input( 'time_from', __( 'Start', 'dinkycal' ), 'time', (string) $meta['time_from'] );
		$this->input( 'time_to', __( 'End', 'dinkycal' ), 'time', (string) $meta['time_to'] );
		echo '</div>';
		$this->help( 'when', __( 'Date to only for multi-day events. Leave the times empty if they are not known yet.', 'dinkycal' ) );
		$this->section_end();
	}

	/**
	 * Section "Where".
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	private function render_where( array $meta ): void {
		$this->section_start( __( 'Where', 'dinkycal' ) );

		( new VenuePicker() )->render( self::FORM_KEY . '[venue_id]', (int) $meta['venue_id'], 'dinkycal-help-where' );

		echo '<div data-dinkycal-free-venue>';
		echo '<div class="dinkycal-row">';
		$this->input( 'location', __( 'Venue name (free text)', 'dinkycal' ), 'text', (string) $meta['location'], array( 'maxlength' => '255' ) );
		$this->input( 'address', __( 'Address (free text)', 'dinkycal' ), 'text', (string) $meta['address'], array( 'maxlength' => '255' ) );
		echo '</div>';
		echo '<p><button type="button" class="button" data-dinkycal-adopt-venue hidden>' . esc_html__( 'Use as venue', 'dinkycal' ) . '</button></p>';
		echo '</div>';
		$this->help( 'where', __( 'Reusing venues saves typing and avoids duplicates. The free text is only used if no venue is selected.', 'dinkycal' ) );
		$this->section_end();
	}

	/**
	 * Section "Link".
	 *
	 * @param array<string, mixed> $meta Event meta.
	 */
	private function render_links( array $meta ): void {
		/** @var list<array{label: string, url: string}> $links */
		$links = $meta['links'];
		$name  = self::FORM_KEY . '[links][0]';

		$this->section_start( __( 'Link', 'dinkycal' ) );
		echo '<div class="dinkycal-row">';
		printf(
			'<p class="dinkycal-field"><label>%1$s<input type="text" name="%2$s[label]" value="%3$s" maxlength="100"></label></p>',
			esc_html__( 'Link label', 'dinkycal' ),
			esc_attr( $name ),
			esc_attr( $links[0]['label'] ?? '' )
		);
		printf(
			'<p class="dinkycal-field"><label>%1$s<input type="text" inputmode="url" name="%2$s[url]" value="%3$s"></label></p>',
			esc_html__( 'Link address', 'dinkycal' ),
			esc_attr( $name ),
			esc_attr( $links[0]['url'] ?? '' )
		);
		echo '</div>';
		$this->help( 'links', __( 'Organizer, artists, programme or tickets. Only http:// and https:// addresses.', 'dinkycal' ) );
		$this->section_end();
	}

	/**
	 * Box "Category".
	 *
	 * @param \WP_Post $post Event.
	 */
	public function render_classification( \WP_Post $post ): void {
		$terms    = get_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
			)
		);
		$assigned = wp_get_object_terms( $post->ID, CategoryTaxonomy::NAME, array( 'fields' => 'ids' ) );
		$current  = is_array( $assigned ) && isset( $assigned[0] ) ? (int) $assigned[0] : 0;

		echo '<div class="dinkycal-fields">';

		echo '<p class="dinkycal-field"><label for="dinkycal-category">' . esc_html__( 'Category *', 'dinkycal' ) . '</label>';
		echo '<select id="dinkycal-category" name="' . esc_attr( self::FORM_KEY ) . '[category]" aria-required="true">';
		echo '<option value="0">' . esc_html__( '— none —', 'dinkycal' ) . '</option>';

		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				printf(
					'<option value="%1$d"%2$s>%3$s</option>',
					(int) $term->term_id,
					selected( $current, $term->term_id, false ),
					esc_html( $term->name )
				);
			}
		}

		echo '</select></p>';

		$this->help( 'tags', __( 'Tags (for example "Club" or "Open air") are entered in the "Tags" box.', 'dinkycal' ) );
		echo '</div>';
	}

	/**
	 * Section "Notice".
	 *
	 * @param \WP_Post $post Event.
	 */
	public function render_notice( \WP_Post $post ): void {
		$meta = EventMeta::get( $post->ID );

		echo '<div class="dinkycal-fields">';

		echo '<p class="dinkycal-field"><label for="dinkycal-notice">' . esc_html__( 'Notice for visitors', 'dinkycal' ) . '</label>';
		echo '<select id="dinkycal-notice" name="' . esc_attr( self::FORM_KEY ) . '[notice]" aria-describedby="dinkycal-help-notice" data-dinkycal-notice>';
		echo '<option value="">' . esc_html__( 'No notice', 'dinkycal' ) . '</option>';

		foreach ( Notice::types() as $type => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $type ),
				selected( $meta['notice'], $type, false ),
				esc_html( $label )
			);
		}

		echo '</select></p>';

		echo '<div data-dinkycal-notice-text>';
		$this->input( 'notice_text', __( 'Own notice text (optional)', 'dinkycal' ), 'text', (string) $meta['notice_text'], array( 'maxlength' => '100' ) );
		echo '</div>';
		$this->help( 'notice', __( 'The event stays visible, with a coloured notice.', 'dinkycal' ) );
		echo '</div>';
	}

	/**
	 * Section "Tour": join an existing tour, start a new one or leave it; lists the other dates.
	 *
	 * @param \WP_Post             $post Event.
	 * @param array<string, mixed> $meta Event meta.
	 */
	private function render_tour( \WP_Post $post, array $meta ): void {
		$current = (string) $meta['tour'];
		$tours   = Tours::options();

		$this->section_start( __( 'Tour', 'dinkycal' ) );

		echo '<p class="dinkycal-field"><label for="dinkycal-tour">' . esc_html__( 'Part of a tour', 'dinkycal' ) . '</label>';
		echo '<select id="dinkycal-tour" name="' . esc_attr( self::FORM_KEY ) . '[tour_choice]" aria-describedby="dinkycal-help-tour">';
		echo '<option value="">' . esc_html__( 'Not part of a tour', 'dinkycal' ) . '</option>';

		if ( '' === $current ) {
			echo '<option value="new">' . esc_html__( 'Start a new tour with this event', 'dinkycal' ) . '</option>';
		}

		foreach ( $tours as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $label ) );
		}

		echo '</select></p>';
		$this->help( 'tour', __( 'A tour groups the same programme on several dates, for example in different cities. The detail page then lists the other dates. To leave a tour, choose "Not part of a tour".', 'dinkycal' ) );

		if ( '' !== $current ) {
			$others = new \WP_Query(
				array_merge(
					EventQuery::args(
						array(
							'scope'       => EventQuery::SCOPE_ALL,
							'tour'        => $current,
							'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
						)
					),
					array(
						'post__not_in'   => array( $post->ID ),
						'posts_per_page' => 30,
						'no_found_rows'  => true,
					)
				)
			);

			if ( $others->have_posts() ) {
				echo '<p class="dinkycal-field"><strong>' . esc_html__( 'Other dates of this tour', 'dinkycal' ) . '</strong></p><ul class="dinkycal-tour-dates">';

				foreach ( $others->posts as $other ) {
					if ( $other instanceof \WP_Post ) {
						$date = (string) get_post_meta( $other->ID, Fields::key( 'date_from' ), true );
						printf(
							'<li>%1$s <a href="%2$s">%3$s</a></li>',
							esc_html( $date ),
							esc_url( (string) get_edit_post_link( $other->ID, 'raw' ) ),
							esc_html( get_the_title( $other ) )
						);
					}
				}

				echo '</ul>';
			}
		}

		$this->section_end();
	}

	/**
	 * Save the metabox values (only for real form submissions: nonce, no autosave, no revision, permission).
	 *
	 * Quick edit and bulk edit do not send the nonce, so they never touch the event meta.
	 *
	 * @param int      $post_id Event ID.
	 * @param \WP_Post $post    Event.
	 */
	public function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Sanitized field by field in Validation::validate().
		$form = isset( $_POST[ self::FORM_KEY ] ) && is_array( $_POST[ self::FORM_KEY ] ) ? wp_unslash( $_POST[ self::FORM_KEY ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$raw = array();

		foreach ( array( 'date_from', 'date_to', 'time_from', 'time_to', 'venue_id', 'location', 'address', 'links', 'notice', 'notice_text' ) as $field ) {
			$raw[ $field ] = $form[ $field ] ?? ( 'links' === $field ? array() : '' );
		}

		if ( isset( $form['tour_choice'] ) && is_string( $form['tour_choice'] ) ) {
			$choice      = $form['tour_choice'];
			$raw['tour'] = 'new' === $choice ? Tours::new_key() : $choice;
		}

		$result = Validation::validate( $raw );

		EventMeta::save( $post_id, $result['values'] );
		Notices::add_all( $result['messages'] );

		$category = isset( $form['category'] ) ? absint( $form['category'] ) : 0;

		if ( 0 === $category || term_exists( $category, CategoryTaxonomy::NAME ) ) {
			wp_set_object_terms( $post_id, 0 === $category ? array() : array( $category ), CategoryTaxonomy::NAME );
		}

		Slugs::apply_date_suffix( $post_id );
		$this->enforce_requirements_for_publishing( $post_id, $post, (string) ( $result['values']['date_from'] ?? '' ) );
	}

	/**
	 * Move a published event without a start date back to draft; the same for a newly published one
	 * without a category. An older event without a category stays online and gets a reminder.
	 *
	 * @param int      $post_id   Event ID.
	 * @param \WP_Post $post      Event.
	 * @param string   $date_from Validated start date.
	 */
	private function enforce_requirements_for_publishing( int $post_id, \WP_Post $post, string $date_from ): void {
		$just_published = PublishGuard::take_publication( $post_id );

		if ( ! in_array( get_post_status( $post_id ), array( 'publish', 'future', 'private' ), true ) ) {
			return;
		}

		if ( '' === $date_from ) {
			$this->revert_to_draft( $post_id, __( 'Please enter a date. The event was saved as a draft.', 'dinkycal' ) );
		} elseif ( ! PublishGuard::has_category( $post_id ) ) {
			if ( $just_published ) {
				$this->revert_to_draft( $post_id, __( 'Please choose a category. The event was saved as a draft.', 'dinkycal' ) );
			} else {
				Notices::add( 'warning', __( 'This event has no category. Please choose one.', 'dinkycal' ) );
			}
		}
	}

	/**
	 * Set an event back to draft and say why.
	 *
	 * @param int    $post_id Event ID.
	 * @param string $message Error message.
	 */
	private function revert_to_draft( int $post_id, string $message ): void {
		remove_action( 'save_post_' . EventPostType::NAME, array( $this, 'save' ), 10 );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);
		add_action( 'save_post_' . EventPostType::NAME, array( $this, 'save' ), 10, 2 );

		Notices::add( 'error', $message );
	}

	/**
	 * Start a section.
	 *
	 * @param string $title Section title.
	 */
	private function section_start( string $title ): void {
		echo '<section class="dinkycal-section"><h3>' . esc_html( $title ) . '</h3>';
	}

	/**
	 * End a section.
	 */
	private function section_end(): void {
		echo '</section>';
	}

	/**
	 * Help text referenced by `aria-describedby`.
	 *
	 * @param string $id   Suffix of the element ID.
	 * @param string $text Help text.
	 */
	private function help( string $id, string $text ): void {
		echo '<p class="description" id="dinkycal-help-' . esc_attr( $id ) . '">' . esc_html( $text ) . '</p>';
	}

	/**
	 * A labelled input.
	 *
	 * @param string               $field Field name.
	 * @param string               $label Label.
	 * @param string               $type  Input type.
	 * @param string               $value Value.
	 * @param array<string,string> $attrs Extra attributes.
	 */
	private function input( string $field, string $label, string $type, string $value, array $attrs = array() ): void {
		$extra = '';

		foreach ( $attrs as $name => $attr_value ) {
			$extra .= ' ' . esc_attr( $name ) . '="' . esc_attr( $attr_value ) . '"';
		}

		printf(
			'<p class="dinkycal-field"><label for="dinkycal-%1$s">%2$s</label><input type="%3$s" id="dinkycal-%1$s" name="%4$s[%1$s]" value="%5$s"%6$s></p>',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( self::FORM_KEY ),
			esc_attr( $value ),
			$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
		);
	}
}
