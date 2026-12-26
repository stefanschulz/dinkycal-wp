<?php
/**
 * Position and map picture of a venue, as the exchange format carries them.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Venues;

use Dinkycal\WP\PostTypes\VenuePostType;

defined( 'ABSPATH' ) || exit;

/**
 * They come with an import or from the map of the venue form. They belong to one address, so they are dropped when
 * the address of the venue changes.
 */
final class Position {

	public const LAT_META   = '_dinkycal_lat';
	public const LON_META   = '_dinkycal_lon';
	public const ZOOM_META  = '_dinkycal_map_zoom';
	public const IMAGE_META = '_dinkycal_map_image';

	/**
	 * Folder of the map pictures, below the uploads folder.
	 */
	public const FOLDER = 'dinkycal-maps';

	/**
	 * Limits of a map picture (exchange format).
	 */
	public const MAX_IMAGE_BYTES = 1048576;
	public const MAX_IMAGE_SIDE  = 1600;

	/**
	 * A stored picture path, relative to the uploads folder.
	 */
	private const PATH_PATTERN = '#^dinkycal-maps/venue-\d+-[0-9a-f]{8}\.jpg$#D';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_address_change' ), 10, 3 );
		}

		add_action( 'before_delete_post', array( $this, 'on_delete' ), 10, 2 );
	}

	/**
	 * Forget the position when the address changes.
	 *
	 * @param int|string[] $meta_id  Meta ID(s).
	 * @param int          $post_id  Post ID.
	 * @param string       $meta_key Meta key.
	 */
	public function on_address_change( $meta_id, int $post_id, string $meta_key ): void {
		if ( VenueRepository::ADDRESS_META === $meta_key && VenuePostType::NAME === get_post_type( $post_id ) ) {
			self::forget( $post_id );
		}
	}

	/**
	 * Remove the picture file of a venue that is deleted for good.
	 *
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post.
	 */
	public function on_delete( int $post_id, ?\WP_Post $post = null ): void {
		$post = $post ?? get_post( $post_id );

		if ( null !== $post && VenuePostType::NAME === $post->post_type ) {
			self::remove_image( $post_id );
		}
	}

	/**
	 * Latitude, longitude and zoom of a row of an export file or of stored values.
	 *
	 * @param mixed $lat  Latitude.
	 * @param mixed $lon  Longitude.
	 * @param mixed $zoom Zoom level.
	 * @return array{lat: float, lon: float, zoom: int|null}|null Null unless both coordinates are valid.
	 */
	public static function parse( mixed $lat, mixed $lon, mixed $zoom ): ?array {
		if ( ! is_numeric( $lat ) || ! is_numeric( $lon ) || abs( (float) $lat ) > 90 || abs( (float) $lon ) > 180 ) {
			return null;
		}

		return array(
			'lat'  => (float) $lat,
			'lon'  => (float) $lon,
			'zoom' => is_numeric( $zoom ) && $zoom >= 0 && $zoom <= 19 ? (int) $zoom : null,
		);
	}

	/**
	 * Stored position of a venue.
	 *
	 * @param int $venue_id Venue ID.
	 * @return array{lat: float, lon: float, zoom: int|null}|null
	 */
	public static function of( int $venue_id ): ?array {
		return self::parse(
			get_post_meta( $venue_id, self::LAT_META, true ),
			get_post_meta( $venue_id, self::LON_META, true ),
			get_post_meta( $venue_id, self::ZOOM_META, true )
		);
	}

	/**
	 * Store a position.
	 *
	 * @param int                                          $venue_id Venue ID.
	 * @param array{lat: float, lon: float, zoom: int|null} $position Position, see parse().
	 */
	public static function save( int $venue_id, array $position ): void {
		update_post_meta( $venue_id, self::LAT_META, (string) $position['lat'] );
		update_post_meta( $venue_id, self::LON_META, (string) $position['lon'] );

		if ( null !== $position['zoom'] ) {
			update_post_meta( $venue_id, self::ZOOM_META, (string) $position['zoom'] );
		}
	}

	/**
	 * Drop position and picture.
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function forget( int $venue_id ): void {
		self::remove_image( $venue_id );

		foreach ( array( self::LAT_META, self::LON_META, self::ZOOM_META ) as $key ) {
			delete_post_meta( $venue_id, $key );
		}
	}

	/**
	 * Store the map picture of a venue. It is written anew from its pixels, so nothing else travels in the file.
	 *
	 * @param int    $venue_id Venue ID.
	 * @param string $bytes    File contents.
	 * @return bool False when it is not an acceptable JPEG or cannot be written.
	 */
	public static function save_image( int $venue_id, string $bytes ): bool {
		if ( strlen( $bytes ) > self::MAX_IMAGE_BYTES ) {
			return false;
		}

		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $info || IMAGETYPE_JPEG !== $info[2] || max( $info[0], $info[1] ) > self::MAX_IMAGE_SIDE ) {
			return false;
		}

		if ( function_exists( 'imagecreatefromstring' ) ) {
			$image = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( false === $image ) {
				return false;
			}

			ob_start();
			imagejpeg( $image, null, 85 );
			$bytes = (string) ob_get_clean();
		}

		$name = self::FOLDER . '/venue-' . $venue_id . '-' . substr( sha1( $bytes ), 0, 8 ) . '.jpg';
		$base = self::base_dir();

		if ( '' === $base || ! wp_mkdir_p( $base . '/' . self::FOLDER ) || false === file_put_contents( $base . '/' . $name, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}

		// The name follows the content: the same picture again must not delete itself.
		if ( get_post_meta( $venue_id, self::IMAGE_META, true ) !== $name ) {
			self::remove_image( $venue_id );
			update_post_meta( $venue_id, self::IMAGE_META, $name );
		}

		return true;
	}

	/**
	 * Absolute path of the stored map picture, '' when there is none.
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function image_path( int $venue_id ): string {
		$name = (string) get_post_meta( $venue_id, self::IMAGE_META, true );
		$base = self::base_dir();

		if ( '' === $base || 1 !== preg_match( self::PATH_PATTERN, $name ) || ! is_file( $base . '/' . $name ) ) {
			return '';
		}

		return $base . '/' . $name;
	}

	/**
	 * Address of the stored map picture, '' when there is none.
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function image_url( int $venue_id ): string {
		if ( '' === self::image_path( $venue_id ) ) {
			return '';
		}

		$uploads = wp_upload_dir( null, false );

		return $uploads['baseurl'] . '/' . get_post_meta( $venue_id, self::IMAGE_META, true );
	}

	/**
	 * Delete the map picture of a venue.
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function remove_image( int $venue_id ): void {
		$path = self::image_path( $venue_id );

		if ( '' !== $path ) {
			wp_delete_file( $path );
		}

		delete_post_meta( $venue_id, self::IMAGE_META );
	}

	/**
	 * Uploads folder, '' when unusable.
	 */
	private static function base_dir(): string {
		$uploads = wp_upload_dir( null, false );

		return empty( $uploads['error'] ) ? (string) $uploads['basedir'] : '';
	}
}
