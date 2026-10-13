<?php
/**
 * WP-CLI commands: `wp dinkycal …`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Cli;

use Dinkycal\WP\Transfer\Report;
use Dinkycal\WP\Transfer\Service;
use Dinkycal\WP\Venues\Normalizer;
use Dinkycal\WP\Venues\VenueRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Manage DinkyCal WP events: export, import, sample data and venue checks. All commands use the same code as
 * the admin pages (no second implementation).
 */
final class Commands {

	/**
	 * Export all events, venues and categories.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Target file. Existing files are overwritten.
	 *
	 * [--format=<format>]
	 * : File format.
	 * ---
	 * default: json
	 * options:
	 *   - json
	 *   - ics
	 * ---
	 *
	 * [--images]
	 * : Write a ZIP archive with the featured images (format json only).
	 *
	 * [--no-compat]
	 * : Do not translate fields for DinkyCal (Joomla); write the plugin's own notice types.
	 *
	 * ## EXAMPLES
	 *
	 *     wp dinkycal export backup.json
	 *     wp dinkycal export backup.zip --images
	 *     wp dinkycal export termine.ics --format=ics
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function export( array $args, array $assoc_args ): void {
		$file   = $args[0];
		$format = (string) ( $assoc_args['format'] ?? 'json' );
		$compat = ! isset( $assoc_args['no-compat'] );

		try {
			if ( 'ics' === $format ) {
				$calendar = Service::export_ics( $file );

				\WP_CLI::success( sprintf( '%d events written to %s.', $calendar['events'], $file ) );

				return;
			}

			$counts = isset( $assoc_args['images'] ) ? Service::export_zip( $file, $compat ) : Service::export_json( $file, $compat );
		} catch ( \Throwable $e ) {
			\WP_CLI::error( $e->getMessage() );
		}

		\WP_CLI::success(
			sprintf(
				'%d categories, %d venues, %d events%s written to %s.',
				$counts['categories'],
				$counts['venues'],
				$counts['events'],
				isset( $assoc_args['images'] ) ? sprintf( ', %d images (%d missing)', $counts['images'], $counts['missing'] ) : '',
				$file
			)
		);
	}

	/**
	 * Import a DinkyCal JSON or ZIP file. Adds what is missing; never changes or deletes anything.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : JSON or ZIP file.
	 *
	 * [--dry-run]
	 * : Only report what would happen.
	 *
	 * ## EXAMPLES
	 *
	 *     wp dinkycal import backup.zip --dry-run
	 *     wp dinkycal import backup.zip
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function import( array $args, array $assoc_args ): void {
		$this->run_import( $args[0], isset( $assoc_args['dry-run'] ) );
	}

	/**
	 * Load the sample events of the plugin (development only).
	 *
	 * Imports `samples/beispieldaten-schallwende.json`: 15 events, 13 venues, 2 categories. Safe to repeat.
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function seed( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$this->run_import( DINKYCAL_DIR . 'samples/beispieldaten-schallwende.json', false );
	}

	/**
	 * List venues without events and possible duplicate venues.
	 *
	 * @subcommand check-venues
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function check_venues( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$venues = VenueRepository::all();
		$counts = VenueRepository::usage_counts( array_column( $venues, 'id' ) );
		$unused = array();
		$groups = array();

		foreach ( $venues as $venue ) {
			if ( 0 === ( $counts[ $venue['id'] ] ?? 0 ) ) {
				$unused[] = array(
					'ID'      => $venue['id'],
					'Venue'   => $venue['title'],
					'Address' => $venue['address'],
				);
			}

			$groups[ 'n:' . Normalizer::name( $venue['title'] ) ][] = $venue;

			if ( '' !== Normalizer::address( $venue['address'] ) ) {
				$groups[ 'a:' . Normalizer::address( $venue['address'] ) ][] = $venue;
			}
		}

		$duplicates = array();

		foreach ( $groups as $key => $members ) {
			if ( count( $members ) > 1 ) {
				foreach ( $members as $member ) {
					$duplicates[] = array(
						'Group'   => substr( $key, 2 ),
						'ID'      => $member['id'],
						'Venue'   => $member['title'],
						'Address' => $member['address'],
						'Events'  => $counts[ $member['id'] ] ?? 0,
					);
				}
			}
		}

		\WP_CLI::line( sprintf( '%d venues without events:', count( $unused ) ) );

		if ( array() !== $unused ) {
			\WP_CLI\Utils\format_items( 'table', $unused, array( 'ID', 'Venue', 'Address' ) );
		}

		\WP_CLI::line( sprintf( '%d venues that may be duplicates:', count( $duplicates ) ) );

		if ( array() !== $duplicates ) {
			\WP_CLI\Utils\format_items( 'table', $duplicates, array( 'Group', 'ID', 'Venue', 'Address', 'Events' ) );
		}
	}

	/**
	 * Run an import and print the report.
	 *
	 * @param string $file    File.
	 * @param bool   $dry_run Dry run.
	 */
	private function run_import( string $file, bool $dry_run ): void {
		if ( ! is_file( $file ) ) {
			\WP_CLI::error( sprintf( 'The file %s does not exist.', $file ) );
		}

		try {
			$result = Service::import( $file, $dry_run );
		} catch ( \Throwable $e ) {
			\WP_CLI::error( $e->getMessage() );
		}

		\WP_CLI::line( $dry_run ? 'Dry run - nothing was written.' : 'Import finished.' );

		foreach ( Report::summary( $result ) as $line ) {
			\WP_CLI::line( sprintf( '  %-62s %d', $line['label'], $line['value'] ) );
		}

		foreach ( Report::problems( $result ) as $row ) {
			\WP_CLI::warning( sprintf( '%s: %s %s%s', 'error' === $row['kind'] ? 'ERROR' : 'warning', $row['what'], $row['title'], '' !== $row['detail'] ? ' (' . $row['detail'] . ')' : '' ) );
		}

		if ( array() !== $result['errors'] ) {
			\WP_CLI::halt( 1 );
		}

		\WP_CLI::success( $dry_run ? 'Analysis done.' : 'Done.' );
	}
}
