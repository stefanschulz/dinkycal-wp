<?php

declare(strict_types=1);

use Dinkycal\WP\Activator;
use Dinkycal\WP\Capabilities;
use Dinkycal\WP\Plugin;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Time;

final class ActivationTest extends IntegrationTestCase
{
    public function testPostTypesAndTaxonomyAreRegistered(): void
    {
        $event = get_post_type_object('dinkycal_event');

        $this->assertNotNull($event);
        $this->assertTrue($event->public);
        $this->assertSame('termine', $event->has_archive);
        $this->assertSame('termine', $event->rewrite['slug']);
        $this->assertTrue($event->show_in_rest);
        $this->assertTrue(post_type_supports('dinkycal_event', 'thumbnail'));

        $venue = get_post_type_object('dinkycal_venue');

        $this->assertNotNull($venue);
        $this->assertFalse($venue->public);
        $this->assertTrue($venue->show_ui);

        $this->assertTrue(taxonomy_exists('dinkycal_category'));
        $this->assertFalse(is_taxonomy_hierarchical('dinkycal_category'));
    }

    public function testEditorMayManageEventsButAuthorMayNot(): void
    {
        $editor = self::factory()->user->create(['role' => 'editor']);
        $author = self::factory()->user->create(['role' => 'author']);
        $admin  = self::factory()->user->create(['role' => 'administrator']);

        foreach ([$editor, $admin] as $user_id) {
            $this->assertTrue(user_can($user_id, 'edit_dinkycal_events'));
            $this->assertTrue(user_can($user_id, 'publish_dinkycal_events'));
            $this->assertTrue(user_can($user_id, 'edit_dinkycal_venues'));
            $this->assertTrue(user_can($user_id, 'manage_dinkycal_categories'));
        }

        $this->assertFalse(user_can($author, 'edit_dinkycal_events'));
        $this->assertFalse(user_can($author, 'publish_dinkycal_events'));
    }

    public function testDefaultCategoriesExistAndActivationIsIdempotent(): void
    {
        Activator::activate();
        Activator::activate();

        $terms = get_terms(['taxonomy' => 'dinkycal_category', 'hide_empty' => false, 'fields' => 'slugs']);

        $this->assertIsArray($terms);
        $this->assertSame(1, count(array_keys($terms, 'konzerte', true)));
        $this->assertSame(1, count(array_keys($terms, 'verein', true)));
    }

    public function testSettingsAndVersionAreStored(): void
    {
        $this->assertSame(Settings::defaults(), Settings::all());
        $this->assertSame(DINKYCAL_VERSION, get_option(Plugin::DB_VERSION_OPTION));
    }

    public function testDeactivationRemovesCapabilitiesButKeepsData(): void
    {
        $editor  = self::factory()->user->create(['role' => 'editor']);
        $term_id = term_exists('verein', 'dinkycal_category');
        $this->assertNotEmpty($term_id);

        try {
            Activator::deactivate();
            wp_cache_flush();

            $this->assertFalse(user_can($editor, 'edit_dinkycal_events'));
            $this->assertNotEmpty(get_option(Settings::OPTION), 'settings stay on deactivation');
        } finally {
            // Restore the active state for the remaining tests.
            Plugin::register_content_types();
            Capabilities::grant();
        }

        $this->assertTrue(user_can($editor, 'edit_dinkycal_events'));
    }

    public function testTodayRespectsTheFilterAndRejectsInvalidValues(): void
    {
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', Time::today());

        add_filter('dinkycal_today', static fn () => '2027-07-18');
        $this->assertSame('2027-07-18', Time::today());
        remove_all_filters('dinkycal_today');

        add_filter('dinkycal_today', static fn () => '2027-02-31');
        $this->assertSame(wp_date('Y-m-d'), Time::today(), 'impossible dates fall back to the real today');
        remove_all_filters('dinkycal_today');
    }
}
