<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\DuplicateAction;
use Dinkycal\WP\Admin\EventList;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Tags;

/**
 * Admin list: columns, views, filters, search, bulk actions, duplicate.
 */
final class EventListTest extends IntegrationTestCase
{
    private EventList $list;

    public function set_up(): void
    {
        parent::set_up();

        $this->list = new EventList();
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
    }

    public function tear_down(): void
    {
        $_GET = [];
        remove_all_filters('dinkycal_today');
        unset($GLOBALS['pagenow']);

        parent::tear_down();
    }

    /**
     * Run the list screen query with the given GET parameters.
     *
     * @param array<string, string> $get
     * @return string[]
     */
    private function listTitles(array $get = []): array
    {
        global $pagenow;

        set_current_screen('edit-dinkycal_event');
        $pagenow = 'edit.php';
        $_GET    = $get;

        $query = new WP_Query();
        $query->query_vars = ['post_type' => 'dinkycal_event', 's' => $get['s'] ?? '', 'posts_per_page' => 50];

        if (isset($get['post_status'])) {
            $query->query_vars['post_status'] = $get['post_status']; // wp() copies this from the request on the real screen
        }

        // pre_get_posts only acts on the main query; emulate that.
        $GLOBALS['wp_the_query'] = $query;
        $this->list->pre_get_posts($query);

        $result = $query->query($query->query_vars);

        return array_map(static fn ($post) => $post->post_title, $result);
    }

    public function testColumnsFollowTheSpecificationOrder(): void
    {
        $columns = $this->list->columns(['cb' => '<input>', 'title' => 'Title', 'author' => 'Author', 'date' => 'Date']);

        $this->assertSame(
            ['cb', 'title', 'dinkycal_date', 'dinkycal_venue', 'taxonomy-dinkycal_category', 'taxonomy-dinkycal_tag', 'dinkycal_status'],
            array_keys($columns)
        );
    }

    public function testDateColumnFormats(): void
    {
        $base = ['date_from' => '2026-12-05', 'date_to' => '2026-12-05', 'time_from' => '', 'time_to' => ''];

        $this->assertSame('05.12.2026', EventList::format_date($base));
        $this->assertSame('05.12.2026 10:30', EventList::format_date(array_merge($base, ['time_from' => '10:30'])));
        $this->assertSame('05.12.2026 10:30 – 12:00', EventList::format_date(array_merge($base, ['time_from' => '10:30', 'time_to' => '12:00'])));
        $this->assertSame('05.12.2026 – 07.12.2026', EventList::format_date(array_merge($base, ['date_to' => '2026-12-07'])));
        $this->assertSame('No date', EventList::format_date(array_merge($base, ['date_from' => '', 'date_to' => ''])));
    }

