<?php

declare(strict_types=1);

use Dinkycal\WP\Activator;
use Dinkycal\WP\Capabilities;
use Dinkycal\WP\Plugin;
use Dinkycal\WP\Settings\Settings;

/**
 * uninstall.php: keeps content by default, deletes it only when the setting says so.
 */
final class UninstallTest extends IntegrationTestCase
{
    public function tear_down(): void
    {
        // Restore the active state (roles live outside the test transaction).
        Activator::activate();

        parent::tear_down();
    }

    private function runUninstall(): void
    {
        if (!defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'dinkycal-wp/dinkycal-wp.php');
        }

        include DINKYCAL_DIR . 'uninstall.php';
        wp_cache_flush();
    }

    public function testDataIsKeptByDefaultButOptionsAndCapabilitiesAreRemoved(): void
    {
        $event = $this->create_event();
        $editor = self::factory()->user->create(['role' => 'editor']);

        $this->runUninstall();

        $this->assertNotNull(get_post($event), 'events survive the uninstall');
        $this->assertFalse(get_option(Settings::OPTION));
        $this->assertFalse(get_option(Plugin::DB_VERSION_OPTION));
        $this->assertFalse(user_can($editor, 'edit_dinkycal_events'));
        $this->assertNotEmpty(term_exists('verein', 'dinkycal_category'), 'categories survive too');
    }

    public function testDataIsDeletedWhenTheSettingSaysSo(): void
    {
        $event = $this->create_event();
        $venue = $this->create_venue('Goeke');

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['uninstall_delete_data' => true]));

        $this->runUninstall();

        $this->assertNull(get_post($event));
        $this->assertNull(get_post($venue));
        $this->assertEmpty(term_exists('verein', 'dinkycal_category'));
        $this->assertFalse(get_option(Settings::OPTION));
    }

    public function testCapabilityListIsCompletelyRevoked(): void
    {
        $this->runUninstall();

        $editor = get_role('editor');

        foreach (Capabilities::all() as $cap) {
            $this->assertFalse($editor->has_cap($cap), $cap);
        }
    }
}
