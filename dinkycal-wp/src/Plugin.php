<?php
/**
 * Plugin bootstrap.
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP;

use Dinkycal\WP\Admin\CategoryScreen;
use Dinkycal\WP\Admin\DuplicateAction;
use Dinkycal\WP\Admin\EventBulk;
use Dinkycal\WP\Admin\EventList;
use Dinkycal\WP\Admin\EventMetabox;
use Dinkycal\WP\Admin\Handbook;
use Dinkycal\WP\Admin\Help;
use Dinkycal\WP\Admin\ImportExportPage;
use Dinkycal\WP\Admin\Notices;
use Dinkycal\WP\Admin\Privacy;
use Dinkycal\WP\Admin\PublishGuard;
use Dinkycal\WP\Admin\SettingsPage;
use Dinkycal\WP\Admin\VenueList;
use Dinkycal\WP\Admin\VenueMerge;
use Dinkycal\WP\Admin\VenueMetabox;
use Dinkycal\WP\Admin\VenuePicker;
use Dinkycal\WP\Admin\VenueTrash;
use Dinkycal\WP\Cli\Commands;
use Dinkycal\WP\Feeds\EventFeed;
use Dinkycal\WP\Feeds\FeedEndpoint;
use Dinkycal\WP\Feeds\SingleIcs;
use Dinkycal\WP\Frontend\Archive;
use Dinkycal\WP\Frontend\Blocks\EventBlock;
use Dinkycal\WP\Frontend\Blocks\EventsBlock;
use Dinkycal\WP\Frontend\Blocks\NextEventBlock;
use Dinkycal\WP\Frontend\LegacyRedirects;
use Dinkycal\WP\Frontend\OpenGraph;
use Dinkycal\WP\Frontend\Shortcodes;
use Dinkycal\WP\Frontend\Single;
use Dinkycal\WP\Frontend\Slugs;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Query\Search;
use Dinkycal\WP\Schema\JsonLd;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Venues\Position;
use Dinkycal\WP\Venues\VenueMeta;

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
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'dinkycal', Commands::class );
		}

		add_action( 'init', array( new EventMeta(), 'register' ) );
		add_action( 'init', array( new VenueMeta(), 'register' ) );
		// Events and venues are forms; the exchange format does not carry blocks.
		add_filter(
			'use_block_editor_for_post_type',
			static fn ( bool $enabled, string $type ): bool => in_array( $type, array( EventPostType::NAME, VenuePostType::NAME ), true ) ? false : $enabled,
			10,
			2
		);
		( new Search() )->register();
		( new VenueTrash() )->register();
		( new Position() )->register();
		( new VenueMerge() )->register();
		( new Archive() )->register();
		( new Single() )->register();
		( new Rewrite() )->register();
		( new FeedEndpoint() )->register();
		( new EventFeed() )->register();
		( new LegacyRedirects() )->register();
		( new SingleIcs() )->register();
		( new JsonLd() )->register();
		( new OpenGraph() )->register();
		( new Slugs() )->register();
		( new Shortcodes() )->register();
		add_action( 'init', array( new EventsBlock(), 'register' ) );
		add_action( 'init', array( new NextEventBlock(), 'register' ) );
		add_action( 'init', array( new EventBlock(), 'register' ) );
		Updater::register();
		( new PublishGuard() )->register();

		if ( is_admin() ) {
			( new Notices() )->register();
			( new EventMetabox() )->register();
			( new EventList() )->register();
			( new EventBulk() )->register();
			( new CategoryScreen() )->register();
			( new DuplicateAction() )->register();
			( new VenueMetabox() )->register();
			( new VenueList() )->register();
			( new VenuePicker() )->register();
			( new Help() )->register();
			( new Handbook() )->register();
			( new Privacy() )->register();
			( new ImportExportPage() )->register();
			( new SettingsPage() )->register();
		}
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
		( new TagTaxonomy() )->register();
		( new EventPostType() )->register();
		( new VenuePostType() )->register();
	}

	/**
	 * Rewrite the permalink rules once after the addresses were changed in the settings. Rules are never
	 * flushed on ordinary requests.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( get_option( Settings::FLUSH_FLAG ) ) {
			delete_option( Settings::FLUSH_FLAG );
			flush_rewrite_rules();
		}
	}

	/**
	 * Run migrations when the stored version differs from the code version.
	 */
	public function maybe_upgrade(): void {
		$installed = get_option( self::DB_VERSION_OPTION );

		if ( DINKYCAL_VERSION === $installed ) {
			return;
		}

		// New capabilities (for example for tags) come with an update; granting is idempotent.
		Capabilities::grant();

		// 0.11.0: the club flag became the club tag.
		if ( false === $installed || version_compare( (string) $installed, '0.11.0', '<' ) ) {
			Migration::club_flag_to_tag();
		}

		update_option( self::DB_VERSION_OPTION, DINKYCAL_VERSION, false );
	}
}
