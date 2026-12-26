<?php
/**
 * Opens an export file (plain JSON or ZIP) for import and validates it.
 *
 * Ported from DinkyCal (Joomla), `ArchiveReader`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

use Dinkycal\WP\Venues\Position;

defined( 'ABSPATH' ) || exit;

/**
 * Archives are untrusted input: sizes are capped, the JSON is decoded defensively and nothing in the archive
 * ever decides where a file is written - image entries are looked up by names the importer computes itself
 * from the media manifest.
 */
final class ArchiveReader {

	/**
	 * Largest dinkycal.json accepted (uncompressed).
	 */
	public const MAX_JSON_BYTES = 64 * 1024 * 1024;

	/**
	 * Largest single image accepted.
	 */
	public const MAX_IMAGE_BYTES = 64 * 1024 * 1024;

	/**
	 * Most entries a ZIP may hold.
	 */
	public const MAX_ENTRIES = 50000;

	/**
	 * Decoded document.
	 *
	 * @var array<string, mixed>
	 */
	private array $data = array();

	/**
	 * Open ZIP archive, if any.
	 *
	 * @var \ZipArchive|null
	 */
	private ?\ZipArchive $zip = null;

	/**
	 * Portable image path => manifest data, only for entries that really are in the archive.
	 *
	 * @var array<string, array{size: int, sha256: string}>
	 */
	private array $media = array();

	/**
	 * Constructor.
	 *
	 * @param string $path Path of the file.
	 */
	public function __construct( private readonly string $path ) {
	}

