<?php
/**
 * Applies an export (see Exporter) to this site.
 *
 * Ported from DinkyCal (Joomla), `Importer`, with the WordPress specifics of the specification (06).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

use Dinkycal\WP\Frontend\Slugs;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Notice;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\Tags;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Time;
use Dinkycal\WP\Venues\Position;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * It only ever ADDS: a category with the same alias, a venue with the same name and address, or an event
 * with the same title, dates, start time and place is taken to be the one already here and is left alone, so
 * importing the same file twice - or a file from this very site - creates nothing new. Everything read from
 * the file is validated and re-filtered as if it came from a form; images are restored into the media library
 * under their original path unless a different file is already there, in which case the new one gets a name
 * derived from its checksum.
 *
 * With `$dry_run` nothing is written (not even images), but everything is checked, so the result says what a
 * real run would do - including damaged or oversized images.
 */
final class Importer {

	/**
	 * Venue names that are not places (no address worth keeping): such events get a free-text location.
	 */
	public const PLACEHOLDER_PLACES = array( 'online', 'diverse', 'youtube', 'twitch', 'stream', 'livestream', 'zoom', 'tba', 'tbd', 'various' );

	/**
	 * Image restore results by portable path.
	 *
	 * @var array<string, array{status: string, attachment: int, reason: string, tmp: string, path: string}>
	 */
	private array $media = array();

	/**
	 * Counter for the placeholder IDs of a dry run.
	 *
	 * @var int
	 */
	private int $virtual_id = 0;

	/**
	 * Identifier of the file's origin, kept as `source_id` of the created events.
	 *
	 * @var string
	 */
	private string $source = '';

	/**
	 * Constructor.
	 *
	 * @param string $work_dir Writable folder for temporary files.
	 */
	public function __construct( private readonly string $work_dir ) {
	}

	/**
	 * Check (dry run) or import an archive.
	 *
	 * @param ArchiveReader $archive Opened archive.
	 * @param bool          $dry_run Only report what would happen.
	 * @return array<string, mixed> The result, see {@see Report}.
	 */
	public function apply( ArchiveReader $archive, bool $dry_run ): array {
		$data = $archive->data();

		$result = array(
			'dry_run'            => $dry_run,
			'source'             => array(
				'component_version' => (string) ( $data['component_version'] ?? '' ),
				'exported_at'       => (string) ( $data['exported_at'] ?? '' ),
				'categories'        => count( $data['categories'] ),
				'venues'            => count( $data['venues'] ),
				'events'            => count( $data['events'] ),
				'has_images'        => $archive->has_images(),
			),
			'categories_created' => 0,
			'categories_reused'  => 0,
			'tags_created'       => 0,
			'tags_reused'        => 0,
			'venues_created'     => 0,
			'venues_reused'      => 0,
			'venues_as_text'     => 0,
			'events_created'     => 0,
			'events_existing'    => 0,
			'images_written'     => 0,
			'images_identical'   => 0,
			'images_renamed'     => 0,
			'images_failed'      => 0,
			'images_unavailable' => 0,
			'errors'             => array(),
			'warnings'           => array(),
		);

		$this->media      = array();
		$this->virtual_id = 0;
		$this->source     = 'dinkycal:' . substr( sha1( (string) ( $data['exported_at'] ?? '' ) . '|' . (string) ( $data['component_version'] ?? '' ) ), 0, 8 );

		$category_ids       = $this->import_categories( $data['categories'], $dry_run, $result );
		$tag_slugs          = $this->import_tags( isset( $data['tags'] ) && is_array( $data['tags'] ) ? $data['tags'] : array(), $dry_run, $result );
		$venue_ids          = $this->import_venues( $data['venues'], $archive, $dry_run, $result );
		$known              = $this->load_event_keys();
		$club_alias         = (string) Settings::get( 'map_category_to_club' );
		$category_by_export = $this->export_category_aliases( $data['categories'] );

		foreach ( $data['events'] as $row ) {
			$id    = is_array( $row ) ? $this->int( $row['id'] ?? 0 ) : 0;
			$title = is_array( $row ) ? trim( $this->str( $row['title'] ?? '' ) ) : '';

			try {
				if ( ! is_array( $row ) ) {
					throw new \RuntimeException( __( 'Not an event record.', 'dinkycal' ) );
				}

				$this->import_event( $row, $category_ids, $venue_ids, $tag_slugs, $category_by_export, $club_alias, $known, $archive, $dry_run, $result );
			} catch ( \Throwable $e ) {
				$result['errors'][] = array(
					'id'     => $id,
					'title'  => $title,
					'detail' => $e->getMessage(),
				);
			}
		}

		if ( ! $dry_run ) {
			/**
			 * Fires after an import has run.
			 *
			 * @param array<string, mixed> $result Import result (counts, warnings, errors).
			 */
			do_action( 'dinkycal_after_import', $result );
		}

		return $result;
	}

