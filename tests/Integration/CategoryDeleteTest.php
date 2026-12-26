<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\CategoryScreen;
use Dinkycal\WP\Admin\Notices;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;

/**
 * Deleting a category says how many published events are left without one.
 */
final class CategoryDeleteTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        (new CategoryScreen())->register();
        Notices::take();
    }

    private function category(string $name): int
    {
        return (int) wp_insert_term($name, CategoryTaxonomy::NAME)['term_id'];
    }

    public function testPublishedEventsLeftWithoutACategoryAreCounted(): void
    {
        $gone  = $this->category('Weg damit');
        $other = $this->category('Bleibt');

        $events = [
            $this->create_event(),
            $this->create_event(),
            $this->create_event([], ['post_status' => 'draft']),
            $this->create_event(),
        ];

        foreach ($events as $event) {
            wp_set_object_terms($event, [$gone], CategoryTaxonomy::NAME);
        }

        // The last one has a second category and keeps it.
        wp_set_object_terms($events[3], [$gone, $other], CategoryTaxonomy::NAME);

        wp_delete_term($gone, CategoryTaxonomy::NAME);

        $notices = Notices::take();
        $this->assertCount(1, $notices);
        $this->assertSame('warning', $notices[0]['level']);
        $this->assertStringContainsString('"Weg damit" was deleted. 2 published events', $notices[0]['text']);
    }

    public function testAnUnusedCategoryIsDeletedQuietly(): void
    {
        wp_delete_term($this->category('Leer'), CategoryTaxonomy::NAME);

        $this->assertSame([], Notices::take());
    }
}
