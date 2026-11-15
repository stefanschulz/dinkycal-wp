<?php
/**
 * Portable image paths of export/import archives.
 *
 * Ported from DinkyCal (Joomla), `MediaPath`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Archives are untrusted input on import, so one shared definition of "a path we are willing to read or
 * write" keeps export and import consistent. Portable paths look like DinkyCal's: `images/<folder>/<file>`.
 * WordPress files are written as `images/uploads/<path inside the uploads folder>` (`2026/10/poster.jpg` is
 * `images/uploads/2026/10/poster.jpg`), so they stay apart from DinkyCal's own images in Joomla (agreed with
 * DinkyCal J!, see `.doc/AUSTAUSCHFORMAT.md`). On import that prefix is removed again; any other `images/<path>`
 * (DinkyCal style, `images/events/a.jpg`) lands at `<path>` in the uploads folder.
 */
final class MediaPath {

	public const PREFIX = 'images/';

	/**
	 * Where files of the WordPress uploads folder live in an archive.
	 */
	public const UPLOADS_PREFIX = 'images/uploads/';

	/**
	 * SVG is left out on purpose: it can carry script.
	 */
	public const ALLOWED_EXTENSIONS = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' );

	/**
	 * The path of an image field value (DinkyCal may append `#joomlaImage://…`), or null when it is empty or not portable.
	 *
	 * @param string $value Image field value.
	 */
	public static function from_image_field( string $value ): ?string {
		$hash = strpos( $value, '#' );
		$path = trim( false === $hash ? $value : substr( $value, 0, $hash ) );

		return self::normalize( $path );
	}

	/**
	 * The portable path of a file in the WordPress uploads folder.
	 *
	 * @param string $attached_file Value of `_wp_attached_file` (relative to the uploads folder).
	 */
	public static function from_attached_file( string $attached_file ): ?string {
		return self::normalize( self::UPLOADS_PREFIX . ltrim( str_replace( '\\', '/', $attached_file ), '/' ) );
	}

	/**
	 * The path inside the uploads folder for a portable path.
	 *
	 * @param string $portable Portable path (already normalized).
	 */
	public static function to_attached_file( string $portable ): string {
		if ( str_starts_with( $portable, self::UPLOADS_PREFIX ) ) {
			return substr( $portable, strlen( self::UPLOADS_PREFIX ) );
		}

		return substr( $portable, strlen( self::PREFIX ) );
	}

	/**
	 * Returns the path unchanged when it is a plain relative path below `images/` with an allowed file
	 * extension and tame file names, otherwise null (absolute paths, `..`, backslashes, NUL, other folders,
	 * special characters).
	 *
	 * @param string $path Path.
	 */
	public static function normalize( string $path ): ?string {
		if ( '' === $path || str_contains( $path, "\0" ) || str_contains( $path, '\\' ) || '/' === $path[0] ) {
			return null;
		}

		$segments = explode( '/', $path );

		if ( count( $segments ) < 2 || 'images' !== $segments[0] ) {
			return null;
		}

		// Letters, digits and a few harmless punctuation characters only: no quotes, angle brackets, "#", "?",
		// "%" or "&" (the value ends up in HTML attributes and URLs), no leading dot (hidden files) and, as a
		// side effect, no "." / ".." segments.
		foreach ( $segments as $segment ) {
			if ( 1 !== preg_match( '/^[\p{L}\p{N}_][\p{L}\p{N}_ .,()+@=-]*$/u', $segment ) ) {
				return null;
			}
		}

		if ( ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::ALLOWED_EXTENSIONS, true ) ) {
			return null;
		}

		return $path;
	}
}
