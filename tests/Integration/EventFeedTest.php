<?php

declare(strict_types=1);

use Dinkycal\WP\Feeds\EventFeed;
use Dinkycal\WP\Frontend\LegacyRedirects;
use Dinkycal\WP\Settings\Settings;

/**
 * M9: the RSS/Atom feed of the archive (ordered by event date) and the redirects of old addresses.
 */
final class EventFeedTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-10-13');
        update_option('date_format', 'F j, Y');
        update_option('time_format', 'H:i');
        update_option(Settings::OPTION, Settings::defaults());
        (new EventFeed())->register();
    }

    public function tear_down(): void
    {
        remove_all_filters('dinkycal_today');
        remove_all_actions('pre_get_posts');

        parent::tear_down();
    }

    /** @return list<string> Titles in feed order. */
    private function feed_titles(): array
    {
        global $wp_query, $wp_the_query;

        $wp_the_query = $wp_query = new WP_Query();
        $wp_query->query(['post_type' => 'dinkycal_event', 'feed' => 'rss2']);

        return array_map(static fn ($post) => $post->post_title, $wp_query->posts);
    }

    public function testTheFeedListsUpcomingEventsEarliestFirst(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'December', 'post_date' => '2026-01-01 10:00:00']);
        $this->create_event(['date_from' => '2026-10-17'], ['post_title' => 'October', 'post_date' => '2026-03-01 10:00:00']);
        $this->create_event(['date_from' => '2026-09-01'], ['post_title' => 'Past', 'post_date' => '2026-09-02 10:00:00']);
        $this->create_event(['date_from' => '2026-11-14'], ['post_title' => 'November', 'post_date' => '2026-06-01 10:00:00']);

        $this->assertSame(['October', 'November', 'December'], $this->feed_titles(), 'event date, not publication date; past events are left out');
    }

    public function testNormalQueriesAreLeftAlone(): void
    {
        global $wp_query, $wp_the_query;

        $wp_the_query = $wp_query = $query = new WP_Query();
        $query->set('post_type', 'dinkycal_event');
        $query->set('posts_per_page', 7);

        (new EventFeed())->order_feed($query);

        $this->assertSame(7, $query->get('posts_per_page'), 'only feeds are changed');
        $this->assertEmpty($query->get('meta_query'));
    }

    public function testTheTitleStartsWithTheDate(): void
    {
        $id = $this->create_event(['date_from' => '2026-10-17'], ['post_title' => 'Awakenings All-Dayer']);
        $GLOBALS['post'] = get_post($id);

        $this->assertSame('17.10. – Awakenings All-Dayer', (new EventFeed())->title('Awakenings All-Dayer'));

        $next = $this->create_event(['date_from' => '2027-03-20'], ['post_title' => 'Next year']);
        $GLOBALS['post'] = get_post($next);

        $this->assertSame('20.03.2027 – Next year', (new EventFeed())->title('Next year'), 'another year is spelled out');
    }

    public function testOtherPostsKeepTheirTitle(): void
    {
        $GLOBALS['post'] = get_post(self::factory()->post->create(['post_title' => 'Blog']));

        $this->assertSame('Blog', (new EventFeed())->title('Blog'));
    }

    public function testTheTextStartsWithDateAndVenue(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Bochum');
        $id    = $this->create_event(['date_from' => '2026-12-05', 'time_from' => '10:30', 'venue_id' => (string) $venue]);
        $GLOBALS['post'] = get_post($id);

        $text = (new EventFeed())->lead_in('<p>Body</p>');

        $this->assertStringStartsWith('<p>', $text);
        $this->assertStringContainsString('December 5, 2026', $text);
        $this->assertStringContainsString('Gasthaus Goeke', $text);
        $this->assertStringEndsWith('<p>Body</p>', $text);
    }

    public function testLegacyAddressesMapToTheNewOnes(): void
    {
        $base = home_url('/termine/');

        $this->assertSame($base, LegacyRedirects::target('news/Termine.html'));
        $this->assertSame($base . '?ansicht=archiv&von=2024-01-01&bis=2024-12-31', LegacyRedirects::target('/news/Termine2024.html'));
        $this->assertSame(home_url('/termine/feed/atom/'), LegacyRedirects::target('atom/Termine.xml'));
        $this->assertSame('', LegacyRedirects::target('news/Termine.php'));
        $this->assertSame('', LegacyRedirects::target('news/Termine20.html'));
        $this->assertSame('', LegacyRedirects::target('anything/else'));
    }

    public function testLegacyAddressesFollowAChangedArchiveAddress(): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['archive_slug' => 'konzerte']));

        $this->assertSame(home_url('/konzerte/'), LegacyRedirects::target('news/Termine.html'));
    }

    public function testTheRedirectsAreOffByDefault(): void
    {
        $this->assertFalse(Settings::defaults()['legacy_redirects']);
        $this->assertTrue(Settings::sanitize(['legacy_redirects' => '1'])['legacy_redirects']);
        $this->assertFalse(Settings::sanitize([])['legacy_redirects']);
    }
}
