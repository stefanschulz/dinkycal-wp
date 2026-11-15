<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\EventBulk;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Tours\Tours;

/**
 * M9: bulk changes that need a value: category, venue, tour.
 */
final class EventBulkTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
    }

    public function tear_down(): void
    {
        $_GET = [];

        parent::tear_down();
    }

    public function testTheActionsLeadToTheConfirmationPage(): void
    {
        $bulk = new EventBulk();

        $this->assertSame(
            ['dinkycal_set_category', 'dinkycal_set_venue', 'dinkycal_remove_venue', 'dinkycal_set_tour', 'dinkycal_remove_tour'],
            array_keys($bulk->bulk_actions([]))
        );
        $this->assertSame('x', $bulk->handle_bulk_action('x', 'dinkycal_publish', [1]), 'other actions are left to the list');

        $url = $bulk->handle_bulk_action('x', 'dinkycal_set_venue', [4, 5]);

        $this->assertStringContainsString('page=' . EventBulk::PAGE, $url);
        $this->assertStringContainsString('kind=venue', $url);
        $this->assertStringContainsString('events=4,5', $url);
    }

    public function testSetCategory(): void
    {
        $a    = $this->create_event();
        $b    = $this->create_event();
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];

        $this->assertSame(2, EventBulk::apply('category', (string) $term, [$a, $b]));
        $this->assertSame([$term, $term], [(int) wp_get_object_terms($a, CategoryTaxonomy::NAME, ['fields' => 'ids'])[0], (int) wp_get_object_terms($b, CategoryTaxonomy::NAME, ['fields' => 'ids'])[0]]);

        EventBulk::apply('category', '0', [$a]);
        $this->assertSame([], wp_get_object_terms($a, CategoryTaxonomy::NAME, ['fields' => 'ids']), 'none removes the category');
    }

    public function testAnUnknownCategoryChangesNothing(): void
    {
        $a = $this->create_event();

        $this->assertSame(0, EventBulk::apply('category', '999999', [$a]));
    }

    public function testSetAndRemoveVenue(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65');
        $a     = $this->create_event(['location' => 'Somewhere']);
        $b     = $this->create_event();

        $this->assertSame(2, EventBulk::apply('venue', (string) $venue, [$a, $b]));
        $this->assertSame($venue, EventMeta::get($a)['venue_id']);

        $this->assertSame(2, EventBulk::apply('remove_venue', '', [$a, $b]));
        $meta = EventMeta::get($a);
        $this->assertSame(0, $meta['venue_id']);
        $this->assertSame('Gasthaus Goeke', $meta['location'], 'name and address stay as free text');
        $this->assertSame('Josephinenstraße 65', $meta['address']);
    }

    public function testOnlyRealVenuesCanBeSet(): void
    {
        $a = $this->create_event();

        $this->assertSame(0, EventBulk::apply('venue', (string) $a, [$a]), 'an event is not a venue');
        $this->assertSame(0, EventBulk::apply('venue', '0', [$a]));
    }

    public function testNewTourFromTheSelectionAndJoiningAnExistingOne(): void
    {
        $a = $this->create_event();
        $b = $this->create_event();
        $c = $this->create_event();

        EventBulk::apply('tour', 'new', [$a, $b]);
        $key = EventMeta::get($a)['tour'];

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $key);
        $this->assertSame($key, EventMeta::get($b)['tour'], 'one key for the whole selection');
        $this->assertSame(2, Tours::count($key));

        EventBulk::apply('tour', $key, [$c]);
        $this->assertSame(3, Tours::count($key));

        EventBulk::apply('remove_tour', '', [$a]);
        $this->assertSame('', EventMeta::get($a)['tour']);
        $this->assertSame(2, Tours::count($key));
    }

    public function testAMadeUpTourKeyChangesNothing(): void
    {
        $a = $this->create_event();

        $this->assertSame(0, EventBulk::apply('tour', 'not a key!', [$a]));
        $this->assertSame('', EventMeta::get($a)['tour']);
    }

    public function testThePageNamesTheNumberOfEvents(): void
    {
        $a = $this->create_event(['date_from' => '2027-01-15'], ['post_title' => 'First']);
        $b = $this->create_event(['date_from' => '2027-01-16'], ['post_title' => 'Second']);

        $_GET = ['kind' => 'tour', 'events' => $a . ',' . $b . ',999999'];

        ob_start();
        (new EventBulk())->render_page();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('2 events will be changed.', $html, 'unknown IDs are dropped');
        $this->assertStringContainsString('First', $html);
        $this->assertStringContainsString('A new tour with these events', $html);
        $this->assertStringContainsString('name="_wpnonce"', $html);
    }

    public function testPeopleWhoMayNotEditEventsGetNothing(): void
    {
        $event = $this->create_event();
        wp_set_current_user(self::factory()->user->create(['role' => 'author']));

        $_GET = ['kind' => 'remove_tour', 'events' => (string) $event];

        $level = ob_get_level();
        ob_start();

        try {
            (new EventBulk())->render_page();
            $this->fail('the page must refuse');
        } catch (WPDieException) {
            $this->assertTrue(true);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
