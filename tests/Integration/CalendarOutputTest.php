<?php

declare(strict_types=1);

use Dinkycal\WP\Feeds\FeedEndpoint;
use Dinkycal\WP\Feeds\IcalEvent;
use Dinkycal\WP\Feeds\SingleIcs;
use Dinkycal\WP\Frontend\OpenGraph;
use Dinkycal\WP\Frontend\SingleRenderer;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Rewrite;
use Dinkycal\WP\Schema\JsonLd;
use Dinkycal\WP\Settings\Settings;

/**
 * M5: iCalendar feed, single ICS, "add to calendar", JSON-LD, Open Graph, rewrite rules.
 */
final class CalendarOutputTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option(Settings::OPTION, Settings::defaults());
        update_option('blogname', 'schallwende e. V.');
        (new Rewrite())->register();
        Rewrite::add_rules();
    }

    public function tear_down(): void
    {
        $_GET = [];
        remove_all_filters('dinkycal_today');
        delete_option('permalink_structure');

        parent::tear_down();
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $raw
     * @param array<string, mixed>  $params
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function feed(array $headers = [], array $raw = [], array $params = []): array
    {
        $params = array_merge(\Dinkycal\WP\Frontend\Params::parse([]), $params, ['raw' => $raw]);

        return (new FeedEndpoint())->response($headers, $params);
    }

    /** @return string[] */
    private function uids(string $body): array
    {
        preg_match_all('/^UID:(.+)\r$/m', $body, $m);

        return $m[1];
    }

    // --- feed ---------------------------------------------------------------------------------

    public function testFeedHeadersAndCalendarShape(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Concert']);

        $r = $this->feed();

        $this->assertSame(200, $r['status']);
        $this->assertSame('text/calendar; charset=utf-8', $r['headers']['Content-Type']);
        $this->assertSame('inline; filename="termine.ics"', $r['headers']['Content-Disposition']);
        $this->assertSame('public, max-age=900', $r['headers']['Cache-Control']);
        $this->assertMatchesRegularExpression('/^"[0-9a-f]{32}"$/', $r['headers']['ETag']);
        $this->assertMatchesRegularExpression('/GMT$/', $r['headers']['Last-Modified']);
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $r['body']);
        $this->assertStringContainsString('PRODID:-//dinkycal-wp//' . DINKYCAL_VERSION . '//', $r['body']);
        $this->assertStringContainsString('X-WR-CALNAME:schallwende e. V. – Events', $r['body']);
        $this->assertStringContainsString("SUMMARY:Concert\r\n", $r['body']);
    }

    public function testFeedContainsOnlyPublishedEventsButCancelledOnes(): void
    {
        $live      = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Live']);
        $cancelled = $this->create_event(['date_from' => '2026-12-06', 'notice' => 'cancelled'], ['post_title' => 'Cancelled']);
        $this->create_event(['date_from' => '2026-12-07'], ['post_title' => 'Draft', 'post_status' => 'draft']);
        $trash = $this->create_event(['date_from' => '2026-12-08'], ['post_title' => 'Trashed']);
        wp_trash_post($trash);
        $this->create_event(['date_from' => '2026-12-09'], ['post_title' => 'Protected', 'post_password' => 'secret']);
        $this->create_event(['date_from' => '2026-12-10'], ['post_title' => 'Private', 'post_status' => 'private']);

        $body = $this->feed()['body'];

        $this->assertEqualsCanonicalizing(
            [IcalEvent::uid($live), IcalEvent::uid($cancelled)],
            $this->uids($body)
        );
        $this->assertStringContainsString("STATUS:CANCELLED\r\n", $body);
        foreach (['Draft', 'Trashed', 'Protected', 'Private'] as $title) {
            $this->assertStringNotContainsString('SUMMARY:' . $title, $body, $title);
        }
    }

    public function testDefaultScopeKeepsRecentPastEventsAndDropsOldOnes(): void
    {
        $this->create_event(['date_from' => '2026-11-20'], ['post_title' => 'Last month']);
        $this->create_event(['date_from' => '2025-12-02'], ['post_title' => 'Eleven months ago']);
        $this->create_event(['date_from' => '2025-11-30'], ['post_title' => 'More than a year']);
        $this->create_event(['date_from' => '2027-03-01'], ['post_title' => 'Future']);

        $body = $this->feed()['body'];

        $this->assertStringContainsString('SUMMARY:Last month', $body);
        $this->assertStringContainsString('SUMMARY:Eleven months ago', $body);
        $this->assertStringContainsString('SUMMARY:Future', $body);
        $this->assertStringNotContainsString('More than a year', $body);

        $this->assertStringContainsString('More than a year', $this->feed([], ['scope' => 'all'])['body']);
        $this->assertStringNotContainsString('Last month', $this->feed([], ['scope' => 'upcoming'])['body']);
        $this->assertStringContainsString('SUMMARY:Future', $this->feed([], ['scope' => 'upcoming'])['body']);
        $this->assertStringNotContainsString('SUMMARY:Future', $this->feed([], ['scope' => 'past'])['body']);
    }

    public function testFeedFiltersAndLimit(): void
    {
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $a    = $this->create_event(['date_from' => '2026-12-05', 'club_event' => true], ['post_title' => 'Club']);
        wp_set_object_terms($a, [$term], CategoryTaxonomy::NAME);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Other']);
        $this->create_event(['date_from' => '2026-12-07'], ['post_title' => 'Third']);

        $this->assertStringNotContainsString('Other', $this->feed([], [], ['club' => true])['body']);
        $this->assertStringNotContainsString('Other', $this->feed([], [], ['category' => 'verein'])['body']);
        $this->assertCount(2, $this->uids($this->feed([], ['limit' => '2'])['body']));
        $this->assertCount(3, $this->uids($this->feed([], ['limit' => 'nonsense'])['body']), 'invalid limit falls back to the default');
    }

    public function testEventsAreOrderedByDateAndTime(): void
    {
        $b = $this->create_event(['date_from' => '2026-12-05', 'time_from' => '20:00'], ['post_title' => 'B']);
        $c = $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'C']);
        $a = $this->create_event(['date_from' => '2026-12-05', 'time_from' => '18:00'], ['post_title' => 'A']);

        $this->assertSame([IcalEvent::uid($a), IcalEvent::uid($b), IcalEvent::uid($c)], $this->uids($this->feed()['body']));
    }

    public function testConditionalRequestsAnswerNotModified(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        $first = $this->feed();

        $byEtag = $this->feed(['if-none-match' => $first['headers']['ETag']]);
        $this->assertSame(304, $byEtag['status']);
        $this->assertSame('', $byEtag['body']);
        $this->assertSame($first['headers']['ETag'], $byEtag['headers']['ETag']);

        $this->assertSame(304, $this->feed(['if-none-match' => 'W/' . $first['headers']['ETag']])['status'], 'weak validator');
        $this->assertSame(304, $this->feed(['if-none-match' => '"other", ' . $first['headers']['ETag']])['status'], 'list of validators');
        $this->assertSame(200, $this->feed(['if-none-match' => '"other"'])['status']);

        $this->assertSame(304, $this->feed(['if-modified-since' => $first['headers']['Last-Modified']])['status']);
        $this->assertSame(200, $this->feed(['if-modified-since' => gmdate('D, d M Y H:i:s', time() - 10 * YEAR_IN_SECONDS) . ' GMT'])['status']);
        $this->assertSame(200, $this->feed(['if-modified-since' => 'garbage'])['status']);
    }

    public function testChangedEventChangesTheEtagAndLastModified(): void
    {
        $id    = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Before']);
        $first = $this->feed();

        wp_update_post(['ID' => $id, 'post_title' => 'After', 'post_modified_gmt' => gmdate('Y-m-d H:i:s', time() + 3600), 'post_modified' => gmdate('Y-m-d H:i:s', time() + 3600)]);

        $second = $this->feed(['if-none-match' => $first['headers']['ETag']]);

        $this->assertSame(200, $second['status']);
        $this->assertNotSame($first['headers']['ETag'], $second['headers']['ETag']);
    }

    public function testEmptyFeedIsAValidCalendar(): void
    {
        $r = $this->feed();

        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $r['body']);
        $this->assertStringNotContainsString('BEGIN:VEVENT', $r['body']);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $r['body']);
    }

    public function testEventContentInTheCalendar(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum');
        $term  = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $id    = $this->create_event(
            [
                'date_from'    => '2026-12-05',
                'time_from'    => '10:30',
                'time_to'      => '12:30',
                'venue_id'     => (string) $venue,
                'performers'   => 'Lunaar, Axess & Maxxess',
                'price'        => 'free',
                'ticket_label' => 'Registration',
                'ticket_url'   => 'mailto:info@example.org',
                'links'        => [['label' => 'Venue', 'url' => 'https://example.org']],
                'notice'       => 'changed',
                'notice_text'  => 'New hall',
            ],
            ['post_title' => 'Breakfast; with, special\\chars', 'post_content' => '<!-- wp:paragraph --><p>Ambient &amp; more.</p><!-- /wp:paragraph -->']
        );
        wp_set_object_terms($id, [$term], CategoryTaxonomy::NAME);

        $body = $this->feed()['body'];
        $text = str_replace("\r\n ", '', $body); // unfold

        $this->assertStringContainsString('DTSTART:20261205T103000', $text);
        $this->assertStringContainsString('DTEND:20261205T123000', $text);
        $this->assertStringContainsString('SUMMARY:Breakfast\; with\, special\\\\chars', $text);
        $this->assertStringContainsString('LOCATION:Gasthaus Goeke\, Josephinenstraße 65\, 44807 Bochum', $text);
        $this->assertStringContainsString('CATEGORIES:Club', $text);
        $this->assertStringContainsString('URL:' . get_permalink($id), $text);
        $this->assertStringContainsString('UID:' . IcalEvent::uid($id), $text);
        $this->assertMatchesRegularExpression('/UID:dinkycal-' . $id . '@[^\r]+/', $text);

        // Description: notice, performers, admission, text, ticket, links - separated by blank lines.
        $this->assertStringContainsString(
            'DESCRIPTION:[New hall]\n\nWith: Lunaar\, Axess & Maxxess\n\nAdmission: free\n\nAmbient & more.\n\nRegistration: mailto:info@example.org\n\nVenue: https://example.org',
            $text
        );
    }

    public function testHtmlEntitiesOfTitlesAndCategoriesAreDecodedInMachineReadableOutput(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        $venue = $this->create_venue('Fish & Chips Hall', 'Street 1');
        $term  = wp_insert_term('Rock & Roll', CategoryTaxonomy::NAME);
        $id    = $this->create_event(['date_from' => '2026-12-05', 'venue_id' => (string) $venue], ['post_title' => 'Tom & Jerry – live']);
        wp_set_object_terms($id, [(int) $term['term_id']], CategoryTaxonomy::NAME);

        $this->assertStringContainsString('&amp;', get_term((int) $term['term_id'])->name, 'WordPress stores term names HTML-escaped (titles too, for users without unfiltered_html)');

        $body = str_replace("
 ", '', $this->feed()['body']);

        $this->assertStringContainsString('SUMMARY:Tom & Jerry – live', $body);
        $this->assertStringContainsString('LOCATION:Fish & Chips Hall\, Street 1', $body);
        $this->assertStringContainsString('CATEGORIES:Rock & Roll', $body);
        $this->assertStringNotContainsString('&amp;', $body);
        $this->assertStringNotContainsString('&#', $body);

        $this->assertSame('Tom & Jerry – live', $this->jsonld($id)['name']);
        $this->assertSame('Fish & Chips Hall', $this->jsonld($id)['location']['name']);
    }

    public function testUidIsStableWhenTheEventIsRenamed(): void
    {
        $id  = $this->create_event([], ['post_title' => 'Old name']);
        $uid = IcalEvent::uid($id);

        wp_update_post(['ID' => $id, 'post_title' => 'New name', 'post_name' => 'new-name']);

        $this->assertSame($uid, IcalEvent::uid($id));
        $this->assertMatchesRegularExpression('/^dinkycal-\d+@[a-z0-9.-]+$/', $uid);
    }

    public function testDescriptionFilter(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);
        add_filter('dinkycal_ics_description', static fn () => 'Custom text');

        $this->assertStringContainsString("DESCRIPTION:Custom text\r\n", $this->feed()['body']);
    }

    public function testAllLinesStayWithin75Octets(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'performers' => str_repeat('Ünïcödé ', 40)], ['post_title' => str_repeat('Lång titel ', 20)]);

        foreach (explode("\r\n", $this->feed()['body']) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
    }

    // --- single ICS -----------------------------------------------------------------------------

    public function testSingleIcsOfAPublishedEvent(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05', 'time_from' => '19:30'], ['post_title' => 'One Concert']);

        $r = (new SingleIcs())->response(get_post($id));

        $this->assertNotNull($r);
        $this->assertSame('text/calendar; charset=utf-8', $r['headers']['Content-Type']);
        $this->assertSame('attachment; filename="one-concert.ics"', $r['headers']['Content-Disposition']);
        $this->assertSame(1, substr_count($r['body'], 'BEGIN:VEVENT'));
        $this->assertStringContainsString('DTSTART:20261205T193000', $r['body']);
    }

    public function testSingleIcsRefusesEverythingThatIsNotPublic(): void
    {
        $draft     = $this->create_event([], ['post_status' => 'draft']);
        $private   = $this->create_event([], ['post_status' => 'private']);
        $protected = $this->create_event([], ['post_password' => 'secret']);
        $trash     = $this->create_event();
        wp_trash_post($trash);
        $noDate = $this->create_event(['date_from' => '']);
        $post   = self::factory()->post->create();

        foreach ([$draft, $private, $protected, $trash, $noDate, $post] as $id) {
            $this->assertNull((new SingleIcs())->response(get_post($id)), 'post ' . $id);
        }
    }

    public function testSingleIcsAddressDependsOnPermalinks(): void
    {
        $id   = $this->create_event([], ['post_title' => 'Addr']);
        $post = get_post($id);

        $this->assertStringContainsString('format=ics', SingleIcs::url($post));

        update_option('permalink_structure', '/%postname%/');

        $this->assertStringEndsWith('/ics/', SingleIcs::url(get_post($id)));
    }

    public function testFeedAddressDependsOnPermalinks(): void
    {
        $this->assertStringContainsString('dinkycal_feed=ics', FeedEndpoint::url());

        update_option('permalink_structure', '/%postname%/');

        $this->assertStringEndsWith('/termine/feed.ics', FeedEndpoint::url());
        $this->assertStringContainsString('verein=1', FeedEndpoint::url(['verein' => '1']));
    }

    public function testRewriteRulesForFeedAndSingleIcs(): void
    {
        global $wp_rewrite;

        $wp_rewrite->set_permalink_structure('/%postname%/');
        Rewrite::add_rules();
        flush_rewrite_rules();

        $rules = $wp_rewrite->wp_rewrite_rules();

        $this->assertSame('index.php?dinkycal_feed=ics', $rules['^termine/feed\.ics/?$'] ?? null);
        $this->assertSame('index.php?dinkycal_event=$matches[1]&dinkycal_ics=1', $rules['^termine/([^/]+)/ics/?$'] ?? null);

        // Both rules are registered "top" (like the REST rules), ahead of every permalink rule of core and post types.
        $keys      = array_keys($rules);
        $firstCore = array_search(true, array_map(static fn ($key) => !str_starts_with($key, '^'), $keys), true);

        $this->assertNotFalse($firstCore);
        $this->assertLessThan($firstCore, array_search('^termine/feed\.ics/?$', $keys, true));
        $this->assertLessThan($firstCore, array_search('^termine/([^/]+)/ics/?$', $keys, true));

        $this->assertContains('dinkycal_feed', apply_filters('query_vars', []));
        $this->assertContains('dinkycal_ics', apply_filters('query_vars', []));
    }

    public function testFeedSlugIsSanitized(): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['feed_slug' => '../Evil Feed!.ics']));

        $this->assertSame('feed.ics', Settings::feed_slug(), 'a name that starts with a dot is refused');

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['feed_slug' => 'My Calendar!.ICS']));
        $this->assertSame('mycalendar.ics', Settings::feed_slug());

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['feed_slug' => '###']));

        $this->assertSame('feed.ics', Settings::feed_slug());
    }

    // --- detail page: add to calendar ---------------------------------------------------------------

    public function testDetailPageHasAnAddToCalendarLinkWithDataAttributes(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Street 1');
        $id    = $this->create_event(['date_from' => '2026-12-05', 'time_from' => '10:30', 'time_to' => '12:00', 'venue_id' => (string) $venue], ['post_title' => 'Breakfast']);

        $html = SingleRenderer::render(get_post($id));

        $this->assertMatchesRegularExpression('#<a class="dinkycal-btn" href="[^"]*format=ics[^"]*" data-dinkycal-ics data-uid="dinkycal-' . $id . '@[^"]+" data-start="20261205T103000" data-end="20261205T120000" data-title="Breakfast" data-loc="Gasthaus Goeke, Street 1">Add to calendar</a>#', $html);
    }

    public function testEventWithoutDateHasNoCalendarLink(): void
    {
        $id = $this->create_event(['date_from' => ''], ['post_status' => 'publish']);

        $this->assertStringNotContainsString('data-dinkycal-ics', SingleRenderer::render(get_post($id)));
    }

    public function testArchiveShowsTheSubscribeLinkButListsInPagesDoNot(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        $this->go_to(home_url('/?post_type=dinkycal_event'));
        $archive = \Dinkycal\WP\Frontend\Renderer::archive();

        $this->assertStringContainsString('dinkycal-feed-link', $archive);
        $this->assertStringContainsString('dinkycal_feed=ics', $archive);
        $this->assertStringNotContainsString('dinkycal-feed-link', do_shortcode('[dinkycal_events]'));
    }

    // --- JSON-LD ---------------------------------------------------------------------------------

    private function jsonld(int $id): array
    {
        return JsonLd::build(get_post($id));
    }

    public function testJsonLdOfAFullEvent(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum');
        $id    = $this->create_event(
            ['date_from' => '2026-12-05', 'time_from' => '10:30', 'time_to' => '12:30', 'venue_id' => (string) $venue, 'performers' => 'Meesha, Axess & Maxxess', 'club_event' => true],
            ['post_title' => 'EM-Breakfast', 'post_content' => '<p>Ambient <b>breakfast</b>.</p>']
        );

        $data = $this->jsonld($id);

        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('MusicEvent', $data['@type']);
        $this->assertSame('EM-Breakfast', $data['name']);
        $this->assertSame('2026-12-05T10:30', $data['startDate']);
        $this->assertSame('2026-12-05T12:30', $data['endDate']);
        $this->assertSame('https://schema.org/EventScheduled', $data['eventStatus']);
        $this->assertSame('https://schema.org/OfflineEventAttendanceMode', $data['eventAttendanceMode']);
        $this->assertSame(['@type' => 'Place', 'name' => 'Gasthaus Goeke', 'address' => 'Josephinenstraße 65, 44807 Bochum'], $data['location']);
        $this->assertSame([['@type' => 'PerformingGroup', 'name' => 'Meesha, Axess & Maxxess']], $data['performer'], 'one group with the whole text, no invented people');
        $this->assertSame('Ambient breakfast.', $data['description']);
        $this->assertSame(get_permalink($id), $data['url']);
        $this->assertSame('Organization', $data['organizer']['@type']);
        $this->assertArrayNotHasKey('offers', $data, 'free-text prices produce no offers');
    }

    public function testJsonLdOmitsEmptyKeysAndNeverPrintsNullOrEmptyStrings(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Bare']);

        $data = $this->jsonld($id);

        $this->assertSame(['@context', '@type', 'name', 'startDate', 'eventStatus', 'eventAttendanceMode', 'url'], array_keys($data));
        $this->assertSame('2026-12-05', $data['startDate'], 'no time: date only');
        $json = JsonLd::encode($data);
        $this->assertStringNotContainsString('null', $json);
        $this->assertStringNotContainsString('""', $json);
    }

    public function testJsonLdEventStatus(): void
    {
        $this->assertSame('https://schema.org/EventCancelled', JsonLd::status('cancelled'));
        $this->assertSame('https://schema.org/EventPostponed', JsonLd::status('postponed'));
        $this->assertSame('https://schema.org/EventScheduled', JsonLd::status('soldout'));
        $this->assertSame('https://schema.org/EventScheduled', JsonLd::status('changed'));
        $this->assertSame('https://schema.org/EventScheduled', JsonLd::status(''));

        $id = $this->create_event(['notice' => 'cancelled']);
        $this->assertSame('https://schema.org/EventCancelled', $this->jsonld($id)['eventStatus']);
    }

    public function testJsonLdEndDateFollowsTheCalendarRules(): void
    {
        $base = ['date_from' => '2026-12-05', 'date_to' => '2026-12-05', 'time_from' => '', 'time_to' => ''];

        $this->assertSame('', JsonLd::end($base), 'all day, single day');
        $this->assertSame('2026-12-07', JsonLd::end(array_merge($base, ['date_to' => '2026-12-07'])), 'all day, several days');
        $this->assertSame('', JsonLd::end(array_merge($base, ['time_from' => '19:30'])), 'start only');
        $this->assertSame('2026-12-05T22:00', JsonLd::end(array_merge($base, ['time_from' => '19:30', 'time_to' => '22:00'])));
        $this->assertSame('', JsonLd::end(array_merge($base, ['time_from' => '22:00', 'time_to' => '02:00'])), 'same day, end before start');
        $this->assertSame('2026-12-06T02:00', JsonLd::end(array_merge($base, ['date_to' => '2026-12-06', 'time_from' => '22:00', 'time_to' => '02:00'])), 'past midnight');
        $this->assertSame('2026-12-07', JsonLd::end(array_merge($base, ['date_to' => '2026-12-07', 'time_from' => '18:00'])), 'several days, no end time');
    }

    public function testJsonLdDescriptionIsCutAtThreeHundredCharacters(): void
    {
        $id = $this->create_event([], ['post_content' => '<p>' . str_repeat('word ', 200) . '</p>']);

        $description = $this->jsonld($id)['description'];

        $this->assertLessThanOrEqual(JsonLd::DESCRIPTION_LENGTH, mb_strlen($description));
        $this->assertStringEndsWith('…', $description);
    }

    public function testJsonLdIsSafeInsideAScriptElement(): void
    {
        $json = JsonLd::encode(['name' => 'Break </script><script>alert(1)</script> out', 'n' => 'Ünïcödé / slash']);

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringContainsString('<\/script>', $json);
        $this->assertSame('Break </script><script>alert(1)</script> out', json_decode($json, true)['name']);
        $this->assertStringContainsString('Ünïcödé / slash', $json, 'no \u escapes and no escaped slashes');
    }

    public function testJsonLdFilter(): void
    {
        $id = $this->create_event();
        add_filter('dinkycal_jsonld', static fn ($data) => $data + ['x-extra' => 'yes']);

        $this->assertSame('yes', $this->jsonld($id)['x-extra']);
    }

    public function testJsonLdIsPrintedInTheHeadOfPublishedDetailPagesOnly(): void
    {
        $id   = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Printed']);
        $draft = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Draft', 'post_status' => 'draft']);

        $this->go_to(get_permalink($id));
        ob_start();
        (new JsonLd())->print();
        $html = (string) ob_get_clean();

        $this->assertStringStartsWith('<script type="application/ld+json">', $html);
        $decoded = json_decode(trim(preg_replace('#</?script[^>]*>#', '', $html) ?? ''), true);
        $this->assertSame('Printed', $decoded['name']);

        $this->go_to(home_url('/'));
        ob_start();
        (new JsonLd())->print();
        $this->assertSame('', (string) ob_get_clean());

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->go_to(get_permalink($draft));
        ob_start();
        (new JsonLd())->print();
        $this->assertSame('', (string) ob_get_clean(), 'previews of drafts carry no structured data');
    }

    // --- Open Graph ------------------------------------------------------------------------------

    public function testOpenGraphTagsOnDetailPages(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'OG "quoted" & more', 'post_content' => '<p>About the event.</p>']);

        $this->go_to(get_permalink($id));
        ob_start();
        (new OpenGraph())->print();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('<meta property="og:title" content="OG &quot;quoted&quot; &amp; more">', $html);
        $this->assertStringContainsString('<meta name="description" content="About the event.">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="' . esc_attr(get_permalink($id)) . '">', $html);
        $this->assertStringContainsString('og:site_name', $html);
    }

    public function testOpenGraphCanBeSwitchedOff(): void
    {
        $id = $this->create_event();
        $this->go_to(get_permalink($id));

        add_filter('dinkycal_open_graph', '__return_false');
        ob_start();
        (new OpenGraph())->print();

        $this->assertSame('', (string) ob_get_clean());
        $this->assertFalse(OpenGraph::seo_plugin_active());
    }
}
