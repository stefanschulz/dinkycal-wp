<?php
/**
 * Writes everything the plugin holds (categories, venues, events - always complete) in the DinkyCal exchange format.
 *
 * Ported from DinkyCal (Joomla), `Exporter`, format `dinkycal-export` version 1.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\Tags;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Venues\Position;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * A plain JSON file, or a ZIP archive with the same `dinkycal.json` plus the featured images of the events
 * under `media/<portable path>`. Relations use the ids of the export itself (an event's `category_id` and
 * `venue_id` point at entries of the same file); the importer maps them.
 *
 * Fields DinkyCal does not know go into `ext` of each event. In compatibility mode (default) everything
 * DinkyCal needs is also written in its own terms: `postponed` becomes `changed` (the original stays in
 * `ext.notice`), `links[0]` also goes into `link`, and a club event without a category gets the club category.
 */
final class Exporter {

	public const FORMAT         = 'dinkycal-export';
	public const FORMAT_VERSION = 1;
	public const JSON_NAME      = 'dinkycal.json';
	public const MEDIA_FOLDER   = 'media/';

	/**
	 * Folder of the venue map pictures inside the ZIP.
	 */
	public const MAP_FOLDER = 'maps/';

	private const DINKYCAL_NOTICES = array( 'cancelled', 'soldout', 'changed' );

	/**
	 * Constructor.
	 *
	 * @param bool $compat Compatibility mode (see class description).
	 */
	public function __construct( private readonly bool $compat = true ) {
	}

	/**
	 * The images the events use and what is known about them on disk.
	 *
	 * `files` = portable paths of files that exist, `missing` = portable paths without a file, `skipped` =
	 * values that cannot travel (outside the uploads folder, SVG, odd names), `size` = bytes of the files.
	 *
	 * @return array{files: array<string, array{abs: string, size: int}>, missing: list<string>, skipped: list<string>, size: int}
	 */
	public function inventory(): array {
		$uploads = wp_get_upload_dir();
		$base    = realpath( (string) $uploads['basedir'] );
		$result  = array(
			'files'   => array(),
			'missing' => array(),
			'skipped' => array(),
			'size'    => 0,
		);

		foreach ( $this->event_ids() as $event_id ) {
			$attached = $this->attached_file( $event_id );

			if ( '' === $attached ) {
				continue;
			}

			$path = MediaPath::from_attached_file( $attached );

			if ( null === $path ) {
				$result['skipped'][] = $attached;

				continue;
			}

			if ( isset( $result['files'][ $path ] ) || in_array( $path, $result['missing'], true ) ) {
				continue;
			}

			$real = false === $base ? false : realpath( $base . '/' . $attached );

			// realpath() resolves symlinks: a link pointing out of the uploads folder must not be followed.
			if ( false === $real || ! is_file( $real ) || ! str_starts_with( $real, $base . DIRECTORY_SEPARATOR ) ) {
				$result['missing'][] = $path;

				continue;
			}

			$size                     = (int) filesize( $real );
			$result['files'][ $path ] = array(
				'abs'  => $real,
				'size' => $size,
			);
			$result['size']          += $size;
		}

		return $result;
	}

	/**
	 * Write the export to a file.
	 *
	 * @param string $target_path Target file.
	 * @param bool   $with_images Write a ZIP archive with the images.
	 * @return array{categories: int, venues: int, events: int, images: int, missing: int, skipped: int}
	 * @throws \RuntimeException When the file cannot be written or the ZIP extension is missing.
	 */
	public function export( string $target_path, bool $with_images ): array {
		if ( $with_images && ! class_exists( \ZipArchive::class ) ) {
			throw new \RuntimeException( __( 'The PHP zip extension is not available on this server.', 'dinkycal' ) );
		}

		$data      = $this->build_data();
		$inventory = $with_images ? $this->inventory() : null;

		if ( null !== $inventory ) {
			$data['media']         = array();
			$data['media_missing'] = $inventory['missing'];

			foreach ( $inventory['files'] as $path => $file ) {
				$data['media'][] = array(
					'path'   => $path,
					'size'   => $file['size'],
					'sha256' => hash_file( 'sha256', $file['abs'] ),
				);
			}
		}

		// Map pictures travel next to the images, outside the media manifest.
		$maps = array();

		if ( null !== $inventory ) {
			foreach ( $data['venues'] as $index => $venue ) {
				$path = Position::image_path( (int) $venue['id'] );

				if ( '' !== $path ) {
					$entry                                 = self::MAP_FOLDER . basename( $path );
					$data['venues'][ $index ]['map_image'] = $entry;
					$maps[ $entry ]                        = $path;
				}
			}
		}

		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );

		if ( false === $json ) {
			throw new \RuntimeException( __( 'The export could not be encoded.', 'dinkycal' ) );
		}

