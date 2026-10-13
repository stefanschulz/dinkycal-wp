<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\QuickLinks;
use Dinkycal\WP\Frontend\Renderer;

/**
 * The link to the public events page in the admin menu and the admin bar.
 */
final class QuickLinksTest extends IntegrationTestCase
{
    public function testMenuLinkPointsToTheEventsPage(): void
    {
        global $submenu;

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $submenu['edit.php?post_type=dinkycal_event'] = [[ 'All Events', 'edit_dinkycal_events', 'edit.php?post_type=dinkycal_event' ]];

        (new QuickLinks())->add_menu_link();

        $last = end($submenu['edit.php?post_type=dinkycal_event']);

        $this->assertSame('View events page', $last[0]);
        $this->assertSame(Renderer::archive_url(), $last[2]);
        $this->assertStringContainsString('post_type=dinkycal_event', $last[2]);
    }

    public function testMenuLinkIsNotAddedWithoutPermission(): void
    {
        global $submenu;

        wp_set_current_user(self::factory()->user->create(['role' => 'author']));
        $submenu['edit.php?post_type=dinkycal_event'] = [[ 'All Events', 'edit_dinkycal_events', 'edit.php?post_type=dinkycal_event' ]];

        (new QuickLinks())->add_menu_link();

        $this->assertCount(1, $submenu['edit.php?post_type=dinkycal_event']);
    }

    public function testAdminBarLinkSitsUnderTheSiteName(): void
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        $bar = new WP_Admin_Bar();
        (new QuickLinks())->add_admin_bar_link($bar);

        $node = $bar->get_node('dinkycal-events-page');

        $this->assertNotNull($node);
        $this->assertSame('site-name', $node->parent);
        $this->assertSame(Renderer::archive_url(), $node->href);
    }

    public function testAdminBarLinkIsHiddenFromVisitors(): void
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

        wp_set_current_user(0);

        $bar = new WP_Admin_Bar();
        (new QuickLinks())->add_admin_bar_link($bar);

        $this->assertNull($bar->get_node('dinkycal-events-page'));
    }
}