	/**
	 * Tags: same alias = same tag; returns the slug of every tag of the file by its export ID.
	 *
	 * @param array<int|string, mixed> $rows    Tag records (section `tags`, optional).
	 * @param bool                     $dry_run Dry run.
	 * @param array<string, mixed>     $result  Result (by reference).
	 * @return array<int, string>
	 */
	private function import_tags( array $rows, bool $dry_run, array &$result ): array {
		$slugs   = array();
		$planned = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$export_id = $this->int( $row['id'] ?? 0 );
			$title     = mb_substr( trim( sanitize_text_field( $this->str( $row['title'] ?? '' ) ) ), 0, 100 );
			$alias     = '' !== trim( $this->str( $row['alias'] ?? '' ) ) ? $this->str( $row['alias'] ) : $title;
			$slug      = mb_substr( sanitize_title( $alias ), 0, 190 );

			if ( '' === $slug ) {
				$this->warn( $result, 'tag_skipped', $export_id, $title, '' );

				continue;
			}

			$slugs[ $export_id ] = $slug;

			if ( isset( $planned[ $slug ] ) || null !== term_exists( $slug, TagTaxonomy::NAME ) ) {
				if ( ! isset( $planned[ $slug ] ) ) {
					++$result['tags_reused'];
				}

				$planned[ $slug ] = true;

				continue;
			}

			$planned[ $slug ] = true;
			++$result['tags_created'];

			if ( $dry_run ) {
				continue;
			}

			$term = wp_insert_term( '' !== $title ? $title : $slug, TagTaxonomy::NAME, array( 'slug' => $slug ) );

			if ( is_wp_error( $term ) ) {
				--$result['tags_created'];
				$result['errors'][] = array(
					'id'     => $export_id,
					'title'  => $title,
					'detail' => $term->get_error_message(),
				);
			}
		}