    public function testDefaultViewIsUpcomingAscendingAndArchiveIsDescending(): void
    {
        $this->set_today('2026-12-10');

        $this->create_event(['date_from' => '2026-12-20'], ['post_title' => 'Later']);
        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'Sooner']);
        $this->create_event(['date_from' => '2026-11-01'], ['post_title' => 'Old 1']);
        $this->create_event(['date_from' => '2026-11-15'], ['post_title' => 'Old 2']);

        $this->assertSame(['Sooner', 'Later'], $this->listTitles());
        $this->assertSame(['Old 2', 'Old 1'], $this->listTitles(['dinkycal_view' => 'past']));
        $this->assertSame(['Later', 'Sooner', 'Old 2', 'Old 1'], $this->listTitles(['dinkycal_view' => 'all']));
    }

    public function testDateColumnIsSortable(): void
    {
        $this->set_today('2026-12-10');

        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'A']);
        $this->create_event(['date_from' => '2026-12-20'], ['post_title' => 'B']);

        $this->assertSame(['B', 'A'], $this->listTitles(['orderby' => 'dinkycal_date', 'order' => 'desc']));
        $this->assertSame(['A', 'B'], $this->listTitles(['orderby' => 'dinkycal_date', 'order' => 'asc']));
    }

    public function testUndatedDraftIsShownInUpcomingAndDraftsViews(): void
    {
        $this->set_today('2026-12-10');

        $this->create_event(['date_from' => ''], ['post_title' => 'Undated', 'post_status' => 'draft']);
        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'Dated']);

        $this->assertContains('Undated', $this->listTitles());
        $this->assertSame(['Undated'], $this->listTitles(['post_status' => 'draft']));
    }

    public function testFilters(): void
    {
        $this->set_today('2026-12-01');
        $venue = $this->create_venue('Goeke');
        $term  = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];

        $a = $this->create_event(['date_from' => '2026-12-05', 'venue_id' => (string) $venue, 'club_event' => true, 'notice' => 'soldout'], ['post_title' => 'A']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'B']);
        wp_set_object_terms($a, [$term], CategoryTaxonomy::NAME);

        $this->assertSame(['A'], $this->listTitles(['dinkycal_venue' => (string) $venue]));
        $this->assertSame(['A'], $this->listTitles(['dinkycal_club' => '1']));
        $this->assertSame(['B'], $this->listTitles(['dinkycal_club' => '0']), 'non-club events only');
        $this->assertSame(['A', 'B'], $this->listTitles(['dinkycal_club' => '']));
        $this->assertSame(['A'], $this->listTitles(['dinkycal_notice' => 'soldout']));
        $this->assertSame(['A'], $this->listTitles(['dinkycal_cat' => 'verein']));
        $this->assertSame(['B'], $this->listTitles(['dinkycal_from' => '2026-12-06', 'dinkycal_to' => '2026-12-31']));
    }

    public function testSearchByTextFreeTextVenueAndId(): void
    {
        $this->set_today('2026-12-01');
        $venue = $this->create_venue('Gasthaus Goeke');

        $a = $this->create_event(['date_from' => '2026-12-05', 'venue_id' => (string) $venue], ['post_title' => 'Breakfast']);
        $this->create_event(['date_from' => '2026-12-06', 'location' => 'Planetarium'], ['post_title' => 'Hello']);

        $this->assertSame(['Breakfast'], $this->listTitles(['s' => 'goeke']));
        $this->assertSame(['Hello'], $this->listTitles(['s' => 'planetarium']));
        $this->assertSame(['Breakfast'], $this->listTitles(['s' => 'id:' . $a]));
    }

    public function testNoticeBadgeShowsNextToTheTitle(): void
    {
        $id = $this->create_event(['notice' => 'cancelled']);
        $custom = $this->create_event(['notice' => 'changed', 'notice_text' => 'New hall']);
        $none = $this->create_event();

        $this->assertSame(['dinkycal_notice' => 'Cancelled'], $this->list->post_states([], get_post($id)));
        $this->assertSame(['dinkycal_notice' => 'New hall'], $this->list->post_states([], get_post($custom)));
        $this->assertSame([], $this->list->post_states([], get_post($none)));
    }

    public function testViewsHaveCounts(): void
    {
        $this->set_today('2026-12-10');
        $this->create_event(['date_from' => '2026-12-12']);
        $this->create_event(['date_from' => '2026-11-01']);
        $this->create_event(['date_from' => '2026-12-13'], ['post_status' => 'draft']);

        $views = $this->list->views([]);

        $this->assertSame(['upcoming', 'past', 'all', 'draft'], array_keys($views));
        $this->assertStringContainsString('(2)', $views['upcoming']);
        $this->assertStringContainsString('(1)', $views['past']);
        $this->assertStringContainsString('(3)', $views['all']);
        $this->assertStringContainsString('(1)', $views['draft']);
        $this->assertStringContainsString('class="current"', $views['upcoming']);
    }

    public function testBulkActionsPublishDraftAndClubMark(): void
    {
        $draft   = $this->create_event([], ['post_status' => 'draft']);
        $undated = $this->create_event(['date_from' => ''], ['post_status' => 'draft']);
        $loose   = $this->create_event([], ['post_status' => 'draft']);
        $this->categorise($draft);
        $this->categorise($undated);

        $url = $this->list->handle_bulk_actions('http://example.org/', 'dinkycal_publish', [$draft, $undated, $loose]);

        $this->assertSame('publish', get_post_status($draft));
        $this->assertSame('draft', get_post_status($undated), 'events without a date are skipped');
        $this->assertSame('draft', get_post_status($loose), 'events without a category are skipped');
        $this->assertStringContainsString('dinkycal_bulk_changed=1', $url);
        $this->assertStringContainsString('dinkycal_bulk_skipped=2', $url);

        $this->list->handle_bulk_actions('http://example.org/', 'dinkycal_club_on', [$draft]);
        $this->assertTrue(Tags::is_club($draft));

        $this->list->handle_bulk_actions('http://example.org/', 'dinkycal_club_off', [$draft]);
        $this->assertFalse(Tags::is_club($draft));

        $this->list->handle_bulk_actions('http://example.org/', 'dinkycal_draft', [$draft]);
        $this->assertSame('draft', get_post_status($draft));
    }

    public function testBulkActionsRespectPermissions(): void
    {
        $post_id = $this->create_event([], ['post_status' => 'draft']);

        wp_set_current_user(self::factory()->user->create(['role' => 'author']));
        $this->list->handle_bulk_actions('http://example.org/', 'dinkycal_publish', [$post_id]);

        $this->assertSame('draft', get_post_status($post_id));
    }

    public function testDuplicateCreatesADraftWithAllFieldsExceptTheImportSource(): void
    {
        $venue = $this->create_venue('Goeke');
        $term  = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];

        $source = $this->create_event(
            [
                'date_from'  => '2026-12-05',
                'time_from'  => '10:30',
                'venue_id'   => (string) $venue,
                'performers' => 'Lunaar',
                'club_event' => true,
                'links'      => [['label' => 'Venue', 'url' => 'https://example.org']],
                'source_id'  => 'dinkycal:12',
            ],
            ['post_title' => 'EM-Breakfast', 'post_content' => '<p>Text</p>']
        );
        wp_set_object_terms($source, [$term], CategoryTaxonomy::NAME);

        $copy = DuplicateAction::duplicate($source);

        $this->assertGreaterThan(0, $copy);
        $this->assertNotSame($source, $copy);
        $this->assertSame('draft', get_post_status($copy));
        $this->assertSame('EM-Breakfast', get_the_title($copy));
        $this->assertSame('<p>Text</p>', get_post_field('post_content', $copy));

        $meta = EventMeta::get($copy);

        $this->assertSame('2026-12-05', $meta['date_from']);
        $this->assertSame('10:30', $meta['time_from']);
        $this->assertSame($venue, $meta['venue_id']);
        $this->assertSame('Lunaar', $meta['performers']);
        $this->assertTrue(Tags::is_club($copy), 'tags are copied');
        $this->assertCount(1, $meta['links']);
        $this->assertSame('', $meta['source_id'], 'the import source id is not copied');
        $this->assertSame([(int) $term], array_map('intval', wp_get_object_terms($copy, CategoryTaxonomy::NAME, ['fields' => 'ids'])));
        $this->assertSame('publish', get_post_status($source), 'the original is untouched');
    }

    public function testDuplicateRowActionNeedsPermissionAndALink(): void
    {
        $post_id = $this->create_event();
        $actions = $this->list->row_actions([], get_post($post_id));

        $this->assertArrayHasKey('dinkycal_duplicate', $actions);
        $this->assertStringContainsString('_wpnonce=', $actions['dinkycal_duplicate']);

        wp_set_current_user(self::factory()->user->create(['role' => 'author']));

        $this->assertSame([], $this->list->row_actions([], get_post($post_id)));
    }

    public function testDuplicateOfANonEventFails(): void
    {
        $this->assertSame(0, DuplicateAction::duplicate(self::factory()->post->create()));
    }
}
