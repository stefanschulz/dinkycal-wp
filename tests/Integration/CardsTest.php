<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\Cache;
use Dinkycal\WP\Frontend\Cards;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Settings\Settings;

/**
 * M6: "next event" hero, single event card, shortcodes, cache hints.
 */
final class CardsTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option('date_format', 'F j, Y');
        update_option('time_format', 'H:i');
        update_option(Settings::OPTION, Settings::defaults());
    }

    public function tear_down(): void
    {
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    private function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    // --- next event -------------------------------------------------------------------------------

    public function testNextEventIsTheFirstUpcomingOneThatIsNotCancelled(): void
    {
        $this->create_event(['date_from' => '2026-11-30'], ['post_title' => 'Yesterday']);
        $this->create_event(['date_from' => '2026-12-03', 'notice' => 'cancelled'], ['post_title' => 'Cancelled']);
        $this->create_event(['date_from' => '2026-12-10'], ['post_title' => 'Later']);
        $this->create_event(['date_from' => '2026-12-05', 'time_from' => '20:00'], ['post_title' => 'Next one']);
        $this->create_event(['date_from' => '2026-12-04'], ['post_title' => 'Draft one', 'post_status' => 'draft']);

        $xp = $this->dom(Cards::next());

        $this->assertSame('Next one', $xp->query('//h3[@class="dinkycal-event-title"]/a')->item(0)->textContent);
        $this->assertSame(1, $xp->query('//article')->length);
    }

    public function testSoldOutAndPostponedEventsAreStillShown(): void
    {
        $this->create_event(['date_from' => '2026-12-03', 'notice' => 'soldout'], ['post_title' => 'Full house']);

        $html = Cards::next();

        $this->assertStringContainsString('Full house', $html);
        $this->assertStringContainsString('dinkycal-badge--soldout', $html);
    }

    public function testNothingIsRenderedWithoutAnUpcomingEvent(): void
    {
        $this->assertSame('', Cards::next());
        $this->assertSame('', do_shortcode('[dinkycal_next_event]'));
        $this->assertSame('', do_blocks('<!-- wp:dinkycal/next-event /-->'), 'not even a wrapper element');

        $this->create_event(['date_from' => '2026-11-01'], ['post_title' => 'Past']);
        $this->create_event(['date_from' => '2026-12-05', 'notice' => 'cancelled'], ['post_title' => 'Cancelled']);

        $this->assertSame('', Cards::next());
        $this->assertSame('', do_blocks('<!-- wp:dinkycal/next-event /-->'));
    }

    public function testTheDisplayChangesOnTheDayAfterTheEvent(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'First']);
        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'Second']);

        $this->set_today('2026-12-05');
        $this->assertStringContainsString('First', Cards::next(), 'on the day itself');

        $this->set_today('2026-12-06');
        $this->assertStringContainsString('Second', Cards::next(), 'the day after');
        $this->assertStringNotContainsString('First', Cards::next());

        $this->set_today('2026-12-13');
        $this->assertSame('', Cards::next());
    }

    public function testAMultiDayEventThatIsRunningCountsAsNext(): void
    {
        $this->create_event(['date_from' => '2026-11-29', 'date_to' => '2026-12-03'], ['post_title' => 'Festival']);
        $this->create_event(['date_from' => '2026-12-02'], ['post_title' => 'Small']);

        $this->assertStringContainsString('Festival', Cards::next());
    }

    public function testCategoryAndClubFilters(): void
    {
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $club = $this->create_event(['date_from' => '2026-12-10', 'club_event' => true], ['post_title' => 'Club night']);
        wp_set_object_terms($club, [$term], CategoryTaxonomy::NAME);
        $this->create_event(['date_from' => '2026-12-03'], ['post_title' => 'Concert']);

        $this->assertStringContainsString('Concert', Cards::next());
        $this->assertStringContainsString('Club night', Cards::next(['club' => true]));
        $this->assertStringContainsString('Club night', Cards::next(['category' => 'verein']));
        $this->assertSame('', Cards::next(['category' => 'does-not-exist']));
    }

    public function testNextEventMarkup(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum');
        $this->create_event(
            ['date_from' => '2026-12-05', 'time_from' => '10:30', 'venue_id' => (string) $venue, 'performers' => 'Meesha, Axess & Maxxess, Lunaar (Dirk Scussel), Another Band, Yet Another Band, And Many More'],
            ['post_title' => '29. EM-Breakfast']
        );

        $html = Cards::next(['label' => 'Next concert']);
        $xp   = $this->dom($html);

        $this->assertStringContainsString('dinkycal-next', $xp->query('//article/@class')->item(0)->nodeValue);
        $this->assertSame('Next concert', $xp->query('//p[@class="dinkycal-next-label"]')->item(0)->textContent);
        $this->assertSame('true', $xp->query('//div[@class="dinkycal-event-datebox"]/@aria-hidden')->item(0)->nodeValue);
        $this->assertSame('05', $xp->query('//span[@class="dinkycal-event-day"]')->item(0)->textContent);
        $this->assertSame('29. EM-Breakfast', $xp->query('//h3[@class="dinkycal-event-title"]/a')->item(0)->textContent);
        $this->assertSame('Saturday, December 5, 2026, 10:30', $xp->query('//p[@class="dinkycal-event-date"]/time')->item(0)->textContent);
        $this->assertSame('Gasthaus Goeke', $xp->query('//p[@class="dinkycal-event-location"]')->item(0)->textContent);
        $this->assertLessThanOrEqual(Cards::PERFORMERS_LENGTH, mb_strlen($xp->query('//p[@class="dinkycal-event-performers"]')->item(0)->textContent));
        $this->assertStringEndsWith('…', $xp->query('//p[@class="dinkycal-event-performers"]')->item(0)->textContent);

        $button = $xp->query('//a[contains(@class,"dinkycal-event-details")]')->item(0);
        $this->assertSame('Details', $button->textContent);
        $this->assertSame('Details: 29. EM-Breakfast', $button->getAttribute('aria-label'));
        $this->assertSame(get_permalink(get_page_by_path('29-em-breakfast', OBJECT, 'dinkycal_event')), $button->getAttribute('href'));
    }

    public function testDefaultLabelOptionsAndHeadingLevel(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'performers' => 'Lunaar'], ['post_title' => 'E']);

        $html = Cards::next();
        $this->assertStringContainsString('Next event', $html);
        $this->assertStringContainsString('<h3 class="dinkycal-event-title">', $html);

        $custom = Cards::next(['heading_level' => 2, 'show_details_link' => false, 'show_performers' => false]);
        $this->assertStringContainsString('<h2 class="dinkycal-event-title">', $custom);
        $this->assertStringNotContainsString('dinkycal-event-details', $custom);
        $this->assertStringNotContainsString('dinkycal-event-performers', $custom);

        $this->assertStringContainsString('<h5 ', Cards::next(['heading_level' => 99]), 'levels are limited to 2-5');
        $this->assertStringContainsString('<h2 ', Cards::next(['heading_level' => 0]));
    }

    public function testNextEventBlockAndShortcodeShareTheMarkup(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Via block']);

        $block = do_blocks('<!-- wp:dinkycal/next-event {"label":"Hello","headingLevel":2,"showDetailsLink":false} /-->');

        $this->assertStringContainsString('wp-block-dinkycal-next-event', $block);
        $this->assertStringContainsString('Hello', $block);
        $this->assertStringContainsString('<h2 ', $block);
        $this->assertStringNotContainsString('dinkycal-event-details', $block);
        $this->assertStringContainsString(do_shortcode('[dinkycal_next_event label="Hello" heading="2" details="0"]'), $block);
    }

    // --- single event --------------------------------------------------------------------------------

    public function testSingleEventCard(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05', 'club_event' => true, 'notice' => 'cancelled', 'performers' => 'Lunaar'], ['post_title' => 'Chosen']);

        $html = Cards::event($id);
        $xp   = $this->dom($html);

        $this->assertSame('article', $xp->query('//*[contains(@class,"dinkycal-card")]')->item(0)->nodeName, 'a standalone card is not a list item');
        $this->assertStringContainsString('dinkycal-event--cancelled', $html);
        $this->assertSame('Chosen', $xp->query('//h3[@class="dinkycal-event-title"]/a')->item(0)->textContent);
        $this->assertSame(1, $xp->query('//a[@class="dinkycal-event-details"]')->length, 'the Info link is on by default for a single card');
        $this->assertSame('Lunaar', $xp->query('//p[@class="dinkycal-event-performers"]')->item(0)->textContent);
    }

    public function testSingleEventNothingForEventsThatAreNotPublic(): void
    {
        $draft     = $this->create_event([], ['post_status' => 'draft']);
        $private   = $this->create_event([], ['post_status' => 'private']);
        $protected = $this->create_event([], ['post_password' => 'secret']);
        $trashed   = $this->create_event();
        wp_trash_post($trashed);

        foreach ([$draft, $private, $protected, $trashed, 999999, 0, self::factory()->post->create()] as $id) {
            $this->assertSame('', Cards::event($id), 'event ' . $id);
        }

        $this->assertSame('', do_blocks('<!-- wp:dinkycal/event {"eventId":' . $draft . '} /-->'));
        $this->assertSame('', do_blocks('<!-- wp:dinkycal/event /-->'));
        $this->assertSame('', do_shortcode('[dinkycal_event id="' . $draft . '"]'));
        $this->assertSame('', do_shortcode('[dinkycal_event]'));
    }

    public function testSingleEventBlockAndShortcode(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Chosen']);

        $block = do_blocks('<!-- wp:dinkycal/event {"eventId":' . $id . ',"headingLevel":4,"showDetailsLink":false} /-->');

        $this->assertStringContainsString('wp-block-dinkycal-event', $block);
        $this->assertStringContainsString('<h4 class="dinkycal-event-title">', $block);
        $this->assertStringNotContainsString('dinkycal-event-details', $block);

        $this->assertStringContainsString('Chosen', do_shortcode('[dinkycal_event id="' . $id . '"]'));
        $this->assertStringNotContainsString('dinkycal-event-details', do_shortcode('[dinkycal_event id="' . $id . '" details="0"]'));
    }

    public function testSingleEventCardsInListsStillAreListItems(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        $html = do_shortcode('[dinkycal_events layout="cards"]');

        $this->assertStringContainsString('<li class="dinkycal-card dinkycal-event">', $html);
        $this->assertStringContainsString('<h3 class="dinkycal-event-title">', $html);
    }

    public function testStylesheetLoadsWithTheCards(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        Cards::next();

        $this->assertTrue(wp_style_is('dinkycal', 'enqueued'));
    }

    // --- cache hints -----------------------------------------------------------------------------------

    public function testTtlIsTheTimeUntilMidnightOfTheSiteTimeZone(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        $this->assertSame(3600, Cache::ttl(new DateTimeImmutable('2026-12-05 23:00:00', $zone)));
        $this->assertSame(86400 - 8 * 3600 - 30 * 60, Cache::ttl(new DateTimeImmutable('2026-12-05 08:30:00', $zone)));
        $this->assertSame(Cache::MIN_TTL, Cache::ttl(new DateTimeImmutable('2026-12-05 23:59:59', $zone)), 'never less than a minute');
    }

    public function testTtlAcrossTheDaylightSavingChange(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        // 2026-10-25 has 25 hours: from 00:00 to midnight there are 25 hours.
        $this->assertSame(25 * 3600, Cache::ttl(new DateTimeImmutable('2026-10-25 00:00:00', $zone)));
        // 2026-03-29 has 23 hours.
        $this->assertSame(23 * 3600, Cache::ttl(new DateTimeImmutable('2026-03-29 00:00:00', $zone)));
    }

    public function testTtlFilter(): void
    {
        add_filter('dinkycal_cache_ttl', static fn () => 300);
        $this->assertSame(300, Cache::ttl());

        remove_all_filters('dinkycal_cache_ttl');
        $base = Cache::ttl();
        add_filter('dinkycal_cache_ttl', static fn ($ttl) => $ttl * 2);
        $this->assertEqualsWithDelta(2 * $base, Cache::ttl(), 2, 'the filter receives the seconds until midnight');

        remove_all_filters('dinkycal_cache_ttl');
        add_filter('dinkycal_cache_ttl', static fn () => 'not a number');
        $this->assertGreaterThanOrEqual(Cache::MIN_TTL, Cache::ttl());
    }

    public function testRenderingTheNextEventAnnouncesTheTtl(): void
    {
        $seen = [];
        add_action('dinkycal_date_dependent_output', static function ($ttl) use (&$seen) {
            $seen[] = $ttl;
        });

        $this->create_event(['date_from' => '2026-12-05']);
        Cards::next();

        $this->assertCount(1, $seen);
        $this->assertGreaterThanOrEqual(Cache::MIN_TTL, $seen[0]);
    }
}
