<?php
/**
 * Events → Import / Export (administrators only).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Admin;

use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Transfer\Report;
use Dinkycal\WP\Transfer\Service;
use Dinkycal\WP\Transfer\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Export as JSON / ZIP / iCalendar (download or save on the server), import with "Analyse" (dry run) and
 * "Import now", result report with CSV download. Every action is a nonce- and capability-protected
 * `admin-post` request.
 */
// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- every admin-post action calls guard() first, which verifies the nonce; render() only reads display values.
final class ImportExportPage {

	public const SLUG = 'dinkycal-transfer';

	private const REPORT_TTL = HOUR_IN_SECONDS;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );

		foreach ( array( 'export', 'import_upload', 'import_run', 'file_delete', 'file_download', 'report_download' ) as $action ) {
			add_action( 'admin_post_dinkycal_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	/**
	 * Add the page below Events (administrators only).
	 */
	public function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . EventPostType::NAME,
			__( 'Import / Export', 'dinkycal' ),
			__( 'Import / Export', 'dinkycal' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * URL of the page.
	 *
	 * @param array<string, string> $args Extra query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'edit.php?post_type=' . EventPostType::NAME ) );
	}

	/**
	 * Common guard of all actions: capability and nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $action );
	}

	/**
	 * Redirect back to the page and stop.
	 *
	 * @param array<string, string> $args Query arguments.
	 */
	private function back( array $args = array() ): never {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	// --- export -----------------------------------------------------------------------------------

	/**
	 * Create an export and download it, or save it on the server.
	 */
	public function handle_export(): void {
		$this->guard( 'dinkycal_export' );

		$format = isset( $_POST['format'] ) && is_string( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'json';
		$format = in_array( $format, array( 'json', 'zip', 'ics' ), true ) ? $format : 'json';
		$compat = isset( $_POST['compat'] );
		$save   = isset( $_POST['save'] );
		$scope  = isset( $_POST['scope'] ) && 'upcoming' === $_POST['scope'] ? 'upcoming' : 'all';
		$slug   = isset( $_POST['category'] ) && is_string( $_POST['category'] ) ? sanitize_title( wp_unslash( $_POST['category'] ) ) : '';

		$storage = Storage::default();

		try {
			$storage->ensure();

			$path = $save ? $storage->new_file_path( $format ) : (string) wp_tempnam( 'dinkycal-export' );

			$counts = match ( $format ) {
				'zip'   => Service::export_zip( $path, $compat ),
				'ics'   => Service::export_ics( $path, $scope, $slug ),
				default => Service::export_json( $path, $compat ),
			};
		} catch ( \Throwable $e ) {
			Notices::add( 'error', $e->getMessage() );
			$this->back();
		}

		if ( $save ) {
			Notices::add(
				'success',
				sprintf(
					/* translators: %s: file name */
					__( 'The export was saved on the server as %s.', 'dinkycal' ),
					basename( $path )
				)
			);
			$this->back( array( 'tab' => 'import' ) );
		}

		$name = 'dinkycal-' . gmdate( 'Ymd' ) . '.' . $format;

		if ( ! empty( $counts['missing'] ) ) {
			Notices::add( 'warning', __( 'Some images were missing on the server and are not in the archive.', 'dinkycal' ) );
		}

		$this->send_file( $path, $name, $format, true );
	}

	/**
	 * Stream a file to the browser and end the request.
	 *
	 * @param string $path   File.
	 * @param string $name   Download name.
	 * @param string $format `json`, `zip` or `ics`.
	 * @param bool   $delete Delete the file afterwards (temporary export).
	 */
	private function send_file( string $path, string $name, string $format, bool $delete ): never {
		$types = array(
			'json' => 'application/json; charset=utf-8',
			'zip'  => 'application/zip',
			'ics'  => 'text/calendar; charset=utf-8',
		);

		nocache_headers();
		header( 'Content-Type: ' . ( $types[ $format ] ?? 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );

		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile

		if ( $delete ) {
			wp_delete_file( $path );
		}

		exit;
	}

	// --- import -----------------------------------------------------------------------------------

	/**
	 * Take an uploaded file into the transfer folder and analyse it.
	 */
	public function handle_import_upload(): void {
		$this->guard( 'dinkycal_import_upload' );

		$file  = isset( $_FILES['archive'] ) && is_array( $_FILES['archive'] ) ? $_FILES['archive'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every element is checked below; the file name is sanitized by Storage.
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$name  = isset( $file['name'] ) && is_string( $file['name'] ) ? sanitize_file_name( $file['name'] ) : '';
		$tmp   = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$ext   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( UPLOAD_ERR_OK !== $error ) {
			Notices::add( 'error', $this->upload_error( $error ) );
			$this->back( array( 'tab' => 'import' ) );
		}

		if ( ! in_array( $ext, Storage::ARCHIVE_EXTENSIONS, true ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			Notices::add( 'error', __( 'Please choose a .json or .zip file exported by DinkyCal.', 'dinkycal' ) );
			$this->back( array( 'tab' => 'import' ) );
		}

		$storage = Storage::default();

		try {
			$storage->ensure();

			$target = $storage->new_upload_path( $name, $ext );

			if ( ! move_uploaded_file( $tmp, $target ) ) {
				throw new \RuntimeException( __( 'The uploaded file could not be saved.', 'dinkycal' ) );
			}
		} catch ( \Throwable $e ) {
			Notices::add( 'error', $e->getMessage() );
			$this->back( array( 'tab' => 'import' ) );
		}

		$this->analyse_and_show( basename( $target ), true );
	}

	/**
	 * Analyse (dry run) or import a file of the transfer folder.
	 */
	public function handle_import_run(): void {
		$this->guard( 'dinkycal_import_run' );

		$name = isset( $_POST['file'] ) && is_string( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : '';
		$dry  = ! isset( $_POST['mode'] ) || 'import' !== $_POST['mode'];

		$this->analyse_and_show( $name, $dry );
	}

	/**
	 * Run the import and redirect to the report.
	 *
	 * @param string $name    File name in the transfer folder.
	 * @param bool   $dry_run Analyse only.
	 */
	private function analyse_and_show( string $name, bool $dry_run ): never {
		$storage = Storage::default();
		$path    = $storage->resolve( $name );

		if ( null === $path || ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), Storage::ARCHIVE_EXTENSIONS, true ) ) {
			Notices::add( 'error', __( 'That file is not in the transfer folder.', 'dinkycal' ) );
			$this->back( array( 'tab' => 'import' ) );
		}

		try {
			$result = Service::import( $path, $dry_run );
		} catch ( \Throwable $e ) {
			Notices::add( 'error', $e->getMessage() );

			if ( $dry_run ) {
				// An unusable upload is of no use to anybody.
				$storage->delete( $name );
			}

			$this->back( array( 'tab' => 'import' ) );
		}

		$token = bin2hex( random_bytes( 8 ) );

		set_transient(
			$this->report_key( $token ),
			array(
				'user'   => get_current_user_id(),
				'file'   => $name,
				'result' => $result,
			),
			self::REPORT_TTL
		);

		$this->back(
			array(
				'tab'    => 'import',
				'report' => $token,
			)
		);
	}

	/**
	 * Delete a file of the transfer folder.
	 */
	public function handle_file_delete(): void {
		$name = isset( $_GET['file'] ) && is_string( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';

		$this->guard( 'dinkycal_file_delete_' . $name );

		if ( Storage::default()->delete( $name ) ) {
			Notices::add( 'success', __( 'The file was deleted.', 'dinkycal' ) );
		} else {
			Notices::add( 'error', __( 'The file could not be deleted.', 'dinkycal' ) );
		}

		$this->back( array( 'tab' => 'import' ) );
	}

	/**
	 * Download a file of the transfer folder.
	 */
	public function handle_file_download(): void {
		$name = isset( $_GET['file'] ) && is_string( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';

		$this->guard( 'dinkycal_file_download_' . $name );

		$path = Storage::default()->resolve( $name );

		if ( null === $path ) {
			wp_die( esc_html__( 'That file is not in the transfer folder.', 'dinkycal' ), '', array( 'response' => 404 ) );
		}

		$this->send_file( $path, $name, strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), false );
	}

	/**
	 * Download the report of an import or analysis as CSV.
	 */
	public function handle_report_download(): void {
		$token = isset( $_GET['report'] ) && is_string( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';

		$this->guard( 'dinkycal_report_download_' . $token );

		$report = $this->load_report( $token );

		if ( null === $report ) {
			wp_die( esc_html__( 'The report is no longer available.', 'dinkycal' ), '', array( 'response' => 404 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="dinkycal-import-report.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo Report::csv( $report['result'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, formula-safe cells.
		exit;
	}

	/**
	 * Transient key of a report.
	 *
	 * @param string $token Token.
	 */
	private function report_key( string $token ): string {
		return 'dinkycal_report_' . preg_replace( '/[^a-f0-9]/', '', $token );
	}

	/**
	 * A stored report of the current user.
	 *
	 * @param string $token Token.
	 * @return array{user: int, file: string, result: array<string, mixed>}|null
	 */
	private function load_report( string $token ): ?array {
		if ( 1 !== preg_match( '/^[a-f0-9]{16}$/', $token ) ) {
			return null;
		}

		$report = get_transient( $this->report_key( $token ) );

		if ( ! is_array( $report ) || (int) ( $report['user'] ?? 0 ) !== get_current_user_id() || ! isset( $report['result'] ) || ! is_array( $report['result'] ) ) {
			return null;
		}

		return array(
			'user'   => (int) $report['user'],
			'file'   => (string) ( $report['file'] ?? '' ),
			'result' => $report['result'],
		);
	}

	/**
	 * Message for a failed upload.
	 *
	 * @param int $code PHP upload error code.
	 */
	private function upload_error( int $code ): string {
		return match ( $code ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf(
				/* translators: %s: maximum upload size */
				__( 'The file is larger than the server allows (%s). Use "Save on the server" for the export, or ask your host to raise the limit.', 'dinkycal' ),
				size_format( wp_max_upload_size() )
			),
			UPLOAD_ERR_NO_FILE => __( 'Please choose a file first.', 'dinkycal' ),
			default            => __( 'The file could not be uploaded.', 'dinkycal' ),
		};
	}

	// --- rendering --------------------------------------------------------------------------------

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dinkycal' ), '', array( 'response' => 403 ) );
		}

		// Display only: the tab and report token are validated below, every action has its own nonce.
		$tab    = isset( $_GET['tab'] ) && 'import' === $_GET['tab'] ? 'import' : 'export'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token  = isset( $_GET['report'] ) && is_string( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$report = '' !== $token ? $this->load_report( $token ) : null;

		echo '<div class="wrap"><h1>' . esc_html__( 'Import / Export', 'dinkycal' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Import and export', 'dinkycal' ) . '">';
		printf( '<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>', esc_url( self::url() ), 'export' === $tab ? ' nav-tab-active' : '', 'export' === $tab ? ' aria-current="page"' : '', esc_html__( 'Export', 'dinkycal' ) );
		printf( '<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>', esc_url( self::url( array( 'tab' => 'import' ) ) ), 'import' === $tab ? ' nav-tab-active' : '', 'import' === $tab ? ' aria-current="page"' : '', esc_html__( 'Import', 'dinkycal' ) );
		echo '</nav>';

		if ( 'import' === $tab ) {
			$this->render_import( $report, $token );
		} else {
			$this->render_export();
		}

		echo '</div>';
	}

	/**
	 * The export tab.
	 */
	private function render_export(): void {
		$terms = get_terms(
			array(
				'taxonomy'   => CategoryTaxonomy::NAME,
				'hide_empty' => false,
			)
		);

		echo '<p>' . esc_html__( 'The export always contains everything: categories, venues and all events (also drafts and the trash). Use it as a backup or to move the events to another website. The file format is the one of DinkyCal for Joomla, so the data can go back and forth.', 'dinkycal' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="dinkycal_export">';
		wp_nonce_field( 'dinkycal_export' );
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Format', 'dinkycal' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Format', 'dinkycal' ) . '</legend>';
		echo '<label><input type="radio" name="format" value="json" checked> ' . esc_html__( 'JSON file (without images)', 'dinkycal' ) . '</label><br>';

		if ( class_exists( \ZipArchive::class ) ) {
			echo '<label><input type="radio" name="format" value="zip"> ' . esc_html__( 'ZIP archive (with the featured images)', 'dinkycal' ) . '</label><br>';
		} else {
			echo '<span class="description">' . esc_html__( 'ZIP archives need the PHP zip extension, which this server does not provide.', 'dinkycal' ) . '</span><br>';
		}

		echo '<label><input type="radio" name="format" value="ics"> ' . esc_html__( 'iCalendar file (.ics, published events only, for calendar apps)', 'dinkycal' ) . '</label>';
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'For DinkyCal (Joomla)', 'dinkycal' ) . '</th><td><label><input type="checkbox" name="compat" value="1" checked> ' . esc_html__( 'Compatibility mode', 'dinkycal' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Writes "postponed" as "programme change", the first info link as the single link, and gives club events the club category, because DinkyCal does not know these. Applies to JSON and ZIP.', 'dinkycal' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="dinkycal-export-scope">' . esc_html__( 'Calendar file', 'dinkycal' ) . '</label></th><td>';
		echo '<select id="dinkycal-export-scope" name="scope"><option value="all">' . esc_html__( 'All published events', 'dinkycal' ) . '</option><option value="upcoming">' . esc_html__( 'Upcoming events only', 'dinkycal' ) . '</option></select> ';
		echo '<label class="screen-reader-text" for="dinkycal-export-category">' . esc_html__( 'Category', 'dinkycal' ) . '</label><select id="dinkycal-export-category" name="category"><option value="">' . esc_html__( 'All categories', 'dinkycal' ) . '</option>';

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			printf( '<option value="%1$s">%2$s</option>', esc_attr( $term->slug ), esc_html( $term->name ) );
		}

		echo '</select><p class="description">' . esc_html__( 'Only used for the iCalendar format.', 'dinkycal' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Where to put it', 'dinkycal' ) . '</th><td><label><input type="checkbox" name="save" value="1"> ' . esc_html__( 'Save on the server instead of downloading', 'dinkycal' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'The file lands in the protected transfer folder and can be downloaded or imported from the "Import" tab.', 'dinkycal' ) . '</p></td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Create export', 'dinkycal' ) );
		echo '</form>';
	}

	/**
	 * The import tab: upload, files on the server, report.
	 *
	 * @param array{user: int, file: string, result: array<string, mixed>}|null $report Report to show.
	 * @param string                                                            $token  Its token.
	 */
	private function render_import( ?array $report, string $token ): void {
		if ( null !== $report ) {
			$this->render_report( $report, $token );
		}

		echo '<h2>' . esc_html__( 'Import a file', 'dinkycal' ) . '</h2>';
		echo '<p>' . esc_html__( 'Import adds what is missing and never changes or deletes anything: events that are already here (same title, dates, start time and place) are left alone, so importing the same file twice creates nothing new. "Analyse" first shows what would happen and writes nothing.', 'dinkycal' ) . '</p>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="dinkycal_import_upload">';
		wp_nonce_field( 'dinkycal_import_upload' );
		echo '<p><label for="dinkycal-archive">' . esc_html__( 'DinkyCal file (.json or .zip)', 'dinkycal' ) . '</label><br><input type="file" id="dinkycal-archive" name="archive" accept=".json,.zip,application/json,application/zip" required aria-describedby="dinkycal-upload-limit"></p>';
		echo '<p class="description" id="dinkycal-upload-limit">' . esc_html(
			sprintf(
				/* translators: %s: maximum upload size */
				__( 'The server accepts uploads up to %s.', 'dinkycal' ),
				size_format( wp_max_upload_size() )
			)
		) . '</p>';
		submit_button( __( 'Upload and analyse', 'dinkycal' ), 'primary', 'submit', true );
		echo '</form>';

		$this->render_files();
	}

	/**
	 * The files in the transfer folder with their actions.
	 */
	private function render_files(): void {
		$storage = Storage::default();
		$files   = $storage->files();

		echo '<h2>' . esc_html__( 'Files on the server', 'dinkycal' ) . '</h2>';

		if ( array() === $files ) {
			echo '<p>' . esc_html__( 'There are no files in the transfer folder.', 'dinkycal' ) . '</p>';

			return;
		}

		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'File', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Size', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Created', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'dinkycal' ) . '</th></tr></thead><tbody>';

		foreach ( $files as $file ) {
			$name       = $file['name'];
			$importable = in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), Storage::ARCHIVE_EXTENSIONS, true );

			echo '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( Storage::format_size( $file['size'] ) ) . '</td><td>' . esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $file['mtime'] ) ) . '</td><td>';

			if ( $importable ) {
				$this->run_form( $name, 'dry', __( 'Analyse', 'dinkycal' ), false );
				echo ' ';
				$this->run_form( $name, 'import', __( 'Import now', 'dinkycal' ), true );
				echo ' ';
			}

			printf(
				'<a class="button" href="%1$s">%2$s</a> <a class="button button-link-delete" href="%3$s">%4$s</a>',
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dinkycal_file_download&file=' . rawurlencode( $name ) ), 'dinkycal_file_download_' . $name ) ),
				esc_html__( 'Download', 'dinkycal' ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dinkycal_file_delete&file=' . rawurlencode( $name ) ), 'dinkycal_file_delete_' . $name ) ),
				esc_html__( 'Delete', 'dinkycal' )
			);

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * A small form that analyses or imports a file.
	 *
	 * @param string $name    File name.
	 * @param string $mode    `dry` or `import`.
	 * @param string $label   Button label.
	 * @param bool   $primary Primary button.
	 */
	private function run_form( string $name, string $mode, string $label, bool $primary ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		echo '<input type="hidden" name="action" value="dinkycal_import_run"><input type="hidden" name="file" value="' . esc_attr( $name ) . '"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';
		wp_nonce_field( 'dinkycal_import_run' );
		printf( '<button type="submit" class="button%1$s">%2$s</button>', $primary ? ' button-primary' : '', esc_html( $label ) );
		echo '</form>';
	}

	/**
	 * The report of an analysis or import.
	 *
	 * @param array{user: int, file: string, result: array<string, mixed>} $report Report.
	 * @param string                                                        $token  Token.
	 */
	private function render_report( array $report, string $token ): void {
		$result  = $report['result'];
		$dry_run = ! empty( $result['dry_run'] );
		$source  = isset( $result['source'] ) && is_array( $result['source'] ) ? $result['source'] : array();

		echo '<div class="dinkycal-report">';
		echo '<h2>' . esc_html( $dry_run ? __( 'Analysis: nothing was written', 'dinkycal' ) : __( 'Import finished', 'dinkycal' ) ) . '</h2>';

		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: file name, 2: number of categories, 3: venues, 4: events */
					__( 'File %1$s: %2$d categories, %3$d venues, %4$d events.', 'dinkycal' ),
					$report['file'],
					(int) ( $source['categories'] ?? 0 ),
					(int) ( $source['venues'] ?? 0 ),
					(int) ( $source['events'] ?? 0 )
				)
			)
		);

		echo '<table class="widefat striped" style="max-width:48rem"><caption class="screen-reader-text">' . esc_html__( 'Summary', 'dinkycal' ) . '</caption><tbody>';

		foreach ( Report::summary( $result ) as $line ) {
			echo '<tr><th scope="row">' . esc_html( $line['label'] ) . '</th><td>' . esc_html( (string) $line['value'] ) . '</td></tr>';
		}

		echo '</tbody></table>';

		$problems = Report::problems( $result );

		if ( array() !== $problems ) {
			echo '<h3>' . esc_html__( 'Please check', 'dinkycal' ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Type', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'What', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Title', 'dinkycal' ) . '</th><th scope="col">' . esc_html__( 'Detail', 'dinkycal' ) . '</th></tr></thead><tbody>';

			foreach ( $problems as $row ) {
				echo '<tr><td>' . esc_html( 'error' === $row['kind'] ? __( 'Error', 'dinkycal' ) : __( 'Warning', 'dinkycal' ) ) . '</td><td>' . esc_html( $row['what'] ) . '</td><td>' . esc_html( $row['title'] ) . '</td><td>' . esc_html( $row['detail'] ) . '</td></tr>';
			}

			echo '</tbody></table>';
		}

		echo '<p>';

		if ( $dry_run && '' !== $report['file'] ) {
			$this->run_form( $report['file'], 'import', __( 'Import now', 'dinkycal' ), true );
			echo ' ';
		}

		printf(
			'<a class="button" href="%1$s">%2$s</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dinkycal_report_download&report=' . rawurlencode( $token ) ), 'dinkycal_report_download_' . $token ) ),
			esc_html__( 'Download report (CSV)', 'dinkycal' )
		);

		echo '</p></div>';
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
