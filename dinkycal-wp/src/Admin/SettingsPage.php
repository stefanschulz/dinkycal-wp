<?php
/**
 * Settings page (Events → Settings), built with the Settings API.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Around a dozen options, each with a help text, in the groups Display, Addresses, Map, Labels and Data.
 */
final class SettingsPage {

	public const SLUG  = 'dinkycal-settings';
	public const GROUP = 'dinkycal_settings_group';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Add the page below Events (administrators only).
	 */
	public function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . EventPostType::NAME,
			__( 'Settings', 'dinkycal' ),
			__( 'Settings', 'dinkycal' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Register the option, its sanitizer, sections and fields.
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		$sections = array(
			'display'   => __( 'Display', 'dinkycal' ),
			'addresses' => __( 'Addresses', 'dinkycal' ),
			'design'    => __( 'Design', 'dinkycal' ),
			'map'       => __( 'Map', 'dinkycal' ),
			'labels'    => __( 'Labels', 'dinkycal' ),
			'data'      => __( 'Data', 'dinkycal' ),
		);

		foreach ( $sections as $id => $title ) {
			add_settings_section( 'dinkycal_' . $id, $title, '__return_false', self::SLUG );
		}

		$this->field(
			'display',
			'default_scope',
			__( 'Default list', 'dinkycal' ),
			'select',
			__( 'Which events the list shows when nothing else is chosen.', 'dinkycal' ),
			array(
				'upcoming' => __( 'Upcoming events', 'dinkycal' ),
				'past'     => __( 'Past events (archive)', 'dinkycal' ),
			)
		);
		$this->field( 'display', 'per_page', __( 'Events per page', 'dinkycal' ), 'number', __( 'Between 1 and 100.', 'dinkycal' ) );
		$this->field( 'display', 'group_by_month', __( 'Group by month', 'dinkycal' ), 'checkbox', __( 'Show a heading for every month in the archive.', 'dinkycal' ) );
		$this->field( 'display', 'show_search', __( 'Search form', 'dinkycal' ), 'checkbox', __( 'Show the search field in the archive.', 'dinkycal' ) );
		$this->field( 'display', 'show_cancelled_in_lists', __( 'Cancelled events in lists', 'dinkycal' ), 'checkbox', __( 'Keep cancelled events visible (with their notice). Switch off to hide them from lists; their own page and the calendar feed still show them.', 'dinkycal' ) );
		$this->field( 'addresses', 'archive_slug', __( 'Address of the event list', 'dinkycal' ), 'text', __( 'For example "termine" gives /termine/. The addresses are updated when you save.', 'dinkycal' ) );
		$this->field( 'addresses', 'feed_slug', __( 'Name of the calendar feed', 'dinkycal' ), 'text', __( 'The iCalendar file below the event list address, for example feed.ics.', 'dinkycal' ) );
		$this->field( 'addresses', 'legacy_redirects', __( 'Redirect old addresses', 'dinkycal' ), 'checkbox', __( 'Send visitors of the old website addresses (/news/Termine.html, /news/Termine2024.html, /atom/Termine.xml) to the new event list, archive and feed.', 'dinkycal' ) );
		$this->field(
			'design',
			'skin',
			__( 'Appearance', 'dinkycal' ),
			'select',
			__( 'The basic style only arranges the content. "Schallwende" adds the look of the club website (light and dark); it uses the colours of the theme when the theme defines them.', 'dinkycal' ),
			array(
				'none'        => __( 'Basic (layout only)', 'dinkycal' ),
				'schallwende' => __( 'Schallwende', 'dinkycal' ),
			)
		);
		$this->field(
			'map',
			'map_search_url',
			__( 'Address search', 'dinkycal' ),
			'text',
			__( 'Service the venue form asks when "Find address" is pressed (a Nominatim search address, https). Leave empty to turn the search off.', 'dinkycal' )
		);
		$this->field(
			'map',
			'map_mode',
			__( 'Map', 'dinkycal' ),
			'select',
			__( 'The event page links to OpenStreetMap and can show the stored map picture of the venue. Nothing is loaded from OpenStreetMap until a visitor follows the link.', 'dinkycal' ),
			array(
				'picture' => __( 'Map picture and link', 'dinkycal' ),
				'link'    => __( 'Link only', 'dinkycal' ),
				'off'     => __( 'No map link', 'dinkycal' ),
			)
		);
		$this->field( 'labels', 'club_tag', __( 'Club tag', 'dinkycal' ), 'text', __( 'Address (slug) of the tag that stands for club events: the filter "Club events", the organizer in the structured data and the club category of exported files. Default: verein.', 'dinkycal' ) );
		$this->field( 'data', 'map_category_to_club', __( 'Club category', 'dinkycal' ), 'text', __( 'Address (slug) of the category that marks club events when importing. Leave empty to turn this off.', 'dinkycal' ) );
		$this->field( 'data', 'uninstall_delete_data', __( 'Delete data when uninstalling', 'dinkycal' ), 'checkbox', __( 'When the plugin is deleted, also delete all events, venues and categories. Off by default; use an export as a backup first.', 'dinkycal' ) );
	}

