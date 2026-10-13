<?php
/**
 * The server folder for export/import files.
 *
 * Ported from DinkyCal (Joomla), `TransferStorage`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Exports saved there instead of downloaded, and uploaded files waiting for the import. The folder holds the
 * complete event data, so it is closed to direct web access (`.htaccess` for Apache, an empty `index.php`
 * for listing) and every file name carries a random suffix. A folder outside the web root, set with the
 * constant `DINKYCAL_TRANSFER_DIR` in `wp-config.php`, is the robust choice on servers that ignore `.htaccess`.
 */
final class Storage {

	/**
	 * Files the folder holds: importable archives and calendar files made by the export.
	 */
	public const EXTENSIONS = array( 'json', 'zip', 'ics' );

	/**
	 * The ones the import can read (an .ics is export-only).
	 */
	public const ARCHIVE_EXTENSIONS = array( 'json', 'zip' );

	private const HTACCESS = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n";

	/**
	 * Constructor.
	 *
	 * @param string $directory Absolute path of the folder.
	 */
	public function __construct( private readonly string $directory ) {
	}

	/**
	 * The configured storage: `DINKYCAL_TRANSFER_DIR` (absolute path) or a protected folder in the uploads folder.
	 */
	public static function default(): self {
		if ( defined( 'DINKYCAL_TRANSFER_DIR' ) && is_string( DINKYCAL_TRANSFER_DIR ) ) {
			$configured = rtrim( trim( DINKYCAL_TRANSFER_DIR ), '/\\' );

			if ( '' !== $configured && ( str_starts_with( $configured, '/' ) || 1 === preg_match( '#^[A-Za-z]:[\\\\/]#', $configured ) ) ) {
				return new self( $configured );
			}
		}

		$uploads = wp_get_upload_dir();

		return new self( rtrim( (string) $uploads['basedir'], '/\\' ) . '/dinkycal-transfer' );
	}

	/**
	 * Human-readable size.
	 *
	 * @param int $bytes Bytes.
	 */
	public static function format_size( int $bytes ): string {
		return $bytes >= 1048576 ? round( $bytes / 1048576, 1 ) . ' MB' : max( 1, (int) round( $bytes / 1024 ) ) . ' KB';
	}

	/**
	 * Path of the folder.
	 */
	public function directory(): string {
		return $this->directory;
	}

	/**
	 * Creates the folder and its protection files if needed.
	 *
	 * @throws \RuntimeException If the folder cannot be created or written.
	 */
	public function ensure(): void {
		if ( ! is_dir( $this->directory ) && ! wp_mkdir_p( $this->directory ) ) {
			/* translators: %s: folder path */
			throw new \RuntimeException( sprintf( __( 'The folder %s could not be created.', 'dinkycal' ), $this->directory ) );
		}

		if ( ! is_writable( $this->directory ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			/* translators: %s: folder path */
			throw new \RuntimeException( sprintf( __( 'The folder %s is not writable.', 'dinkycal' ), $this->directory ) );
		}

		foreach ( array(
			'.htaccess' => self::HTACCESS,
			'index.php' => "<?php\n// Silence is golden.\n",
		) as $name => $content ) {
			if ( ! is_file( $this->directory . '/' . $name ) ) {
				@file_put_contents( $this->directory . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}

	/**
	 * Whether files can be saved there.
	 */
	public function is_writable(): bool {
		return is_dir( $this->directory ) ? is_writable( $this->directory ) : is_writable( dirname( $this->directory ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
	}

	/**
	 * The files in the folder, newest first.
	 *
	 * @return list<array{name: string, size: int, mtime: int}>
	 */
	public function files(): array {
		$files   = array();
		$entries = @scandir( $this->directory ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		foreach ( false === $entries ? array() : $entries as $name ) {
			if ( null === $this->resolve( $name ) ) {
				continue;
			}

			$path    = $this->directory . '/' . $name;
			$files[] = array(
				'name'  => $name,
				'size'  => (int) filesize( $path ),
				'mtime' => (int) filemtime( $path ),
			);
		}

		usort( $files, static fn ( array $a, array $b ): int => $b['mtime'] <=> $a['mtime'] );

		return $files;
	}

	/**
	 * A fresh, unguessable file path for an export of the given type.
	 *
	 * @param string $extension `json`, `zip` or `ics`.
	 */
	public function new_file_path( string $extension ): string {
		return $this->directory . '/dinkycal-export-' . gmdate( 'Ymd-His' ) . '-' . bin2hex( random_bytes( 4 ) ) . '.' . $extension;
	}

	/**
	 * A fresh path for an uploaded archive: the chosen name only contributes a sanitised stem (so the file
	 * stays recognisable); the extension is checked by the caller.
	 *
	 * @param string $original_name Name chosen by the uploader.
	 * @param string $extension     Checked extension.
	 */
	public function new_upload_path( string $original_name, string $extension ): string {
		$stem = (string) preg_replace( '/[^A-Za-z0-9._-]+/', '-', pathinfo( $original_name, PATHINFO_FILENAME ) );
		$stem = trim( substr( $stem, 0, 60 ), '.-_' );

		return $this->directory . '/' . ( '' !== $stem ? $stem : 'upload' ) . '-' . bin2hex( random_bytes( 4 ) ) . '.' . $extension;
	}

	/**
	 * The full path of a file in the folder, or null when the name is not a plain file name of an allowed type
	 * (no path parts) or the file does not exist - never trusts the caller's string.
	 *
	 * @param string $name File name.
	 */
	public function resolve( string $name ): ?string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name ) ) {
			return null;
		}

		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), self::EXTENSIONS, true ) ) {
			return null;
		}

		$path = $this->directory . '/' . $name;

		return is_file( $path ) ? $path : null;
	}

	/**
	 * Delete a file of the folder.
	 *
	 * @param string $name File name.
	 */
	public function delete( string $name ): bool {
		$path = $this->resolve( $name );

		return null !== $path && wp_delete_file_from_directory( $path, $this->directory );
	}
}
