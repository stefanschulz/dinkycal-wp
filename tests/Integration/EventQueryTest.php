<?php

declare(strict_types=1);

use Dinkycal\WP\Query\EventQuery;
use Dinkycal\WP\Query\Search;

/**
 * Time logic and ordering (boundary cases) plus search (specifications 02 and 04).
 */
final class EventQueryTest extends IntegrationTestCase
{
    public function tear_down(): void
    {
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    public function testUpcomingMeansEndDateTodayOrLater(): void
    {
        $this->set_today('2026-12-05');

        $this->create_event(['date_from' => '2026-12-04'], ['post_title' => 'Yesterday']);
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Today']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Tomorrow']);

        $this->assertSame(['Today', 'Tomorrow'], $this->titles(['scope' => 'upcoming']));
        $this->assertSame(['Yesterday'], $this->titles(['scope' => 'past']));
        $this->assertCount(3, $this->titles(['scope' => 'all']));
    }

    public function testMultiDayEventStaysUpcomingUntilItsLastDay(): void
    {
        $this->create_event(['date_from' => '2026-12-03', 'date_to' => '2026-12-06'], ['post_title' => 'Festival']);

        $this->set_today('2026-12-05');
        $this->assertSame(['Festival'], $this->titles(['scope' => 'upcoming']));

        $this->set_today('2026-12-06');
        $this->assertSame(['Festival'], $this->titles(['scope' => 'upcoming']));

        $this->set_today('2026-12-07');
        $this->assertSame([], $this->titles(['scope' => 'upcoming']));
        $this->assertSame(['Festival'], $this->titles(['scope' => 'past']));
    }

    public function testEventPastMidnightCountsAsItsEndDay(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'date_to' => '2026-12-06', 'time_from' => '22:00', 'time_to' => '03:00'], ['post_title' => 'Night']);

        $this->set_today('2026-12-06');
        $this->assertSame(['Night'], $this->titles(['scope' => 'upcoming']));
    }

    public function testTodayFollowsTheSiteTimeZoneNotTheServerZone(): void
    {
        foreach (['Pacific/Auckland', 'Pacific/Pago_Pago', 'Europe/Berlin'] as $zone) {
            update_option('timezone_string', $zone);

            $expected = (new DateTimeImmutable('now', new DateTimeZone($zone)))->format('Y-m-d');

            // Tolerate the (theoretical) midnight rollover between the two calls.
            $this->assertContains(\Dinkycal\WP\Time::today(), [$expected, (new DateTimeImmutable('now', new DateTimeZone($zone)))->format('Y-m-d')], $zone);
        }

        update_option('timezone_string', 'Europe/Berlin');
    }

    public function testOrderingAscendingUpcomingDescendingArchiveAndByStartTime(): void
    {
        $this->set_today('2026-12-10');

        $this->create_event(['date_from' => '2026-12-20', 'time_from' => '20:00'], ['post_title' => 'C late']);
        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'A']);
        $this->create_event(['date_from' => '2026-12-20', 'time_from' => '18:00'], ['post_title' => 'B early']);
        $this->create_event(['date_from' => '2026-11-01'], ['post_title' => 'Old 1']);
        $this->create_event(['date_from' => '2026-11-15'], ['post_title' => 'Old 2']);

        $this->assertSame(['A', 'B early', 'C late'], $this->titles(['scope' => 'upcoming']));
        $this->assertSame(['Old 2', 'Old 1'], $this->titles(['scope' => 'past']));
    }

    public function testDateRangeOnlyNarrowsTheScope(): void
    {
        $this->set_today('2026-12-01');

        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Early']);
        $this->create_event(['date_from' => '2026-12-20'], ['post_title' => 'Mid']);
        $this->create_event(['date_from' => '2027-02-01'], ['post_title' => 'Late']);
        $this->create_event(['date_from' => '2026-06-01'], ['post_title' => 'Gone']);

        $this->assertSame(['Mid'], $this->titles(['scope' => 'upcoming', 'from' => '2026-12-10', 'to' => '2026-12-31']));
        $this->assertSame(['Early', 'Mid', 'Late'], $this->titles(['scope' => 'upcoming', 'from' => '2026-01-01']), 'from never widens the scope to the past');
    }

    public function testCategoryClubAndNoticeFilters(): void
    {
        $this->set_today('2026-12-01');

        $this->create_event(['date_from' => '2026-12-05', 'club_event' => true], ['post_title' => 'Club']);
        $this->create_event(['date_from' => '2026-12-06', 'notice' => 'cancelled'], ['post_title' => 'Cancelled']);
        $this->create_event(['date_from' => '2026-12-07'], ['post_title' => 'Plain']);

        $this->assertSame(['Club'], $this->titles(['club' => true]));
        $this->assertSame(['Cancelled'], $this->titles(['notice' => 'cancelled']));
    }

    public function testDraftsAndTrashAreNotListedInPublicScopes(): void
    {
        $this->set_today('2026-12-01');

        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Live']);
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Draft', 'post_status' => 'draft']);
        $id = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Trashed']);
        wp_trash_post($id);

        $this->assertSame(['Live'], $this->titles(['scope' => 'upcoming']));
    }

    public function testUndatedDraftsAppearInTheAdminUpcomingView(): void
    {
        $this->set_today('2026-12-01');

        $this->create_event(['date_from' => ''], ['post_title' => 'No date yet', 'post_status' => 'draft']);
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Dated']);

        $titles = $this->titles(['scope' => 'upcoming', 'include_undated' => true, 'post_status' => ['publish', 'draft']]);

        $this->assertEqualsCanonicalizing(['No date yet', 'Dated'], $titles);
        $this->assertSame(['Dated'], $this->titles(['scope' => 'upcoming', 'post_status' => ['publish', 'draft']]));
    }

    public function testEventsWithoutAnyDateMetaStayVisibleInUnscopedLists(): void
    {
        wp_insert_post(['post_type' => 'dinkycal_event', 'post_status' => 'draft', 'post_title' => 'Raw draft']);

        $this->assertSame(['Raw draft'], $this->titles(['scope' => 'all', 'post_status' => 'draft']));
    }

    public function testCountsPerScope(): void
    {
        $this->set_today('2026-12-01');

        $this->create_event(['date_from' => '2026-12-05']);
        $this->create_event(['date_from' => '2026-12-06']);
        $this->create_event(['date_from' => '2026-01-06']);

        $this->assertSame(2, EventQuery::count('upcoming'));
        $this->assertSame(1, EventQuery::count('past'));
        $this->assertSame(3, EventQuery::count('all'));
    }

    public function testSearchFindsTitleDescriptionFreeTextAndVenueTitleAndRequiresAllWords(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke');

        $this->create_event(['date_from' => '2027-01-10'], ['post_title' => 'EM-Breakfast', 'post_content' => 'Ambient Frühstück']);
        $this->create_event(['date_from' => '2027-01-11', 'location' => 'Planetarium Bochum'], ['post_title' => 'Hello']);
        $this->create_event(['date_from' => '2027-01-12', 'venue_id' => (string) $venue], ['post_title' => 'Concert']);

        $this->assertSame(['EM-Breakfast'], $this->titles(['search' => 'breakfast']));
        $this->assertSame(['EM-Breakfast'], $this->titles(['search' => 'frühstück']));
        $this->assertSame(['Hello'], $this->titles(['search' => 'planetarium']));
        $this->assertSame(['Concert'], $this->titles(['search' => 'goeke']));
        $this->assertSame(['Hello'], $this->titles(['search' => 'hello bochum']), 'all words must match');
        $this->assertSame([], $this->titles(['search' => 'hello goeke']));
    }

    public function testSearchIsSafeAgainstSqlMetaCharacters(): void
    {
        $this->create_event([], ['post_title' => '100% real']);

        $this->assertSame(['100% real'], $this->titles(['search' => '100%']));
        $this->assertSame([], $this->titles(['search' => "'; DROP TABLE x; --"]));
        $this->assertSame(['"quoted phrase"'], array_map(static fn ($w) => '"' . $w . '"', Search::words('"quoted phrase"')));
    }

    public function testInvalidParametersAreIgnored(): void
    {
        $this->set_today('2026-12-01');
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'A']);

        $this->assertSame(['A'], $this->titles(['scope' => 'bogus', 'from' => 'nonsense', 'to' => '2026-99-99', 'category' => '']));
    }

    public function testEqualEventsKeepAFixedOrderAcrossPages(): void
    {
        $ids = [];

        for ($i = 0; $i < 5; ++$i) {
            $ids[] = $this->create_event(['date_from' => '2027-05-05', 'time_from' => '20:00'], ['post_title' => 'Zwilling']);
        }

        $seen = [];

        foreach ([1, 2, 3] as $page) {
            $query = new WP_Query(\Dinkycal\WP\Query\EventQuery::args(['scope' => 'all', 'limit' => 2, 'paged' => $page]));
            $this->assertStringContainsString('.ID ASC', $query->request);
            $seen = array_merge($seen, wp_list_pluck($query->posts, 'ID'));
        }

        $this->assertSame($ids, $seen);
    }
}
