<?php
/**
 * Bootstrap for the Integration suite - boots a real, disposable WordPress (WP core PHPUnit test
 * library, see bin/install-wp-tests.sh) against a disposable test database and loads the plugin.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// Must be defined before the WP core bootstrap file runs.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', __DIR__ . '/../vendor/yoast/phpunit-polyfills' );

$dinkycal_wp_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/wp-tests-lib/tests-lib';

if ( ! file_exists( "$dinkycal_wp_tests_dir/includes/functions.php" ) ) {
	fwrite( STDERR, "Could not find $dinkycal_wp_tests_dir/includes/functions.php - run bin/install-wp-tests.sh first." . PHP_EOL );
	exit( 1 );
}

require_once "$dinkycal_wp_tests_dir/includes/functions.php";

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/dinkycal-wp/dinkycal-wp.php';
	}
);

// Run the real activation routine once the post types can be registered (after `init`),
// exactly as activating the plugin in wp-admin does.
tests_add_filter(
	'init',
	static function () {
		\Dinkycal\WP\Activator::activate();
	},
	20
);

// install.php output would otherwise cause "headers already sent" warnings later in the run.
ob_start();
require "$dinkycal_wp_tests_dir/includes/bootstrap.php";
ob_end_clean();

require_once __DIR__ . '/Integration/IntegrationTestCase.php';