		if ( null === $inventory ) {
			if ( false === @file_put_contents( $target_path, $json, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
				/* translators: %s: file path */
				throw new \RuntimeException( sprintf( __( 'The file %s could not be written.', 'dinkycal' ), basename( $target_path ) ) );
			}
		} else {
			$this->write_zip( $target_path, $json, $inventory['files'], $maps );
		}

		return array(
			'categories' => count( $data['categories'] ),
			'venues'     => count( $data['venues'] ),
			'events'     => count( $data['events'] ),
			'images'     => null === $inventory ? 0 : count( $inventory['files'] ),
			'missing'    => null === $inventory ? 0 : count( $inventory['missing'] ),
			'skipped'    => null === $inventory ? 0 : count( $inventory['skipped'] ),
		);
	}

	/**
	 * The export document without the media section.
	 *
	 * @return array<string, mixed>
	 */
	public function build_data(): array {
		$club_alias = (string) Settings::get( 'map_category_to_club' );
		$categories = array();
		$club_id    = null;
		$terms      = get_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);

		foreach ( is_array( $terms ) ? $terms : array() as $index => $term ) {
			$categories[] = array(
				'id'          => (int) $term->term_id,
				'title'       => self::plain( $term->name ),
				'alias'       => $term->slug,
				'description' => $term->description,
				'published'   => 1,
				'ordering'    => $index + 1,
				'created'     => null,
				'modified'    => null,
			);

			if ( '' !== $club_alias && $term->slug === $club_alias ) {
				$club_id = (int) $term->term_id;
			}
		}

		$tags      = array();
		$tag_terms = get_terms(
			array(
				'taxonomy'   => TagTaxonomy::NAME,
				'hide_empty' => false,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);

		foreach ( is_array( $tag_terms ) ? $tag_terms : array() as $term ) {
			$tags[] = array(
				'id'          => (int) $term->term_id,
				'title'       => self::plain( $term->name ),
				'alias'       => $term->slug,
				'description' => $term->description,
			);
		}

		$venues = array();

		foreach ( Posts::all( VenuePostType::NAME ) as $index => $venue ) {
			$venues[] = array(
				'id'          => $venue->ID,
				'title'       => self::plain( $venue->post_title ),
				'alias'       => $venue->post_name,
				'address'     => VenueRepository::address_of( $venue->ID ),
				'lat'         => Position::of( $venue->ID )['lat'] ?? null,
				'lon'         => Position::of( $venue->ID )['lon'] ?? null,
				'map_zoom'    => Position::of( $venue->ID )['zoom'] ?? null,
				'description' => self::clean_html( $venue->post_content ),
				'published'   => self::state( $venue->post_status ),
				'ordering'    => $index + 1,
				'created'     => self::stamp( $venue->post_date_gmt ),
				'modified'    => self::stamp( $venue->post_modified_gmt ),
			);
		}

		$events = array();

		foreach ( Posts::all( EventPostType::NAME ) as $event ) {
			$events[] = $this->event_row( $event, $club_id );
		}

		return array(
			'format'            => self::FORMAT,
			'format_version'    => self::FORMAT_VERSION,
			'generator'         => 'dinkycal-wp',
			'component_version' => DINKYCAL_VERSION,
			'exported_at'       => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'categories'        => $categories,
			'tags'              => $tags,
			'venues'            => $venues,
			'events'            => $events,
		);
	}

	/**
	 * One event of the export.
	 *
	 * @param \WP_Post $event   Event.
	 * @param int|null $club_id ID of the club category, if it exists.
	 * @return array<string, mixed>
	 */
	private function event_row( \WP_Post $event, ?int $club_id ): array {
		$meta    = EventMeta::get( $event->ID );
		$club    = Tags::is_club( $event->ID );
		$terms   = wp_get_object_terms( $event->ID, CategoryTaxonomy::NAME, array( 'fields' => 'ids' ) );
		$tag_ids = wp_get_object_terms( $event->ID, TagTaxonomy::NAME, array( 'fields' => 'ids' ) );
		$cat     = is_array( $terms ) && isset( $terms[0] ) ? (int) $terms[0] : null;

		// Joomla has no "club" flag: club events live in the club category there.
		if ( $this->compat && $club && null === $cat && null !== $club_id ) {
			$cat = $club_id;
		}

		$notice      = (string) $meta['notice'];
		$notice_text = (string) $meta['notice_text'];
		$ext_notice  = '';

		if ( $this->compat && '' !== $notice && ! in_array( $notice, self::DINKYCAL_NOTICES, true ) ) {
			// DinkyCal knows three notices; show "changed" there but keep the wording and the original type.
			$ext_notice = $notice;
			$notice     = 'changed';

			if ( '' === $notice_text ) {
				$notice_text = \Dinkycal\WP\Meta\Notice::badge_text( $ext_notice );
			}
		}

		$links  = $meta['links'];
		$ticket = '' !== $meta['ticket_url'] ? array(
			'label' => $meta['ticket_label'],
			'url'   => $meta['ticket_url'],
		) : null;
		$ext    = array(
			'performers' => $meta['performers'],
			'price'      => $meta['price'],
			'ticket'     => $ticket,
			'links'      => $links,
			'club_event' => $club,
		);

		if ( '' !== $ext_notice ) {
			$ext['notice'] = $ext_notice;
		}

		if ( '' !== $meta['price_amount'] ) {
			$ext['price_amount'] = $meta['price_amount'];
		}

		$attached = $this->attached_file( $event->ID );
		$image    = '' !== $attached ? (string) MediaPath::from_attached_file( $attached ) : '';

		return array(
			'id'          => $event->ID,
			'title'       => self::plain( $event->post_title ),
			'alias'       => $event->post_name,
			'category_id' => $cat,
			'venue_id'    => $meta['venue_id'] > 0 ? $meta['venue_id'] : null,
			'date_from'   => '' !== $meta['date_from'] ? $meta['date_from'] : null,
			'date_to'     => '' !== $meta['date_to'] ? $meta['date_to'] : null,
			'time_from'   => self::time( $meta['time_from'] ),
			'time_to'     => self::time( $meta['time_to'] ),
			'description' => self::clean_html( $event->post_content ),
			'image'       => $image,
			'location'    => $meta['location'],
			'address'     => $meta['address'],
			'link'        => isset( $links[0] ) ? $links[0]['url'] : '',
			'notice'      => $notice,
			'notice_text' => $notice_text,
			'tour'        => $meta['tour'],
			'tag_ids'     => is_array( $tag_ids ) ? array_map( 'intval', $tag_ids ) : array(),
			'published'   => self::state( $event->post_status ),
			'ordering'    => 0,
			'created'     => self::stamp( $event->post_date_gmt ),
			'modified'    => self::stamp( $event->post_modified_gmt ),
			'ext'         => $ext,
		);
	}