	/**
	 * Register one field.
	 *
	 * @param string                $section Section ID without prefix.
	 * @param string                $key     Settings key.
	 * @param string                $label   Label.
	 * @param string                $type    `text`, `number`, `checkbox` or `select`.
	 * @param string                $help    Help text.
	 * @param array<string, string> $options Options of a select.
	 */
	private function field( string $section, string $key, string $label, string $type, string $help, array $options = array() ): void {
		add_settings_field(
			'dinkycal_' . $key,
			$label,
			function () use ( $key, $type, $help, $options ): void {
				$this->render_field( $key, $type, $help, $options );
			},
			self::SLUG,
			'dinkycal_' . $section,
			'checkbox' === $type ? array() : array( 'label_for' => 'dinkycal-' . $key )
		);
	}

	/**
	 * Print one field.
	 *
	 * @param string                $key     Settings key.
	 * @param string                $type    Field type.
	 * @param string                $help    Help text.
	 * @param array<string, string> $options Options of a select.
	 */
	private function render_field( string $key, string $type, string $help, array $options ): void {
		$value   = Settings::get( $key );
		$name    = Settings::OPTION . '[' . $key . ']';
		$id      = 'dinkycal-' . $key;
		$help_id = $id . '-help';

		switch ( $type ) {
			case 'checkbox':
				printf(
					'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s aria-describedby="%4$s"> %5$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_attr( $help_id ),
					esc_html__( 'Yes', 'dinkycal' )
				);
				break;
			case 'select':
				printf( '<select id="%1$s" name="%2$s" aria-describedby="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $help_id ) );

				foreach ( $options as $option => $label ) {
					printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $option ), selected( $value, $option, false ), esc_html( $label ) );
				}

				echo '</select>';
				break;
			case 'number':
				printf( '<input type="number" min="1" max="100" class="small-text" id="%1$s" name="%2$s" value="%3$s" aria-describedby="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( is_scalar( $value ) ? (string) $value : '' ), esc_attr( $help_id ) );
				break;
			default:
				printf( '<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" aria-describedby="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( is_scalar( $value ) ? (string) $value : '' ), esc_attr( $help_id ) );
		}

		echo '<p class="description" id="' . esc_attr( $help_id ) . '">' . esc_html( $help ) . '</p>';
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Event settings', 'dinkycal' ) . '</h1>';

		// WordPress prints "Settings saved." itself only on pages of the Settings menu.
		settings_errors();

		$collision = self::address_collision();

		if ( '' !== $collision ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $collision ) . '</p></div>';
		}

		echo '<form action="options.php" method="post">';
		settings_fields( self::GROUP );
		do_settings_sections( self::SLUG );
		submit_button();
		echo '</form></div>';
	}

	/**
	 * A warning when a page already uses the address of the event list (the list wins, the page would be unreachable).
	 */
	public static function address_collision(): string {
		$slug = Settings::archive_slug();
		$page = get_page_by_path( $slug, OBJECT, 'page' );

		if ( null === $page || 'publish' !== $page->post_status ) {
			return '';
		}

		return sprintf(
			/* translators: 1: address, 2: page title */
			__( 'A page "%2$s" already uses the address /%1$s/. The event list takes that address, so the page can no longer be reached. Rename the page address or choose another address for the event list.', 'dinkycal' ),
			$slug,
			wp_strip_all_tags( $page->post_title )
		);
	}
}
