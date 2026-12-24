<?php
/**
 * Plugin Name:       DinkyCal WP
 * Description:       Slim event calendar: events, tags, reusable venues, tours, blocks, iCalendar feed and schema.org data. No cookies; nothing is loaded from third parties unless a visitor clicks for a map.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            Stefan Schulz
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       dinkycal
 * Domain Path:       /languages
 * Update URI:        https://www.the-loom.de/extensions/dinkycal-wp/
 *
 * Concept and exchange format ported from DinkyCal (Joomla).
 *
 * @package Dinkycal\WP
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'DINKYCAL_VERSION' ) ) {
	return; // Already loaded (e.g. two copies of the plugin folder).
}

$dinkycal_header = get_file_data( __FILE__, array( 'Version' => 'Version' ) );

define( 'DINKYCAL_VERSION', $dinkycal_header['Version'] );
define( 'DINKYCAL_FILE', __FILE__ );
define( 'DINKYCAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'DINKYCAL_URL', plugin_dir_url( __FILE__ ) );

unset( $dinkycal_header );

require_once DINKYCAL_DIR . 'src/autoload.php';
require_once DINKYCAL_DIR . 'src/functions.php';

register_activation_hook( __FILE__, array( \Dinkycal\WP\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Dinkycal\WP\Activator::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Dinkycal\WP\Plugin::class, 'boot' ) );