	/**
	 * IDs of all events.
	 *
	 * @return int[]
	 */
	private function event_ids(): array {
		return array_map( static fn ( \WP_Post $post ): int => $post->ID, Posts::all( EventPostType::NAME ) );
	}

	/**
	 * The `_wp_attached_file` value of an event's featured image, empty when there is none.
	 *
	 * @param int $event_id Event ID.
	 */
	private function attached_file( int $event_id ): string {
		$thumbnail = (int) get_post_meta( $event_id, '_thumbnail_id', true );

		return $thumbnail > 0 ? (string) get_post_meta( $thumbnail, '_wp_attached_file', true ) : '';
	}

	/**
	 * Plain text of an HTML-escaped title or name (WordPress stores `&amp;`).
	 *
	 * @param string $value Value.
	 */
	private static function plain( string $value ): string {
		return html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Post content without the block comments (`<!-- wp:paragraph -->`), so other systems get clean HTML.
	 *
	 * @param string $content Post content.
	 */
	private static function clean_html( string $content ): string {
		return trim( (string) preg_replace( '/<!--\s*\/?wp:[^>]*-->\s*/', '', $content ) );
	}

	/**
	 * DinkyCal state: 1 published, 0 unpublished, -2 trashed.
	 *
	 * @param string $status Post status.
	 */
	private static function state( string $status ): int {
		return match ( $status ) {
			'publish', 'future' => 1,
			'trash'             => -2,
			default             => 0,
		};
	}

	/**
	 * `HH:MM:SS` for an `HH:MM` time, null when empty.
	 *
	 * @param string $time Time.
	 */
	private static function time( string $time ): ?string {
		return '' === $time ? null : $time . ':00';
	}

	/**
	 * A GMT datetime, null for placeholders.
	 *
	 * @param string $mysql_gmt GMT datetime.
	 */
	private static function stamp( string $mysql_gmt ): ?string {
		return '' === $mysql_gmt || str_starts_with( $mysql_gmt, '0000-00-00' ) ? null : $mysql_gmt;
	}

	/**
	 * Write the ZIP archive.
	 *
	 * @param string                                       $target_path Target file.
	 * @param string                                       $json        JSON document.
	 * @param array<string, array{abs: string, size: int}> $files       Images by portable path.
	 * @param array<string, string>                        $maps        Map pictures: archive entry => file.
	 * @throws \RuntimeException On failure.
	 */
	private function write_zip( string $target_path, string $json, array $files, array $maps ): void {
		$zip = new \ZipArchive();

		if ( true !== $zip->open( $target_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			/* translators: %s: file name */
			throw new \RuntimeException( sprintf( __( 'The archive %s could not be created.', 'dinkycal' ), basename( $target_path ) ) );
		}

		$zip->addFromString( self::JSON_NAME, $json );

		foreach ( $files as $path => $file ) {
			$entry = self::MEDIA_FOLDER . $path;

			$zip->addFile( $file['abs'], $entry );
			// Photos are compressed already; deflating them again only burns CPU.
			$zip->setCompressionName( $entry, \ZipArchive::CM_STORE );
		}

		foreach ( $maps as $entry => $path ) {
			$zip->addFile( $path, $entry );
			$zip->setCompressionName( $entry, \ZipArchive::CM_STORE );
		}

		// The archive is really written on close(); false means e.g. a full disk.
		if ( ! $zip->close() ) {
			@unlink( $target_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

			/* translators: %s: file name */
			throw new \RuntimeException( sprintf( __( 'The archive %s could not be written.', 'dinkycal' ), basename( $target_path ) ) );
		}
	}
}
