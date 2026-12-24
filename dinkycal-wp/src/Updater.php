<?php
/**
 * Updates from the-loom.de: WordPress asks here because of the header `Update URI`.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the version file that Extendant writes. Nothing about the site is sent with the request.
 */
final class Updater {

	public const SLUG = 'dinkycal-wp';

	public const HOST = 'www.the-loom.de';

	public const VERSION_FILE = 'https://www.the-loom.de/extensions/dinkycal-wp/update.json';

	/**
	 * Hooks the update check and the "View details" window in.
	 */
	public static function register(): void {
		add_filter( 'update_plugins_' . self::HOST, array( self::class, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( self::class, 'details' ), 10, 3 );
	}

	/**
	 * Answers the update check for this plugin.
	 *
	 * @param mixed                 $update What is known so far.
	 * @param array<string, string> $data   The plugin header.
	 * @param string                $file   The plugin, as WordPress names it.
	 * @return mixed
	 */
	public static function check( $update, array $data, string $file ) {
		if ( plugin_basename( DINKYCAL_FILE ) !== $file ) {
			return $update;
		}

		$info = self::fetch();

		if ( null === $info ) {
			return $update;
		}

		return array(
			'slug'         => self::SLUG,
			'version'      => $info['version'],
			'url'          => $info['url'],
			'package'      => $info['package'],
			'requires'     => $info['requires'],
			'requires_php' => $info['requires_php'],
			'tested'       => $info['tested'],
		);
	}

	/**
	 * The "View details" window.
	 *
	 * @param mixed  $result What is known so far.
	 * @param string $action What is asked for.
	 * @param object $args   Arguments of the request.
	 * @return mixed
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$info = self::fetch();

		if ( null === $info ) {
			return $result;
		}

		return (object) array(
			'name'          => 'DinkyCal WP',
			'slug'          => self::SLUG,
			'version'       => $info['version'],
			'requires'      => $info['requires'],
			'requires_php'  => $info['requires_php'],
			'tested'        => $info['tested'],
			'homepage'      => $info['url'],
			'download_link' => $info['package'],
			'sections'      => array(
				'changelog' => wp_kses(
					(string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $info['changelog'] ),
					array_fill_keys( array( 'p', 'br', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'strong', 'em', 'code' ), array() )
				),
			),
		);
	}

	/**
	 * The version file, or null when it cannot be read or does not say what it should.
	 *
	 * @return array<string, string>|null
	 */
	private static function fetch(): ?array {
		$response = wp_remote_get(
			self::VERSION_FILE,
			array(
				'timeout'    => 5,
				// The default would name the address of the site.
				'user-agent' => 'DinkyCal WP',
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$info = array();

		foreach ( array( 'version', 'url', 'package', 'requires', 'requires_php', 'tested', 'changelog' ) as $key ) {
			$info[ $key ] = is_array( $data ) && is_string( $data[ $key ] ?? null ) ? $data[ $key ] : '';
		}

		// A package from anywhere else than the update server is not installed.
		if ( '' === $info['version'] || ! str_starts_with( $info['package'], 'https://' . self::HOST . '/' ) ) {
			return null;
		}

		return $info;
	}
}