	/**
	 * Read and validate the file.
	 *
	 * @throws \RuntimeException With a translated message when the file is not a usable export.
	 */
	public function open(): void {
		// Local file, no remote access.
		$head = (string) @file_get_contents( $this->path, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged

		if ( str_starts_with( $head, "PK\x03\x04" ) ) {
			$json = $this->read_zip();
		} else {
			$size = (int) @filesize( $this->path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( $size > self::MAX_JSON_BYTES ) {
				throw new \RuntimeException( __( 'The file is too large.', 'dinkycal' ) );
			}

			$json = (string) @file_get_contents( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$this->data = $this->decode( $json );
	}

	/**
	 * Close the archive.
	 */
	public function close(): void {
		$this->zip?->close();
		$this->zip = null;
	}

	/**
	 * The decoded document.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		return $this->data;
	}

	/**
	 * Whether the file is a ZIP archive (and so may hold images).
	 */
	public function has_images(): bool {
		return null !== $this->zip;
	}

	/**
	 * Manifest entries whose file really is in the archive.
	 *
	 * @return array<string, array{size: int, sha256: string}>
	 */
	public function media(): array {
		return $this->media;
	}

	/**
	 * Streams one image of the archive into `$target_path`, hashing on the way, and refuses anything larger than
	 * the cap no matter what the archive's headers claim.
	 *
	 * @param string $portable_path Portable image path.
	 * @param string $target_path   Where to write.
	 * @return string|null The SHA-256 of what was written, or null when the entry is missing or too large.
	 */
	public function extract_image( string $portable_path, string $target_path ): ?string {
		if ( null === $this->zip || ! isset( $this->media[ $portable_path ] ) ) {
			return null;
		}

		$stream = $this->zip->getStream( Exporter::MEDIA_FOLDER . $portable_path );
		$out    = false === $stream ? false : @fopen( $target_path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $stream || false === $out ) {
			if ( is_resource( $stream ) ) {
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}

			return null;
		}

		$hash    = hash_init( 'sha256' );
		$written = 0;

		while ( ! feof( $stream ) ) {
			$chunk = fread( $stream, 1048576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread

			if ( false === $chunk || '' === $chunk ) {
				break;
			}

			$written += strlen( $chunk );

			if ( $written > self::MAX_IMAGE_BYTES ) {
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				@unlink( $target_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged

				return null;
			}

			hash_update( $hash, $chunk );
			fwrite( $out, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}

		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return hash_final( $hash );
	}

	/**
	 * A venue map picture of the archive; null when the entry is not one or is too large.
	 *
	 * @param string $entry Entry name as the document gives it.
	 */
	public function map_picture( string $entry ): ?string {
		if ( null === $this->zip || 1 !== preg_match( '#^maps/venue-\d+-[0-9a-f]{8}\.jpg$#D', $entry ) ) {
			return null;
		}

		// One byte more than allowed, so that a larger file is recognised.
		$bytes = $this->zip->getFromName( $entry, Position::MAX_IMAGE_BYTES + 1 );

		return false === $bytes || strlen( $bytes ) > Position::MAX_IMAGE_BYTES ? null : $bytes;
	}

	/**
	 * Open the ZIP and return the contents of `dinkycal.json`.
	 *
	 * @throws \RuntimeException On any problem.
	 */
	private function read_zip(): string {
		if ( ! class_exists( \ZipArchive::class ) ) {
			throw new \RuntimeException( __( 'The PHP zip extension is not available on this server.', 'dinkycal' ) );
		}

		$zip = new \ZipArchive();

		if ( true !== $zip->open( $this->path, \ZipArchive::RDONLY ) ) {
			throw new \RuntimeException( __( 'The ZIP archive could not be opened.', 'dinkycal' ) );
		}

		if ( $zip->numFiles > self::MAX_ENTRIES ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property of ZipArchive.
			$zip->close();

			throw new \RuntimeException( __( 'The file is too large.', 'dinkycal' ) );
		}

		$stat = $zip->statName( Exporter::JSON_NAME );

		if ( false === $stat ) {
			$zip->close();

			/* translators: %s: file name inside the archive */
			throw new \RuntimeException( sprintf( __( 'The archive does not contain %s.', 'dinkycal' ), Exporter::JSON_NAME ) );
		}

		if ( $stat['size'] > self::MAX_JSON_BYTES ) {
			$zip->close();

			throw new \RuntimeException( __( 'The file is too large.', 'dinkycal' ) );
		}

		// One byte more than allowed: a header that lies about the size still trips the check.
		$json = $zip->getFromName( Exporter::JSON_NAME, self::MAX_JSON_BYTES + 1 );

		if ( false === $json || strlen( $json ) > self::MAX_JSON_BYTES ) {
			$zip->close();

			throw new \RuntimeException( __( 'The file is too large.', 'dinkycal' ) );
		}

		$this->zip = $zip;

		return $json;
	}

	/**
	 * Decode and validate the document.
	 *
	 * @param string $json JSON text.
	 * @return array<string, mixed>
	 * @throws \RuntimeException If it is not a DinkyCal export.
	 */
	private function decode( string $json ): array {
		// A UTF-8 byte order mark (some editors add one) is not part of the JSON.
		if ( str_starts_with( $json, "\xEF\xBB\xBF" ) ) {
			$json = substr( $json, 3 );
		}

		try {
			$data = json_decode( $json, true, 16, JSON_THROW_ON_ERROR );
		} catch ( \JsonException ) {
			$this->close();

			throw new \RuntimeException( __( 'The file is not valid JSON.', 'dinkycal' ) );
		}

		if ( ! is_array( $data ) || ( $data['format'] ?? null ) !== Exporter::FORMAT ) {
			$this->close();

			throw new \RuntimeException( __( 'This is not a DinkyCal export file.', 'dinkycal' ) );
		}

		$version = isset( $data['format_version'] ) && is_scalar( $data['format_version'] ) ? (int) $data['format_version'] : 0;

		if ( $version < 1 || $version > Exporter::FORMAT_VERSION ) {
			$this->close();

			/* translators: %d: format version of the file */
			throw new \RuntimeException( sprintf( __( 'The export format version %d is not supported.', 'dinkycal' ), $version ) );
		}

		foreach ( array( 'categories', 'venues', 'events' ) as $section ) {
			if ( ! isset( $data[ $section ] ) || ! is_array( $data[ $section ] ) ) {
				$this->close();

				/* translators: %s: name of the missing section */
				throw new \RuntimeException( sprintf( __( 'The file has no "%s" section.', 'dinkycal' ), $section ) );
			}
		}

		if ( null !== $this->zip && isset( $data['media'] ) && is_array( $data['media'] ) ) {
			foreach ( $data['media'] as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}

				$path = MediaPath::normalize( isset( $entry['path'] ) && is_string( $entry['path'] ) ? $entry['path'] : '' );
				$sha  = strtolower( isset( $entry['sha256'] ) && is_string( $entry['sha256'] ) ? $entry['sha256'] : '' );

				if ( null === $path || 1 !== preg_match( '/^[0-9a-f]{64}$/', $sha ) ) {
					continue;
				}

				if ( false !== $this->zip->locateName( Exporter::MEDIA_FOLDER . $path ) ) {
					$this->media[ $path ] = array(
						'size'   => isset( $entry['size'] ) && is_numeric( $entry['size'] ) ? (int) $entry['size'] : 0,
						'sha256' => $sha,
					);
				}
			}
		}

		return $data;
	}
}
