<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\VenueList;
use Dinkycal\WP\Admin\VenueMerge;
use Dinkycal\WP\Admin\VenueTrash;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Venues\VenueRepository;

/**
 * M9: tidying up venues - possible duplicates, venues without events, merging.
 */
final class VenueCleanupTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        (new VenueTrash())->register();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    public function tear_down(): void
    {
        $_GET = [];
        unset($GLOBALS['pagenow']);

        parent::tear_down();
    }

    private function event_at(int $venue): int
    {
        return $this->create_event(['venue_id' => (string) $venue]);
    }

    public function testDuplicateGroupsFindSameNameAndSameAddress(): void
    {
        $a = $this->create_venue('Planetarium Bochum', 'Castroper Straße 67, 44791 Bochum');
        $b = $this->create_venue('planetarium  bochum (DE)', 'Anderswo');
        $c = $this->create_venue('Anderer Name', 'Castroper Straße 67 44791 Bochum');
        $d = $this->create_venue('Ganz anders', 'Woanders 1');

        $groups = VenueRepository::duplicate_groups();

        $this->assertCount(1, $groups);
        $this->assertEqualsCanonicalizing([$a, $b, $c], $groups[0], 'a chain of name and address matches is one group');
        $this->assertNotContains($d, $groups[0]);
    }

    public function testNoGroupsWithoutDuplicates(): void
    {
        $this->create_venue('One', 'Street 1');
        $this->create_venue('Two', 'Street 2');
        $this->create_venue('Three', '');
        $this->create_venue('Four', '');

        $this->assertSame([], VenueRepository::duplicate_groups(), 'empty addresses are not a match');
    }

    public function testVenuesWithoutEvents(): void
    {
        $used   = $this->create_venue('Used', 'A 1');
        $unused = $this->create_venue('Unused', 'B 2');
        $this->event_at($used);
        $trashed = $this->event_at($unused);
        wp_trash_post($trashed);

        $this->assertSame([$unused], VenueRepository::without_events(), 'events in the Trash do not count');
    }

    public function testMergeMovesEventsAndDeletesTheOthers(): void
    {
        $keep   = $this->create_venue('Keep', 'K 1');
        $gone_a = $this->create_venue('Gone A', 'A 1');
        $gone_b = $this->create_venue('Gone B', 'B 1');
        $e1     = $this->event_at($gone_a);
        $e2     = $this->event_at($gone_b);
        $e3     = $this->event_at($keep);

        $result = VenueRepository::merge($keep, [$keep, $gone_a, $gone_b]);

        $this->assertSame(2, $result['moved']);
        $this->assertSame(['Gone A', 'Gone B'], array_column($result['removed'], 'title'));
        $this->assertSame($keep, EventMeta::get($e1)['venue_id']);
        $this->assertSame($keep, EventMeta::get($e2)['venue_id']);
        $this->assertSame($keep, EventMeta::get($e3)['venue_id']);
        $this->assertNull(get_post($gone_a));
        $this->assertNull(get_post($gone_b));
        $this->assertNotNull(get_post($keep));
        $this->assertSame('', EventMeta::get($e1)['location'], 'the events point at the kept venue, no free text is left behind');
    }

    public function testMergeIgnoresThingsThatAreNotVenues(): void
    {
        $keep  = $this->create_venue('Keep');
        $other = $this->create_event();

        $result = VenueRepository::merge($keep, [$other]);

        $this->assertSame(0, $result['moved']);
        $this->assertNotNull(get_post($other), 'an event is never deleted by a venue merge');
    }

    /** @return list<int> */
    private function main_query_ids(string $check): array
    {
        global $pagenow, $wp_query, $wp_the_query;

        $pagenow = 'edit.php';
        set_current_screen('edit-dinkycal_venue');
        $_GET['dinkycal_check'] = $check;

        $list = new VenueList();
        add_action('pre_get_posts', [$list, 'apply_check_filter']);

        $wp_the_query = $wp_query = new WP_Query();
        $wp_query->query(['post_type' => 'dinkycal_venue', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1]);

        remove_action('pre_get_posts', [$list, 'apply_check_filter']);

        return array_map('intval', $wp_query->posts);
    }

    public function testCheckFilterRestrictsTheVenueList(): void
    {
        $used   = $this->create_venue('Used', 'A 1');
        $unused = $this->create_venue('Unused', 'B 2');
        $dup_a  = $this->create_venue('Twin', 'T 1');
        $dup_b  = $this->create_venue('twin', 'T 2');
        $this->event_at($used);
        $this->event_at($dup_a);
        $this->event_at($dup_b);

        $this->assertSame([$unused], $this->main_query_ids('unused'));
        $this->assertEqualsCanonicalizing([$dup_a, $dup_b], $this->main_query_ids('duplicates'));
        $this->assertCount(4, $this->main_query_ids(''), 'no filter, every venue');
    }

    public function testAnEmptyCheckResultMatchesNothing(): void
    {
        $this->create_venue('Alone', 'X 1');

        $this->assertSame([], $this->main_query_ids('duplicates'));
    }

    public function testBulkActionLeadsToTheMergePageAndNeedsTwoVenues(): void
    {
        $a = $this->create_venue('One');
        $b = $this->create_venue('Two');

        $list = new VenueList();

        $this->assertArrayHasKey('dinkycal_merge', $list->bulk_actions([]));
        $this->assertSame('x', $list->handle_bulk_action('x', 'trash', [$a, $b]), 'other actions are left alone');
        $this->assertSame('x', $list->handle_bulk_action('x', 'dinkycal_merge', [$a]), 'one venue cannot be merged');

        $url = $list->handle_bulk_action('x', 'dinkycal_merge', [$a, $b]);

        $this->assertStringContainsString('page=' . VenueMerge::PAGE, $url);
        $this->assertStringContainsString('venues=' . $a . ',' . $b, $url);
    }

    public function testMergePageSuggestsTheVenueWithTheMostEvents(): void
    {
        $few  = $this->create_venue('Few', 'F 1');
        $most = $this->create_venue('Most', 'M 1');
        $this->event_at($few);
        $this->event_at($most);
        $this->event_at($most);

        $_GET['venues'] = $few . ',' . $most;

        ob_start();
        (new VenueMerge())->render_page();
        $html = (string) ob_get_clean();

        $this->assertMatchesRegularExpression('/value="' . $most . '" checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="' . $few . '" checked/', $html);
        $this->assertStringContainsString('name="_wpnonce"', $html);
    }

    public function testMergePageIsClosedToPeopleWhoMayNotDelete(): void
    {
        $a = $this->create_venue('One');
        $b = $this->create_venue('Two');
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $_GET['venues'] = $a . ',' . $b;

        $this->expectException(WPDieException::class);
        add_filter('wp_die_handler', static fn () => static function ($message) {
            throw new WPDieException((string) $message);
        });

        (new VenueMerge())->render_page();
    }
}
