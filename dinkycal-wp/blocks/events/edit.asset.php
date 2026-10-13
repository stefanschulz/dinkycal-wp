<?php
/**
 * Read by WordPress alongside edit.js (same basename): script dependencies and version.
 *
 * @package Dinkycal\WP
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-core-data' ),
	'version'      => DINKYCAL_VERSION,
);
