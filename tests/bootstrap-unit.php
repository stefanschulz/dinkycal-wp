<?php
/**
 * Bootstrap for the Unit suite - no WordPress, no database.
 *
 * Plugin files start with `defined( 'ABSPATH' ) || exit;`; a dummy ABSPATH satisfies that. Only code
 * whose methods call no WP function is exercised here (pure logic: validation, ICS writer, scope, ...).
 */

require_once __DIR__ . '/../vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}

require_once __DIR__ . '/../dinkycal-wp/src/autoload.php';
