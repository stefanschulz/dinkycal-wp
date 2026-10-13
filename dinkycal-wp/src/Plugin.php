<?php
/**
 * Plugin bootstrap.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's components to WordPress hooks.
 */
final class Plugin {

	public const DB_VERSION_OPTION = 'dinkycal_db_version';

	/**
	 * Entry point, called on `plugins_loaded`.
	 */
	public static function boot(): void {
		$plugin = new self();
		$plugin->register();
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
		add_action( 'init', array( self::class, 'register_content_types' ) );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 20 );
	}

	/**
	 * Load the plugin translations (source strings are English, de_DE ships with the plugin).
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'dinkycal', false, dirname( plugin_basename( DINKYCAL_FILE ) ) . '/languages' );
	}

	/**
	 * Register post types and taxonomy. Also used by the activator and uninstaller.
	 */
	public static function register_content_types(): void {
		( new CategoryTaxonomy() )->register();
		( new EventPostType() )->register();
		( new VenuePostType() )->register();
	}

	/**
	 * Run migrations when the stored version differs from the code version.
	 */
	public function maybe_upgrade(): void {
		$installed = get_option( self::DB_VERSION_OPTION );

		if ( DINKYCAL_VERSION === $installed ) {
			return;
		}

		// Future migrations go here, keyed by version (the meta model rarely needs them).
		update_option( self::DB_VERSION_OPTION, DINKYCAL_VERSION, false );
	}
}
