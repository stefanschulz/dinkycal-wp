<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\Archive;
use Dinkycal\WP\Frontend\Renderer;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Settings\Settings;

/**
 * M3: frontend list - markup contract, time logic, filters, paging, shortcode, block, archive.
 */
final class FrontendListTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option('date_format', 'F j, Y');
        update_option('time_format', 'H:i');
        update_option('timezone_string', 'Europe/Berlin');
        update_option(Settings::OPTION, Settings::defaults());
    }

    public function tear_down(): void
    {
        $_GET = [];
        $_REQUEST = [];
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    /** @param array<string, string> $get */
    private function request(array $get): void
    {
        $_GET     = $get;
        $_REQUEST = $get;
    }

    private function list(string $atts = ''): string
    {
        return do_shortcode('[dinkycal_events ' . $atts . ']');
    }

    private function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    public function testMarkupContractOfAFullEvent(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum-Grumme');
        $term  = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];

        $id = $this->create_event(
            ['date_from' => '2026-12-05', 'time_from' => '10:30', 'venue_id' => (string) $venue, 'performers' => 'Lunaar (Dirk Scussel)', 'club_event' => true, 'notice' => 'cancelled'],
            ['post_title' => '29. EM-Breakfast']
        );
        wp_set_object_terms($id, [$term], CategoryTaxonomy::NAME);

        $html = $this->list('details="1"');
        $xp   = $this->dom($html);

        $this->assertSame(1, $xp->query('//section[contains(@class,"dinkycal-events")]')->length);
        $li = $xp->query('//ol[@class="dinkycal-event-list"]/li')->item(0);
        $this->assertNotNull($li);
        $this->assertSame('dinkycal-event dinkycal-event--cancelled dinkycal-event--club', $li->getAttribute('class'));

        $this->assertSame('true', $xp->query('.//div[@class="dinkycal-event-datebox"]/@aria-hidden', $li)->item(0)->nodeValue);
        $this->assertSame('05', $xp->query('.//span[@class="dinkycal-event-day"]', $li)->item(0)->textContent);
        $this->assertSame('2026', $xp->query('.//span[@class="dinkycal-event-year"]', $li)->item(0)->textContent);
        $this->assertStringContainsString('Dec', $xp->query('.//span[@class="dinkycal-event-month"]', $li)->item(0)->textContent);

        $this->assertSame('29. EM-Breakfast', $xp->query('.//h3[@class="dinkycal-event-title"]/a', $li)->item(0)->textContent);
        $this->assertSame('2026-12-05T10:30', $xp->query('.//p[@class="dinkycal-event-date"]/time/@datetime', $li)->item(0)->nodeValue);
        $this->assertSame('Saturday, December 5, 2026, 10:30', $xp->query('.//p[@class="dinkycal-event-date"]/time', $li)->item(0)->textContent);
        $this->assertStringContainsString('Gasthaus Goeke', $xp->query('.//p[@class="dinkycal-event-location"]', $li)->item(0)->textContent);
        $this->assertStringContainsString('Bochum-Grumme', $xp->query('.//p[@class="dinkycal-event-location"]', $li)->item(0)->textContent);
        $this->assertSame('Lunaar (Dirk Scussel)', $xp->query('.//p[@class="dinkycal-event-performers"]', $li)->item(0)->textContent);
        $this->assertSame('Club', $xp->query('.//p[@class="dinkycal-event-category"]', $li)->item(0)->textContent);

        // Badges carry text, not only colour.
        $this->assertSame('Club', $xp->query('.//a[contains(@class,"dinkycal-badge--club")]', $li)->item(0)->textContent);
        $this->assertStringContainsString('verein', $xp->query('.//a[contains(@class,"dinkycal-badge--club")]/@href', $li)->item(0)->nodeValue);
        $this->assertSame('Cancelled', $xp->query('.//span[contains(@class,"dinkycal-badge--cancelled")]', $li)->item(0)->textContent);

        // Exactly one link per title, plus the optional details link with an unambiguous label.
        $this->assertSame(1, $xp->query('.//h3//a', $li)->length);
        $this->assertSame('Details: 29. EM-Breakfast', $xp->query('.//a[@class="dinkycal-event-details"]/@aria-label', $li)->item(0)->nodeValue);
    }

    public function testNoDetailsLinkUnlessAsked(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        $this->assertStringNotContainsString('dinkycal-event-details', $this->list());
        $this->assertStringContainsString('dinkycal-event-details', $this->list('details="1"'));
    }

    public function testEmptyFieldsProduceNoEmptyElements(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Bare']);

        $html = $this->list();
        $xp   = $this->dom($html);

        foreach (['dinkycal-event-location', 'dinkycal-event-performers', 'dinkycal-event-category', 'dinkycal-badge'] as $class) {
            $this->assertSame(0, $xp->query('//*[contains(@class,"' . $class . '")]')->length, $class);
        }
        $this->assertSame('Saturday, December 5, 2026', $xp->query('//p[@class="dinkycal-event-date"]/time')->item(0)->textContent, 'no time -> no time text');
        $this->assertSame('2026-12-05', $xp->query('//p[@class="dinkycal-event-date"]/time/@datetime')->item(0)->nodeValue);
    }

    public function testMultiDayEventShowsStartAndEnd(): void
    {
        $this->create_event(['date_from' => '2026-12-03', 'date_to' => '2026-12-06'], ['post_title' => 'Festival']);

        $text = $this->dom($this->list())->query('//p[@class="dinkycal-event-date"]')->item(0)->textContent;

        $this->assertSame('Thursday, December 3, 2026 – Sunday, December 6, 2026', $text);
    }

    public function testFloatingTimesAreNeverShiftedByTheSiteTimeZone(): void
    {
        update_option('timezone_string', 'Pacific/Auckland');
        $this->create_event(['date_from' => '2026-12-05', 'time_from' => '19:30']);

        $this->assertStringContainsString('Saturday, December 5, 2026, 19:30', $this->list());
    }

    public function testUpcomingIsAscendingWithStartTimeAndArchiveDescending(): void
    {
        $this->create_event(['date_from' => '2026-12-20', 'time_from' => '20:00'], ['post_title' => 'C late']);
        $this->create_event(['date_from' => '2026-12-20', 'time_from' => '18:00'], ['post_title' => 'B early']);
        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'A']);
        $this->create_event(['date_from' => '2026-11-01'], ['post_title' => 'Old 1']);
        $this->create_event(['date_from' => '2026-11-15'], ['post_title' => 'Old 2']);

        $titles = static fn (string $html) => array_map(static fn ($n) => $n->textContent, iterator_to_array((new DOMXPath(self::load($html)))->query('//h3[@class="dinkycal-event-title"]')));

        $this->assertSame(['A', 'B early', 'C late'], $titles($this->list('limit="10"')));
        $this->assertSame(['Old 2', 'Old 1'], $titles($this->list('scope="past" limit="10"')));
    }

    private static function load(string $html): DOMDocument
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();

        return $doc;
    }

    public function testEventsWithoutTimeSortBeforeTimedEventsOfTheSameDay(): void
    {
        $this->create_event(['date_from' => '2026-12-10', 'time_from' => '09:00'], ['post_title' => 'Timed']);
        $this->create_event(['date_from' => '2026-12-10'], ['post_title' => 'Time follows']);

        $html = $this->list();

        $this->assertLessThan(strpos($html, 'Timed'), strpos($html, 'Time follows'));
    }

    public function testMonthGroupingAddsHeadingsAndKeepsMultiDayInTheStartMonth(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Dec A']);
        $this->create_event(['date_from' => '2026-12-28', 'date_to' => '2027-01-02'], ['post_title' => 'Over New Year']);
        $this->create_event(['date_from' => '2027-01-15'], ['post_title' => 'Jan']);

        $xp       = $this->dom($this->list('month="1"'));
        $headings = array_map(static fn ($n) => $n->textContent, iterator_to_array($xp->query('//h2[@class="dinkycal-month-heading"]')));

        $this->assertSame(['December 2026', 'January 2027'], $headings);
        $this->assertSame(2, $xp->query('(//h2[@class="dinkycal-month-heading"])[1]/following-sibling::ol[1]/li')->length, 'multi-day event stays in December');

        $this->assertSame(0, $this->dom($this->list())->query('//h2[@class="dinkycal-month-heading"]')->length, 'off by default in the shortcode');
    }

    public function testChipsAreLinksWithAriaCurrentAndResetOnlyWhenFiltering(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        $xp = $this->dom($this->list('filter="1"'));

        $chips = $xp->query('//nav[@class="dinkycal-chips"]/a');
        $this->assertSame(3, $chips->length);
        $this->assertSame('true', $chips->item(0)->getAttribute('aria-current'));
        $this->assertSame('', $chips->item(2)->getAttribute('aria-current'));
        $this->assertSame(0, $xp->query('//a[contains(@class,"dinkycal-chip--reset")]')->length);

        $this->request(['verein' => '1']);
        $xp = $this->dom($this->list('filter="1"'));
        $this->assertSame('true', $xp->query('//nav[@class="dinkycal-chips"]/a')->item(1)->getAttribute('aria-current'));
        $this->assertSame(1, $xp->query('//a[contains(@class,"dinkycal-chip--reset")]')->length);

        $this->request(['ansicht' => 'archiv']);
        $xp = $this->dom($this->list('filter="1"'));
        $this->assertSame('true', $xp->query('//nav[@class="dinkycal-chips"]/a')->item(2)->getAttribute('aria-current'));
        $this->assertSame(0, $xp->query('//a[contains(@class,"dinkycal-chip--reset")]')->length, 'the archive view alone is not a filter');
    }

    public function testRequestParametersFilterTheListWhenInteractive(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'club_event' => true, 'performers' => 'Lunaar'], ['post_title' => 'Club night']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Concert']);
        $this->create_event(['date_from' => '2027-02-01'], ['post_title' => 'Far away']);

        $this->request(['verein' => '1']);
        $this->assertStringContainsString('Club night', $this->list('filter="1"'));
        $this->assertStringNotContainsString('Concert', $this->list('filter="1"'));

        $this->request(['q' => 'lunaar']);
        $this->assertStringContainsString('Club night', $this->list('search="1"'));
        $this->assertStringNotContainsString('Concert', $this->list('search="1"'));

        $this->request(['von' => '2026-12-06', 'bis' => '2026-12-31']);
        $html = $this->list('filter="1"');
        $this->assertStringContainsString('Concert', $html);
        $this->assertStringNotContainsString('Club night', $html);
        $this->assertStringNotContainsString('Far away', $html);

        // A non-interactive list ignores the request completely.
        $this->request(['verein' => '1', 'q' => 'nothing']);
        $this->assertStringContainsString('Concert', $this->list());
    }

    public function testInvalidParametersDoNotBreakTheList(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Fine']);

        $this->request(['ansicht' => 'x', 'von' => '2026-99-99', 'seite' => '-3', 'kategorie' => '"><script>']);

        $html = $this->list('filter="1" search="1" pagination="1"');

        $this->assertStringContainsString('Fine', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testPaginationKeepsFiltersAndPagesThroughResults(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->create_event(['date_from' => '2026-12-0' . $i, 'club_event' => true], ['post_title' => 'Club ' . $i]);
        }
        $this->create_event(['date_from' => '2026-12-09'], ['post_title' => 'No club']);

        $this->request(['verein' => '1']);
        $first = $this->list('limit="2" filter="1" pagination="1"');

        $this->assertStringContainsString('Club 1', $first);
        $this->assertStringContainsString('Club 2', $first);
        $this->assertStringNotContainsString('Club 3', $first);
        $this->assertStringNotContainsString('No club', $first);

        $xp   = $this->dom($first);
        $next = $xp->query('//nav[@class="dinkycal-pagination"]//a[contains(@class,"next")]/@href')->item(0);
        $this->assertNotNull($next);
        $this->assertStringContainsString('verein=1', $next->nodeValue);
        $this->assertStringContainsString('seite=2', $next->nodeValue);

        $this->request(['verein' => '1', 'seite' => '3']);
        $last = $this->list('limit="2" filter="1" pagination="1"');
        $this->assertStringContainsString('Club 5', $last);
        $this->assertStringNotContainsString('Club 4', $last);
        $this->assertSame('page', $this->dom($last)->query('//nav[@class="dinkycal-pagination"]//*[@aria-current]/@aria-current')->item(0)->nodeValue);
    }

    public function testNoPaginationWhenEverythingFitsOnOnePage(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        $this->assertStringNotContainsString('dinkycal-pagination', $this->list('pagination="1"'));
    }

    public function testEmptyListShowsAFriendlyTextWithAnArchiveLink(): void
    {
        $html = $this->list();

        $this->assertStringContainsString('dinkycal-empty', $html);
        $this->assertStringContainsString('There are currently no events.', $html);
        $this->assertStringContainsString('post_type=dinkycal_event', $html);
        $this->assertStringNotContainsString('<ol', $html);
    }

    public function testCancelledEventsCanBeHiddenViaSetting(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'notice' => 'cancelled'], ['post_title' => 'Gone']);
        $this->create_event(['date_from' => '2026-12-06', 'notice' => 'soldout'], ['post_title' => 'Full']);
        $this->create_event(['date_from' => '2026-12-07'], ['post_title' => 'Normal']);

        $this->assertStringContainsString('Gone', $this->list());

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['show_cancelled_in_lists' => false]));
        $html = $this->list();

        $this->assertStringNotContainsString('Gone', $html);
        $this->assertStringContainsString('Full', $html);
        $this->assertStringContainsString('Normal', $html);
    }

    public function testShortcodeAttributes(): void
    {
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $a    = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'In category']);
        wp_set_object_terms($a, [$term], CategoryTaxonomy::NAME);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Elsewhere']);

        $html = $this->list('category="verein"');
        $this->assertStringContainsString('In category', $html);
        $this->assertStringNotContainsString('Elsewhere', $html);

        $this->assertSame(1, $this->dom($this->list('limit="1"'))->query('//li')->length);
        $this->assertStringContainsString('dinkycal-card-list', $this->list('layout="cards"'));
        $this->assertStringContainsString('dinkycal-card', $this->list('layout="cards"'));
        $this->assertStringNotContainsString('dinkycal-card', $this->list('layout="bogus"'));
        $this->assertStringNotContainsString('dinkycal-event-performers', $this->list('performers="0"'));
    }

    public function testBlockRendersTheSameMarkup(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'performers' => 'Lunaar'], ['post_title' => 'Block event']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Second']);

        $html = do_blocks('<!-- wp:dinkycal/events {"limit":1,"showDetailsLink":true} /-->');

        $this->assertStringContainsString('wp-block-dinkycal-events', $html);
        $this->assertStringContainsString('Block event', $html);
        $this->assertStringNotContainsString('Second', $html);
        $this->assertStringContainsString('dinkycal-event-details', $html);
        $this->assertSame(do_shortcode('[dinkycal_events limit="1" details="1"]'), preg_replace('/^<div[^>]*>|<\/div>$/', '', $html));
    }

    public function testThemeCanOverrideATemplate(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Overridden']);

        $dir = sys_get_temp_dir() . '/dinkycal-override-' . wp_generate_password(6, false);
        mkdir($dir);
        file_put_contents($dir . '/event-item.php', '<li class="custom"><?php echo esc_html( $context["view"]["title"] ); ?></li>');

        add_filter('dinkycal_template_path', static fn ($path, $name) => 'event-item' === $name ? $dir . '/event-item.php' : $path, 10, 2);

        $this->assertStringContainsString('<li class="custom">Overridden</li>', $this->list());

        unlink($dir . '/event-item.php');
        rmdir($dir);
    }

    public function testItemHtmlFilter(): void
    {
        $this->create_event(['date_from' => '2026-12-05']);

        add_filter('dinkycal_event_item_html', static fn ($html) => '<li class="filtered"></li>');

        $this->assertStringContainsString('<li class="filtered"></li>', $this->list());
    }

    public function testStylesheetLoadsOnlyWhenAListIsRendered(): void
    {
        wp_dequeue_style('dinkycal');
        $this->assertFalse(wp_style_is('dinkycal', 'enqueued'));

        $this->list();

        $this->assertTrue(wp_style_is('dinkycal', 'enqueued'));
    }

    public function testStylesheetCanBeDisabled(): void
    {
        wp_dequeue_style('dinkycal');
        add_filter('dinkycal_enqueue_styles', '__return_false');

        $this->list();

        $this->assertFalse(wp_style_is('dinkycal', 'enqueued'));
    }

    public function testListNeedsFewQueriesAndNoExternalReferences(): void
    {
        global $wpdb;

        $term  = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $venue = $this->create_venue('Venue', 'Street 1');

        for ($i = 1; $i <= 20; $i++) {
            $id = $this->create_event(['date_from' => '2026-12-' . sprintf('%02d', $i + 1), 'venue_id' => (string) $venue, 'performers' => 'P' . $i]);
            wp_set_object_terms($id, [$term], CategoryTaxonomy::NAME);
        }

        $before = $wpdb->num_queries;
        $html   = $this->list('limit="20" month="1" filter="1" pagination="1" image="1"');
        $used   = $wpdb->num_queries - $before;

        $this->assertLessThan(15, $used, 'queries for a list of 20 events');
        $this->assertStringNotContainsString('https://', preg_replace('#https?://' . preg_quote((string) wp_parse_url(home_url(), PHP_URL_HOST), '#') . '[^"\']*#', '', $html) ?? '');
    }
}
