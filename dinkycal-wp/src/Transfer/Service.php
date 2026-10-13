<?php
/**
 * Export and import operations, shared by the admin page and WP-CLI (one implementation).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

use Dinkycal\WP\Feeds\IcalEvent;
use Dinkycal\WP\Feeds\IcalWriter;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Thin orchestration; the logic lives in {@see Exporter}, {@see Importer} and {@see ArchiveReader}.
 */
final class Service {

	/**
	 * Write a JSON export.
	 *
	 * @param string $target_path Target file.
	 * @param bool   $compat      Compatibility mode for DinkyCal (Joomla).
	 * @return array{categories: int, venues: int, events: int, images: int, missing: int, skipped: int}
	 * @throws \RuntimeException On failure.
	 */
	public static function export_json( string $target_path, bool $compat = true ): array {
		return ( new Exporter( $compat ) )->export( $target_path, false );
	}

	/**
	 * Write a ZIP export with the images.
	 *
	 * @param string $target_path Target file.
	 * @param bool   $compat      Compatibility mode for DinkyCal (Joomla).
	 * @return array{categories: int, venues: int, events: int, images: int, missing: int, skipped: int}
	 * @throws \RuntimeException On failure.
	 */
	public static function export_zip( string $target_path, bool $compat = true ): array {
		return ( new Exporter( $compat ) )->export( $target_path, true );
	}

	/**
	 * Write an iCalendar file: published events only (the same writer as the feed).
	 *
	 * @param string $target_path   Target file.
	 * @param string $scope         `upcoming` or `all`.
	 * @param string $category_slug Category slug, empty for all.
	 * @return array{events: int}
	 * @throws \RuntimeException If the file cannot be written.
	 */
	public static function export_ics( string $target_path, string $scope = 'all', string $category_slug = '' ): array {
		$today  = Time::today();
		$events = array();

		foreach ( Posts::all( EventPostType::NAME ) as $post ) {
			if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
				continue;
			}

			$meta = EventMeta::get( $post->ID );

			if ( '' === $meta['date_from'] || ( 'upcoming' === $scope && $meta['date_to'] < $today ) ) {
				continue;
			}

			if ( '' !== $category_slug && ! has_term( $category_slug, CategoryTaxonomy::NAME, $post ) ) {
				continue;
			}

			$events[] = IcalEvent::data( $post );
		}

		usort(
			$events,
			static fn ( array $a, array $b ): int => array( $a['date_from'], $a['time_from'] ) <=> array( $b['date_from'], $b['time_from'] )
		);

		$text = IcalWriter::calendar(
			$events,
			sprintf(
				/* translators: %s: site name */
				__( '%s – Events', 'dinkycal' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			),
			DINKYCAL_VERSION,
			strtoupper( substr( get_locale(), 0, 2 ) )
		);

		if ( false === @file_put_contents( $target_path, $text, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
			/* translators: %s: file name */
			throw new \RuntimeException( sprintf( __( 'The file %s could not be written.', 'dinkycal' ), basename( $target_path ) ) );
		}

		return array( 'events' => count( $events ) );
	}

	/**
	 * Check (dry run) or import a file.
	 *
	 * @param string $path    JSON or ZIP file.
	 * @param bool   $dry_run Only report what would happen.
	 * @return array<string, mixed> The import result, see {@see Report}.
	 * @throws \RuntimeException If the file is not a usable export.
	 */
	public static function import( string $path, bool $dry_run ): array {
		$storage = Storage::default();
		$storage->ensure();

		$archive = new ArchiveReader( $path );
		$archive->open();

		try {
			return ( new Importer( $storage->directory() ) )->apply( $archive, $dry_run );
		} finally {
			$archive->close();
		}
	}
}
