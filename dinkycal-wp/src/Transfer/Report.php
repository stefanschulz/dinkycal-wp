<?php
/**
 * Human-readable form of an import result.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the result array of {@see Importer::apply()} into summary lines and a table of warnings and errors,
 * for the admin page, the CSV download and WP-CLI.
 */
final class Report {

	/**
	 * Explanation of each warning code.
	 *
	 * @return array<string, string>
	 */
	public static function warning_labels(): array {
		return array(
			'category_skipped'    => __( 'Category without a name skipped', 'dinkycal' ),
			'venue_skipped'       => __( 'Venue without a name skipped', 'dinkycal' ),
			'category_unknown'    => __( 'Category not found in the file; the event has none', 'dinkycal' ),
			'venue_unknown'       => __( 'Venue not found in the file; the event has no venue', 'dinkycal' ),
			'link_dropped'        => __( 'Link removed (only http:// and https:// addresses are allowed)', 'dinkycal' ),
			'notice_dropped'      => __( 'Unknown notice removed', 'dinkycal' ),
			'time_dropped'        => __( 'Invalid or unusable time removed', 'dinkycal' ),
			'tag_skipped'         => __( 'Tag without a name skipped', 'dinkycal' ),
			'tag_unknown'         => __( 'Tag not found in the file; the event does not get it', 'dinkycal' ),
			'tour_dropped'        => __( 'Tour key removed (only 1 to 32 letters and digits are allowed)', 'dinkycal' ),
			'image_dropped'       => __( 'Image not imported', 'dinkycal' ),
			'map_picture_dropped' => __( 'Map picture not imported', 'dinkycal' ),
			'image_renamed'       => __( 'A different image was already there: the new one got a name with a checksum', 'dinkycal' ),
			'image_unavailable'   => __( 'Image is not part of the archive and not in the media library', 'dinkycal' ),
		);
	}

	/**
	 * Summary lines: label and number.
	 *
	 * @param array<string, mixed> $result Import result.
	 * @return list<array{label: string, value: int}>
	 */
	public static function summary( array $result ): array {
		$rows = array(
			__( 'Categories created', 'dinkycal' )       => 'categories_created',
			__( 'Categories already there', 'dinkycal' ) => 'categories_reused',
			__( 'Tags created', 'dinkycal' )             => 'tags_created',
			__( 'Tags already there', 'dinkycal' )       => 'tags_reused',
			__( 'Venues created', 'dinkycal' )           => 'venues_created',
			__( 'Venues already there', 'dinkycal' )     => 'venues_reused',
			__( 'Venues turned into free text (placeholder or no address)', 'dinkycal' ) => 'venues_as_text',
			__( 'Events created', 'dinkycal' )           => 'events_created',
			__( 'Events already there (left alone)', 'dinkycal' ) => 'events_existing',
			__( 'Images added to the media library', 'dinkycal' ) => 'images_written',
			__( 'Images already there', 'dinkycal' )     => 'images_identical',
			__( 'Images stored under a new name', 'dinkycal' ) => 'images_renamed',
			__( 'Images that could not be imported', 'dinkycal' ) => 'images_failed',
			__( 'Images missing from the archive', 'dinkycal' ) => 'images_unavailable',
		);

		$lines = array();

		foreach ( $rows as $label => $key ) {
			$lines[] = array(
				'label' => $label,
				'value' => isset( $result[ $key ] ) && is_numeric( $result[ $key ] ) ? (int) $result[ $key ] : 0,
			);
		}

		return $lines;
	}

	/**
	 * The table of everything that needs a look: warnings (with their explanation) and errors.
	 *
	 * @param array<string, mixed> $result Import result.
	 * @return list<array{kind: string, what: string, id: int, title: string, detail: string}>
	 */
	public static function problems( array $result ): array {
		$labels = self::warning_labels();
		$rows   = array();

		foreach ( ( isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array() ) as $error ) {
			$rows[] = array(
				'kind'   => 'error',
				'what'   => __( 'Not imported', 'dinkycal' ),
				'id'     => (int) ( $error['id'] ?? 0 ),
				'title'  => (string) ( $error['title'] ?? '' ),
				'detail' => (string) ( $error['detail'] ?? '' ),
			);
		}

		foreach ( ( isset( $result['warnings'] ) && is_array( $result['warnings'] ) ? $result['warnings'] : array() ) as $code => $entries ) {
			foreach ( (array) $entries as $entry ) {
				$rows[] = array(
					'kind'   => 'warning',
					'what'   => $labels[ $code ] ?? (string) $code,
					'id'     => (int) ( $entry['id'] ?? 0 ),
					'title'  => (string) ( $entry['title'] ?? '' ),
					'detail' => (string) ( $entry['detail'] ?? '' ),
				);
			}
		}

		return $rows;
	}

	/**
	 * The report as CSV (UTF-8 with a byte order mark so spreadsheet programs open it correctly).
	 *
	 * @param array<string, mixed> $result Import result.
	 */
	public static function csv( array $result ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $handle ) {
			return '';
		}

		fputcsv( $handle, array( __( 'Type', 'dinkycal' ), __( 'What', 'dinkycal' ), __( 'ID in the file', 'dinkycal' ), __( 'Title', 'dinkycal' ), __( 'Detail', 'dinkycal' ) ), ';', '"', '\\' );

		foreach ( self::summary( $result ) as $line ) {
			fputcsv( $handle, array( 'summary', $line['label'], '', '', (string) $line['value'] ), ';', '"', '\\' );
		}

		foreach ( self::problems( $result ) as $row ) {
			fputcsv( $handle, array( $row['kind'], self::safe( $row['what'] ), (string) $row['id'], self::safe( $row['title'] ), self::safe( $row['detail'] ) ), ';', '"', '\\' );
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return "\xEF\xBB\xBF" . $csv;
	}

	/**
	 * Defuse spreadsheet formulas (`=`, `+`, `-`, `@` at the start of a cell) in text taken from an imported file.
	 *
	 * @param string $value Cell text.
	 */
	public static function safe( string $value ): string {
		return 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}
}