		return $slugs;
	}

	/**
	 * Alias of every category of the file by its export ID (needed to recognise the club category).
	 *
	 * @param array<int|string, mixed> $rows Category records.
	 * @return array<int, string>
	 */
	private function export_category_aliases( array $rows ): array {
		$aliases = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$title = trim( $this->str( $row['title'] ?? '' ) );
				$alias = '' !== trim( $this->str( $row['alias'] ?? '' ) ) ? $this->str( $row['alias'] ) : $title;

				$aliases[ $this->int( $row['id'] ?? 0 ) ] = sanitize_title( $alias );
			}
		}

		return $aliases;
	}

	/**
	 * Categories: same alias = same category.
	 *
	 * @param array<int|string, mixed> $rows    Category records.
	 * @param bool                     $dry_run Dry run.
	 * @param array<string, mixed>     $result  Result (by reference).
	 * @return array<int, int> Export ID => local ID (negative in a dry run for new records).
	 */
	private function import_categories( array $rows, bool $dry_run, array &$result ): array {
		$by_alias = array();
		$terms    = get_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
			)
		);

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$by_alias[ mb_strtolower( $term->slug ) ] = (int) $term->term_id;
		}

		$ids = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$export_id = $this->int( $row['id'] ?? 0 );
			$title     = mb_substr( trim( sanitize_text_field( $this->str( $row['title'] ?? '' ) ) ), 0, 200 );

			if ( '' === $title ) {
				$this->warn( $result, 'category_skipped', $export_id, '', '' );

				continue;
			}

			$alias = trim( $this->str( $row['alias'] ?? '' ) ) !== '' ? $this->str( $row['alias'] ) : $title;
			$alias = mb_substr( sanitize_title( $alias ), 0, 190 );
			$key   = mb_strtolower( $alias );

			if ( isset( $by_alias[ $key ] ) ) {
				$ids[ $export_id ] = $by_alias[ $key ];
				++$result['categories_reused'];

				continue;
			}

			++$result['categories_created'];

			if ( $dry_run ) {
				$ids[ $export_id ] = --$this->virtual_id;
				$by_alias[ $key ]  = $this->virtual_id;

				continue;
			}

			$term = wp_insert_term(
				$title,
				CategoryTaxonomy::NAME,
				array(
					'slug'        => $alias,
					'description' => wp_kses_post( $this->str( $row['description'] ?? '' ) ),
				)
			);

			if ( is_wp_error( $term ) ) {
				--$result['categories_created'];
				$result['errors'][] = array(
					'id'     => $export_id,
					'title'  => $title,
					'detail' => $term->get_error_message(),
				);

				continue;
			}

			$ids[ $export_id ] = (int) $term['term_id'];
			$by_alias[ $key ]  = (int) $term['term_id'];
		}

		return $ids;
	}

	/**
	 * Position and map picture of a venue the import has just created; an existing venue is never changed.
	 *
	 * @param int                  $post_id Venue ID.
	 * @param string               $title   Venue name.
	 * @param array<string, mixed> $row     Venue record.
	 * @param ArchiveReader        $archive Archive with the map pictures.
	 * @param array<string, mixed> $result  Result (by reference).
	 */
	private function import_position( int $post_id, string $title, array $row, ArchiveReader $archive, array &$result ): void {
		$position = Position::parse( $row['lat'] ?? null, $row['lon'] ?? null, $row['map_zoom'] ?? null );

		if ( null !== $position ) {
			Position::save( $post_id, $position );
		}

		$entry = $this->str( $row['map_image'] ?? '' );

		if ( '' === $entry || ! $archive->has_images() ) {
			return;
		}

		$bytes = $archive->map_picture( $entry );

		if ( null === $bytes || ! Position::save_image( $post_id, $bytes ) ) {
			$this->warn( $result, 'map_picture_dropped', $post_id, $title, $entry );
		}
	}

	/**
	 * Venues: same name and address = same venue. Placeholders ("Online", "Diverse") and venues without an
	 * address are not created; their events get the name as a free-text location.
	 *
	 * @param array<int|string, mixed> $rows    Venue records.
	 * @param ArchiveReader            $archive Archive with the map pictures.
	 * @param bool                     $dry_run Dry run.
	 * @param array<string, mixed>     $result  Result (by reference).
	 * @return array<int, int|string> Export ID => local ID (int, negative in a dry run) or the name as free text (string).
	 */
	private function import_venues( array $rows, ArchiveReader $archive, bool $dry_run, array &$result ): array {
		$by_key = array();

		foreach ( VenueRepository::all() as $venue ) {
			$by_key[ $this->venue_key( $venue['title'], $venue['address'] ) ] = $venue['id'];
		}

		$ids = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$export_id = $this->int( $row['id'] ?? 0 );
			$title     = mb_substr( trim( sanitize_text_field( $this->str( $row['title'] ?? '' ) ) ), 0, 200 );
			$address   = mb_substr( trim( sanitize_text_field( $this->str( $row['address'] ?? '' ) ) ), 0, 255 );

			if ( '' === $title ) {
				$this->warn( $result, 'venue_skipped', $export_id, '', '' );

				continue;
			}

			if ( '' === $address || in_array( mb_strtolower( $title ), self::PLACEHOLDER_PLACES, true ) ) {
				$ids[ $export_id ] = $title;
				++$result['venues_as_text'];

				continue;
			}

			$key = $this->venue_key( $title, $address );

			if ( isset( $by_key[ $key ] ) ) {
				$ids[ $export_id ] = $by_key[ $key ];
				++$result['venues_reused'];

				continue;
			}

			++$result['venues_created'];

			if ( $dry_run ) {
				$ids[ $export_id ] = --$this->virtual_id;
				$by_key[ $key ]    = $this->virtual_id;

				continue;
			}

			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => VenuePostType::NAME,
						'post_status'  => $this->post_status( $row['published'] ?? 0 ),
						'post_title'   => $title,
						'post_name'    => sanitize_title( $this->str( $row['alias'] ?? '' ) ),
						'post_content' => wp_kses_post( $this->str( $row['description'] ?? '' ) ),
					)
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				--$result['venues_created'];
				$result['errors'][] = array(
					'id'     => $export_id,
					'title'  => $title,
					'detail' => $post_id->get_error_message(),
				);

				continue;
			}

			update_post_meta( $post_id, VenueRepository::ADDRESS_META, $address );
			// After the address: a change of the address drops the position.
			$this->import_position( (int) $post_id, $title, $row, $archive, $result );

			$ids[ $export_id ] = (int) $post_id;
			$by_key[ $key ]    = (int) $post_id;
		}

		return $ids;
	}

	/**
	 * Keys of all events that exist (any status): what makes an event "the same one".
	 *
	 * @return array<string, true>
	 */
	private function load_event_keys(): array {
		$keys = array();

		foreach ( Posts::all( EventPostType::NAME ) as $post ) {
			$meta = EventMeta::get( $post->ID );

			$keys[ $this->event_key( html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $meta['date_from'], $meta['date_to'], $meta['time_from'], $meta['venue_id'], $meta['location'] ) ] = true;
		}

		return $keys;
	}

	/**
	 * Import one event.
	 *
	 * @param array<string, mixed>     $row                Event record.
	 * @param array<int, int>          $category_ids       Export category ID => local ID.
	 * @param array<int, int|string>   $venue_ids          Export venue ID => local ID or free-text name.
	 * @param array<int, string>       $tag_slugs          Export tag ID => slug.
	 * @param array<int, string>       $category_aliases   Export category ID => alias.
	 * @param string                   $club_alias         Alias of the club category.
	 * @param array<string, true>      $known              Keys of known events (by reference).
	 * @param ArchiveReader            $archive            Archive.
	 * @param bool                     $dry_run            Dry run.
	 * @param array<string, mixed>     $result             Result (by reference).
	 * @throws \RuntimeException If the event cannot be imported.
	 */
	private function import_event( array $row, array $category_ids, array $venue_ids, array $tag_slugs, array $category_aliases, string $club_alias, array &$known, ArchiveReader $archive, bool $dry_run, array &$result ): void {
		$id    = $this->int( $row['id'] ?? 0 );
		$title = mb_substr( trim( sanitize_text_field( $this->str( $row['title'] ?? '' ) ) ), 0, 255 );

		if ( '' === $title ) {
			throw new \RuntimeException( __( 'The event has no title.', 'dinkycal' ) );
		}

		$date_from = $this->date( $row['date_from'] ?? null );

		if ( null === $date_from ) {
			throw new \RuntimeException( __( 'The start date is missing or not a valid YYYY-MM-DD date.', 'dinkycal' ) );
		}

		$date_to = $this->date( $row['date_to'] ?? null ) ?? $date_from;

		if ( $date_to < $date_from ) {
			throw new \RuntimeException( __( 'The end date lies before the start date.', 'dinkycal' ) );
		}

		$time_from = $this->time( $row['time_from'] ?? null, $id, $title, $result );
		$time_to   = $this->time( $row['time_to'] ?? null, $id, $title, $result );

		if ( '' !== $time_to && '' === $time_from ) {
			$this->warn( $result, 'time_dropped', $id, $title, $time_to );
			$time_to = '';
		}

		$ext = isset( $row['ext'] ) && is_array( $row['ext'] ) ? $row['ext'] : array();

		// Category and venue.
		$category_id    = null;
		$category_alias = '';

		if ( isset( $row['category_id'] ) ) {
			$export_category = $this->int( $row['category_id'] );
			$category_id     = $category_ids[ $export_category ] ?? null;
			$category_alias  = $category_aliases[ $export_category ] ?? '';

			if ( null === $category_id ) {
				$this->warn( $result, 'category_unknown', $id, $title, (string) $row['category_id'] );
			}
		}

		$venue_id = 0;
		$location = mb_substr( trim( sanitize_text_field( $this->str( $row['location'] ?? '' ) ) ), 0, 255 );
		$address  = mb_substr( trim( sanitize_text_field( $this->str( $row['address'] ?? '' ) ) ), 0, 255 );

		if ( isset( $row['venue_id'] ) ) {
			$mapped = $venue_ids[ $this->int( $row['venue_id'] ) ] ?? null;

			if ( is_string( $mapped ) ) {
				// A placeholder or a venue without address: only the name travels, as free text.
				$location = '' !== $location ? $location : $mapped;
			} elseif ( null === $mapped ) {
				$this->warn( $result, 'venue_unknown', $id, $title, (string) $row['venue_id'] );
			} else {
				$venue_id = $mapped;
			}
		}

		$key = $this->event_key( $title, $date_from, $date_to, $time_from, max( 0, $venue_id ), $venue_id > 0 ? '' : $location );

		if ( isset( $known[ $key ] ) ) {
			++$result['events_existing'];

			return;
		}

		// Links: the old single `link` becomes the first info link, unless the extension has its own list.
		$links = array();

		if ( isset( $ext['links'] ) && is_array( $ext['links'] ) ) {
			$dropped = false;
			$links   = Validation::links( $ext['links'], $dropped );

			if ( $dropped ) {
				$this->warn( $result, 'link_dropped', $id, $title, __( 'some info links', 'dinkycal' ) );
			}
		} else {
			$link = trim( $this->str( $row['link'] ?? '' ) );

			if ( '' !== $link ) {
				$checked = Validation::url( $link );

				if ( '' === $checked || false === filter_var( $checked, FILTER_VALIDATE_URL ) ) {
					$this->warn( $result, 'link_dropped', $id, $title, $link );
				} else {
					$links[] = array(
						'label' => __( 'Website', 'dinkycal' ),
						'url'   => $checked,
					);
				}
			}
		}

		$ticket_label = '';
		$ticket_url   = '';

		if ( isset( $ext['ticket'] ) && is_array( $ext['ticket'] ) ) {
			$ticket_url   = Validation::url( $this->str( $ext['ticket']['url'] ?? '' ), true );
			$ticket_label = Validation::text( $ext['ticket']['label'] ?? '', 60 );

			if ( '' === $ticket_url && '' !== trim( $this->str( $ext['ticket']['url'] ?? '' ) ) ) {
				$this->warn( $result, 'link_dropped', $id, $title, $this->str( $ext['ticket']['url'] ) );
			}
		}

		// Notice: the extension carries the original type (e.g. "postponed" that DinkyCal shows as "changed").
		$notice     = $this->str( $row['notice'] ?? '' );
		$ext_notice = $this->str( $ext['notice'] ?? '' );

		if ( '' !== $ext_notice && Notice::is_valid( $ext_notice ) ) {
			$notice = $ext_notice;
		}

		if ( '' !== $notice && ! Notice::is_valid( $notice ) ) {
			$this->warn( $result, 'notice_dropped', $id, $title, $notice );
			$notice = '';
		}

		$notice_text = '' === $notice ? '' : mb_substr( trim( sanitize_text_field( $this->str( $row['notice_text'] ?? '' ) ) ), 0, 100 );

		// DinkyCal shows a "changed" notice for what was a "postponed" one here and carries the default wording of
		// the original type as text; that default is not an own text.
		if ( '' !== $ext_notice && Notice::is_valid( $ext_notice ) && Notice::badge_text( $ext_notice ) === $notice_text ) {
			$notice_text = '';
		}

		// Club flag: explicit in the extension, otherwise derived from the club category.
		$club = isset( $ext['club_event'] ) ? Validation::bool( $ext['club_event'] ) : ( '' !== $club_alias && $category_alias === $club_alias );

		// Tags: the section `tags` of the file, plus the club tag from the older ways to say "club event".
		$event_tags = array();

		foreach ( isset( $row['tag_ids'] ) && is_array( $row['tag_ids'] ) ? $row['tag_ids'] : array() as $tag_id ) {
			if ( isset( $tag_slugs[ $this->int( $tag_id ) ] ) ) {
				$event_tags[] = $tag_slugs[ $this->int( $tag_id ) ];
			} else {
				$this->warn( $result, 'tag_unknown', $id, $title, $this->str( $tag_id ) );
			}
		}

		if ( $club ) {
			$event_tags[] = Tags::club_slug();
		}

		$event_tags = array_values( array_unique( $event_tags ) );

		$tour = Validation::tour( $this->str( $row['tour'] ?? '' ) );

		if ( '' === $tour && '' !== trim( $this->str( $row['tour'] ?? '' ) ) ) {
			$this->warn( $result, 'tour_dropped', $id, $title, $this->str( $row['tour'] ) );
		}

		$state  = $this->post_status( $row['published'] ?? 0 );
		$values = array(
			'date_from'    => $date_from,
			'date_to'      => $date_to,
			'time_from'    => $time_from,
			'time_to'      => $time_to,
			'venue_id'     => $venue_id,
			'location'     => $venue_id > 0 ? '' : $location,
			'address'      => $venue_id > 0 ? '' : $address,
			'performers'   => Validation::text( $ext['performers'] ?? '', 500 ),
			'price'        => Validation::text( $ext['price'] ?? '', 120 ),
			'price_amount' => Validation::amount( $ext['price_amount'] ?? '' ),
			'ticket_label' => $ticket_label,
			'ticket_url'   => $ticket_url,
			'links'        => $links,
			'notice'       => $notice,
			'notice_text'  => $notice_text,
			'tour'         => $tour,
			'source_id'    => $this->source . ':' . $id,
		);

		$image = $this->plan_image( $this->str( $row['image'] ?? '' ), $id, $title, $archive, $dry_run, $result );

		if ( ! $dry_run ) {
			$this->create_event( $row, $title, $state, $values, $category_id, $event_tags, $image );
		}

		$known[ $key ] = true;
		++$result['events_created'];
	}

	/**
	 * Create the event post with its meta, category and image.
	 *
	 * @param array<string, mixed>                              $row         Event record.
	 * @param string                                            $title       Title.
	 * @param string                                            $state       Post status.
	 * @param array<string, mixed>                              $values      Meta values.
	 * @param int|null                                          $category_id Local category ID.
	 * @param list<string>                                      $tags        Tag slugs.
	 * @param array{attachment: int, tmp: string, path: string} $image Planned image.
	 * @throws \RuntimeException On failure (the half-created event is removed).
	 */
	private function create_event( array $row, string $title, string $state, array $values, ?int $category_id, array $tags, array $image ): void {
		$post = array(
			'post_type'    => EventPostType::NAME,
			'post_status'  => $state,
			'post_title'   => $title,
			'post_name'    => sanitize_title( $this->str( $row['alias'] ?? '' ) ),
			'post_content' => wp_kses_post( $this->str( $row['description'] ?? '' ) ),
			'post_author'  => get_current_user_id(),
		);

		$created = $this->date_time( $row['created'] ?? null );

		if ( null !== $created && $created <= gmdate( 'Y-m-d H:i:s' ) ) {
			$post['post_date_gmt'] = $created;
			$post['post_date']     = get_date_from_gmt( $created );
		}

		$post_id = wp_insert_post( wp_slash( $post ), true );

		if ( is_wp_error( $post_id ) ) {
			throw new \RuntimeException( $post_id->get_error_message() );
		}

		try {
			EventMeta::save( $post_id, $values );

			if ( null !== $category_id && $category_id > 0 ) {
				wp_set_object_terms( $post_id, array( $category_id ), CategoryTaxonomy::NAME );
			}

			if ( array() !== $tags ) {
				if ( in_array( Tags::club_slug(), $tags, true ) ) {
					Tags::ensure_club_tag();
				}

				wp_set_object_terms( $post_id, $tags, TagTaxonomy::NAME );
			}

			$attachment = $this->materialize_image( $image, $post_id );

			if ( $attachment > 0 ) {
				set_post_thumbnail( $post_id, $attachment );
			}

			Slugs::apply_date_suffix( $post_id );
		} catch ( \Throwable $e ) {
			wp_delete_post( $post_id, true );

			throw new \RuntimeException( $e->getMessage(), 0, $e );
		}
	}

	/**
	 * Decide what happens with an image: only a safe path below `images/`, restored from the archive where needed.
	 *
	 * `attachment` is an existing media item to reuse, or 0; `tmp` is a verified temporary file to import (or empty).
	 *
	 * @param string               $value   Image field value.
	 * @param int                  $id      Export ID of the event.
	 * @param string               $title   Event title.
	 * @param ArchiveReader        $archive Archive.
	 * @param bool                 $dry_run Dry run.
	 * @param array<string, mixed> $result  Result (by reference).
	 * @return array{attachment: int, tmp: string, path: string}
	 */
	private function plan_image( string $value, int $id, string $title, ArchiveReader $archive, bool $dry_run, array &$result ): array {
		$none  = array(
			'attachment' => 0,
			'tmp'        => '',
			'path'       => '',
		);
		$value = trim( $value );

		if ( '' === $value ) {
			return $none;
		}

		$path = MediaPath::from_image_field( $value );

		if ( null === $path ) {
			$this->warn( $result, 'image_dropped', $id, $title, $value );

			return $none;
		}

		$restored = $archive->has_images() ? $this->restore_image( $archive, $path, $dry_run, $result ) : array(
			'status'     => 'absent',
			'attachment' => 0,
			'reason'     => '',
			'tmp'        => '',
			'path'       => $path,
		);

		if ( 'failed' === $restored['status'] ) {
			$this->warn( $result, 'image_dropped', $id, $title, $path . ' (' . $restored['reason'] . ')' );

			return $none;
		}

		if ( 'renamed' === $restored['status'] ) {
			$this->warn( $result, 'image_renamed', $id, $title, $path . ' → ' . $restored['path'] );
		}

		if ( 'absent' === $restored['status'] ) {
			// Not part of the archive: usable only if the media library already has this file.
			$existing = $this->attachment_for( MediaPath::to_attached_file( $path ) );

			if ( 0 === $existing ) {
				++$result['images_unavailable'];
				$this->warn( $result, 'image_unavailable', $id, $title, $path );

				return $none;
			}

			return array_merge( $none, array( 'attachment' => $existing ) );
		}

		return array(
			'attachment' => $restored['attachment'],
			'tmp'        => $restored['tmp'],
			'path'       => $restored['path'],
		);
	}

	/**
	 * Check one image of the archive and prepare it. The result is cached per path.
	 *
	 * Status: `written` (new file), `identical` (already in the media library), `renamed` (a different file was
	 * there; this one gets a checksum in its name), `failed`, or `absent` (not in the archive).
	 *
	 * @param ArchiveReader        $archive Archive.
	 * @param string               $path    Portable path.
	 * @param bool                 $dry_run Dry run.
	 * @param array<string, mixed> $result  Result (by reference).
	 * @return array{status: string, attachment: int, reason: string, tmp: string, path: string}
	 */
	private function restore_image( ArchiveReader $archive, string $path, bool $dry_run, array &$result ): array {
		if ( isset( $this->media[ $path ] ) ) {
			$cached = $this->media[ $path ];

			return array(
				'status'     => $cached['status'],
				'attachment' => $cached['attachment'],
				'reason'     => $cached['reason'],
				'tmp'        => $cached['tmp'] ?? '',
				'path'       => $cached['path'] ?? $path,
			);
		}

		if ( ! isset( $archive->media()[ $path ] ) ) {
			return $this->remember(
				$path,
				array(
					'status'     => 'absent',
					'attachment' => 0,
					'reason'     => '',
					'tmp'        => '',
					'path'       => $path,
				)
			);
		}

		$fail = function ( string $reason ) use ( $path, &$result ): array {
			++$result['images_failed'];

			return $this->remember(
				$path,
				array(
					'status'     => 'failed',
					'attachment' => 0,
					'reason'     => $reason,
					'tmp'        => '',
					'path'       => $path,
				)
			);
		};

		$tmp = rtrim( $this->work_dir, '/\\' ) . '/import-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
		$sha = $archive->extract_image( $path, $tmp );

		if ( null === $sha ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

			return $fail( __( 'unreadable or too large', 'dinkycal' ) );
		}

		if ( $sha !== $archive->media()[ $path ]['sha256'] ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

			return $fail( __( 'checksum mismatch', 'dinkycal' ) );
		}

		if ( false === @getimagesize( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

			return $fail( __( 'not a valid image', 'dinkycal' ) );
		}

		$final    = $path;
		$existing = $this->attachment_for( MediaPath::to_attached_file( $path ) );

		if ( $existing > 0 ) {
			$file = get_attached_file( $existing );

			if ( is_string( $file ) && is_file( $file ) && hash_file( 'sha256', $file ) === $sha ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
				++$result['images_identical'];

				return $this->remember(
					$path,
					array(
						'status'     => 'identical',
						'attachment' => $existing,
						'reason'     => '',
						'tmp'        => '',
						'path'       => $path,
					)
				);
			}

			// A different file is already there - never overwrite, keep both.
			$info  = pathinfo( $path );
			$final = $info['dirname'] . '/' . $info['filename'] . '-' . substr( $sha, 0, 8 ) . '.' . ( $info['extension'] ?? '' );

			if ( null === MediaPath::normalize( $final ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

				return $fail( __( 'unusable file name', 'dinkycal' ) );
			}

			$again = $this->attachment_for( MediaPath::to_attached_file( $final ) );

			if ( $again > 0 ) {
				$file = get_attached_file( $again );

				@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

				if ( is_string( $file ) && is_file( $file ) && hash_file( 'sha256', $file ) === $sha ) {
					++$result['images_identical'];

					return $this->remember(
						$path,
						array(
							'status'     => 'renamed',
							'attachment' => $again,
							'reason'     => '',
							'tmp'        => '',
							'path'       => $final,
						)
					);
				}

				return $fail( __( 'name collision', 'dinkycal' ) );
			}
		}

		if ( $dry_run ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
			$tmp = '';
		}

		$status = $final === $path ? 'written' : 'renamed';

		++$result[ 'written' === $status ? 'images_written' : 'images_renamed' ];

		return $this->remember(
			$path,
			array(
				'status'     => $status,
				'attachment' => 0,
				'reason'     => '',
				'tmp'        => $tmp,
				'path'       => $final,
			)
		);
	}

	/**
	 * Cache a restore result.
	 *
	 * @param string                                                                              $path   Portable path.
	 * @param array{status: string, attachment: int, reason: string, tmp: string, path: string} $entry Result.
	 * @return array{status: string, attachment: int, reason: string, tmp: string, path: string}
	 */
	private function remember( string $path, array $entry ): array {
		$this->media[ $path ] = $entry;

		return $entry;
	}

	/**
	 * Turn a planned image into a media item: reuse an existing one, or sideload the verified temporary file.
	 * The file lands in the folder of its portable path (so the path survives an export/import round trip).
	 *
	 * @param array{attachment: int, tmp: string, path: string} $image   Planned image.
	 * @param int                                                                $post_id Event the image belongs to.
	 * @return int Attachment ID, 0 for none.
	 */
	private function materialize_image( array $image, int $post_id ): int {
		if ( $image['attachment'] > 0 ) {
			return $image['attachment'];
		}

		if ( '' === $image['tmp'] || ! is_file( $image['tmp'] ) ) {
			// Imported for an earlier event of this run: reuse that media item.
			return isset( $this->media[ $image['path'] ] ) ? $this->media[ $image['path'] ]['attachment'] : 0;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$relative = MediaPath::to_attached_file( $image['path'] );
		$subdir   = '.' === dirname( $relative ) ? '' : '/' . dirname( $relative );
		$folder   = static function ( array $dirs ) use ( $subdir ): array {
			$dirs['subdir'] = $subdir;
			$dirs['path']   = $dirs['basedir'] . $subdir;
			$dirs['url']    = $dirs['baseurl'] . $subdir;

			return $dirs;
		};

		add_filter( 'upload_dir', $folder );

		try {
			$attachment = media_handle_sideload(
				array(
					'name'     => basename( $relative ),
					'tmp_name' => $image['tmp'],
				),
				$post_id
			);
		} finally {
			remove_filter( 'upload_dir', $folder );
			@unlink( $image['tmp'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( is_wp_error( $attachment ) ) {
			throw new \RuntimeException( $attachment->get_error_message() );
		}

		foreach ( $this->media as $key => $entry ) {
			if ( $entry['path'] === $image['path'] ) {
				$this->media[ $key ]['attachment'] = (int) $attachment;
				$this->media[ $key ]['tmp']        = '';
			}
		}

		return (int) $attachment;
	}

	/**
	 * Media item whose file has this path inside the uploads folder.
	 *
	 * @param string $attached_file Path relative to the uploads folder.
	 */
	private function attachment_for( string $attached_file ): int {
		global $wpdb;

		$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$attached_file
			)
		);

		return null === $id ? 0 : (int) $id;
	}

	/**
	 * Key of a venue: name and address, case-insensitive.
	 *
	 * @param string $title   Name.
	 * @param string $address Address.
	 */
	private function venue_key( string $title, string $address ): string {
		return mb_strtolower( trim( $title ) ) . '|' . mb_strtolower( trim( $address ) );
	}

	/**
	 * What makes an event "the same one": title, dates, start time, venue and location text. The venue and
	 * location keep two shows of the same name and time at different places apart.
	 *
	 * @param string $title     Title.
	 * @param string $date_from Start date.
	 * @param string $date_to   End date.
	 * @param string $time_from Start time (`HH:MM` or empty).
	 * @param int    $venue_id  Venue ID (0 = none).
	 * @param string $location  Free-text location.
	 */
	private function event_key( string $title, string $date_from, string $date_to, string $time_from, int $venue_id, string $location ): string {
		return mb_strtolower( trim( $title ) ) . '|' . $date_from . '|' . $date_to . '|' . substr( $time_from, 0, 5 ) . '|' . $venue_id . '|' . mb_strtolower( trim( $location ) );
	}

	/**
	 * DinkyCal state to post status.
	 *
	 * @param mixed $value State: 1, 0 or -2.
	 */
	private function post_status( mixed $value ): string {
		return match ( $this->int( $value ) ) {
			1       => 'publish',
			-2      => 'trash',
			default => 'draft',
		};
	}

	/**
	 * A valid `YYYY-MM-DD` date or null.
	 *
	 * @param mixed $value Value.
	 */
	private function date( mixed $value ): ?string {
		return is_string( $value ) && Time::is_valid_date( $value ) ? $value : null;
	}

	/**
	 * A valid `YYYY-MM-DD HH:MM:SS` datetime or null.
	 *
	 * @param mixed $value Value.
	 */
	private function date_time( mixed $value ): ?string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2}) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * `HH:MM` from a time value, empty when there is none; invalid values are dropped with a warning.
	 *
	 * @param mixed                $value  Value.
	 * @param int                  $id     Export ID.
	 * @param string               $title  Title.
	 * @param array<string, mixed> $result Result (by reference).
	 */
	private function time( mixed $value, int $id, string $title, array &$result ): string {
		if ( null === $value || '' === $value ) {
			return '';
		}

		$time = is_string( $value ) ? Validation::time( $value ) : '';

		if ( '' === $time ) {
			$this->warn( $result, 'time_dropped', $id, $title, is_scalar( $value ) ? (string) $value : '' );
		}

		return $time;
	}

	/**
	 * Add a warning.
	 *
	 * @param array<string, mixed> $result Result (by reference).
	 * @param string               $code   Warning code, see {@see Report}.
	 * @param int                  $id     Export ID.
	 * @param string               $title  Title.
	 * @param string               $detail Detail.
	 */
	private function warn( array &$result, string $code, int $id, string $title, string $detail ): void {
		$result['warnings'][ $code ][] = array(
			'id'     => $id,
			'title'  => $title,
			'detail' => $detail,
		);
	}

	/**
	 * An integer from a loose value.
	 *
	 * @param mixed $value Value.
	 */
	private function int( mixed $value ): int {
		return is_numeric( $value ) ? (int) $value : 0;
	}

	/**
	 * A string from a loose value.
	 *
	 * @param mixed $value Value.
	 */
	private function str( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
