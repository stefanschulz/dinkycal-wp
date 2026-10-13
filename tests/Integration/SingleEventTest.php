<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\Single;
use Dinkycal\WP\Frontend\SingleRenderer;
use Dinkycal\WP\Frontend\Slugs;
use Dinkycal\WP\Settings\Settings;

/**
 * M4: event detail page - facts, links, notice, map link, related events, slugs, templates.
 */
final class SingleEventTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option('date_format', 'F j, Y');
        update_option('time_format', 'H:i');
        update_option(Settings::OPTION, Settings::defaults());
        (new Slugs())->register();
    }

    public function tear_down(): void
    {
        $_POST = [];
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    private function render(int $id): string
    {
        return SingleRenderer::render(get_post($id));
    }

    private function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    public function testFullEventFollowsTheMarkupContract(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum-Grumme');
        $id    = $this->create_event(
            [
                'date_from'    => '2026-12-05',
                'time_from'    => '10:30',
                'time_to'      => '12:30',
                'venue_id'     => (string) $venue,
                'performers'   => 'Lunaar (Dirk Scussel)',
                'price'        => 'free',
                'ticket_label' => 'Registration (ticket list)',
                'ticket_url'   => 'mailto:info@example.org',
                'links'        => [['label' => 'Venue site', 'url' => 'https://gasthausgoeke.de'], ['label' => '', 'url' => 'https://www.example.org/programme']],
                'club_event'   => true,
            ],
            ['post_title' => '29. EM-Breakfast', 'post_content' => '<!-- wp:paragraph --><p>Ambient &amp; more.</p><!-- /wp:paragraph -->']
        );

        $html = $this->render($id);
        $xp   = $this->dom($html);

        $article = $xp->query('//article')->item(0);
        $this->assertSame('dinkycal-event-single dinkycal-event--club', $article->getAttribute('class'));
        $this->assertSame('29. EM-Breakfast', $xp->query('//h1[@class="dinkycal-event-title"]')->item(0)->textContent);
        $this->assertSame('Saturday, December 5, 2026 · Gasthaus Goeke', $xp->query('//p[@class="dinkycal-event-lead"]')->item(0)->textContent);

        $terms = array_map(static fn ($n) => $n->textContent, iterator_to_array($xp->query('//dl[@class="dinkycal-facts"]/dt')));
        $this->assertSame(['Date', 'Time', 'Venue', 'With', 'Admission', 'Info'], $terms);

        $this->assertSame('2026-12-05', $xp->query('//dl/dd/time/@datetime')->item(0)->nodeValue);
        $facts = array_map(static fn ($n) => trim(preg_replace('/\s+/', ' ', $n->textContent)), iterator_to_array($xp->query('//dl[@class="dinkycal-facts"]/dd')));
        $this->assertSame('Saturday, December 5, 2026', $facts[0]);
        $this->assertSame('10:30 – 12:30', $facts[1]);
        $this->assertSame('Gasthaus Goeke Josephinenstraße 65, 44807 Bochum-Grumme', $facts[2]);
        $this->assertSame('Lunaar (Dirk Scussel)', $facts[3]);
        $this->assertSame('free', $facts[4]);
        $this->assertSame('Venue site · example.org', $facts[5], 'a link without a label shows its host');

        $this->assertSame('Ambient & more.', trim($xp->query('//div[@class="dinkycal-event-description"]')->item(0)->textContent));

        $button = $xp->query('//aside[@class="dinkycal-event-actions"]//a[contains(@class,"dinkycal-btn--primary")]')->item(0);
        $this->assertSame('mailto:info@example.org', $button->getAttribute('href'));
        $this->assertSame('Registration (ticket list)', $button->textContent);
        $this->assertSame('noopener', $button->getAttribute('rel'));
        $this->assertSame('Join in', $xp->query('//aside//h2')->item(0)->textContent);
        $this->assertSame(1, $xp->query('//aside//a[@class="dinkycal-back"]')->length);

        foreach ($xp->query('//dl//a[@class="dinkycal-link"]') as $link) {
            $this->assertSame('noopener', $link->getAttribute('rel'));
        }
    }

    public function testEventWithoutOptionalFieldsHasNoEmptyRowsOrSections(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Bare']);

        $html = $this->render($id);
        $xp   = $this->dom($html);

        $terms = array_map(static fn ($n) => $n->textContent, iterator_to_array($xp->query('//dl[@class="dinkycal-facts"]/dt')));

        $this->assertSame(['Date'], $terms);
        foreach (['dinkycal-event-image', 'dinkycal-event-description', 'dinkycal-event-map-link', 'dinkycal-alert', 'dinkycal-btn--primary', 'dinkycal-related'] as $class) {
            $this->assertSame(0, $xp->query('//*[contains(@class,"' . $class . '")]')->length, $class);
        }
        $this->assertSame(1, $xp->query('//a[@class="dinkycal-back"]')->length);
        $this->assertSame(0, $xp->query('//dd[normalize-space()=""]')->length);
    }

    public function testNoticeIsAVisibleTextWithTheRightRole(): void
    {
        $cases = [
            'cancelled' => ['This event is cancelled.', 'alert'],
            'postponed' => ['This event has been postponed.', 'alert'],
            'soldout'   => ['This event is sold out.', 'status'],
            'changed'   => ['The programme of this event has changed.', 'status'],
        ];

        foreach ($cases as $notice => [$text, $role]) {
            $id = $this->create_event(['notice' => $notice]);
            $xp = $this->dom($this->render($id));

            $alert = $xp->query('//p[contains(@class,"dinkycal-alert")]')->item(0);
            $this->assertNotNull($alert, $notice);
            $this->assertSame($text, $alert->textContent, $notice);
            $this->assertSame($role, $alert->getAttribute('role'), $notice);
            $this->assertStringContainsString('dinkycal-event--' . $notice, $xp->query('//article/@class')->item(0)->nodeValue);
        }

        $custom = $this->create_event(['notice' => 'cancelled', 'notice_text' => 'Cancelled due to illness']);
        $this->assertSame('Cancelled due to illness', $this->dom($this->render($custom))->query('//p[contains(@class,"dinkycal-alert")]')->item(0)->textContent);
    }

    public function testMapLinkIsAPlainOpenStreetMapSearchLink(): void
    {
        $venue = $this->create_venue('Kunstraum Erlensee', 'Friedrich-Ebert-Straße 16, 63526 Erlensee');
        $id    = $this->create_event(['venue_id' => (string) $venue]);

        $xp   = $this->dom($this->render($id));
        $link = $xp->query('//p[@class="dinkycal-event-map-link"]/a')->item(0);

        $this->assertNotNull($link);
        $this->assertSame(
            'https://www.openstreetmap.org/search?query=' . rawurlencode('Kunstraum Erlensee, Friedrich-Ebert-Straße 16, 63526 Erlensee'),
            $link->getAttribute('href')
        );
        $this->assertSame('noopener', $link->getAttribute('rel'));
        $this->assertSame(0, $xp->query('//iframe | //script | //img[contains(@src,"openstreetmap")]')->length, 'nothing is embedded');

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['map_mode' => 'off']));
        $this->assertStringNotContainsString('dinkycal-event-map-link', $this->render($id));
    }

    public function testFreeTextVenueWorksToo(): void
    {
        $id = $this->create_event(['location' => 'Online', 'address' => '']);

        $xp = $this->dom($this->render($id));

        $this->assertSame('Online', $xp->query('//dl/dd/strong')->item(0)->textContent);
        $this->assertSame(
            'https://www.openstreetmap.org/search?query=Online',
            $xp->query('//p[@class="dinkycal-event-map-link"]/a/@href')->item(0)->nodeValue
        );
    }

    public function testUnsafeLinksFromOldDataAreNeverPrinted(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05']);

        // Bypass the sanitizers, as legacy data or a direct database write could.
        unregister_meta_key('post', '_dinkycal_ticket_url', 'dinkycal_event');
        unregister_meta_key('post', '_dinkycal_links', 'dinkycal_event');
        update_post_meta($id, '_dinkycal_ticket_url', 'javascript:alert(1)');
        update_post_meta($id, '_dinkycal_links', wp_json_encode([['label' => 'bad', 'url' => 'data:text/html,x'], ['label' => 'good', 'url' => 'https://example.org']]));

        $html = $this->render($id);

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('data:text', $html);
        $this->assertStringNotContainsString('dinkycal-btn--primary', $html);
        $this->assertStringContainsString('https://example.org', $html);
    }

    public function testDefaultButtonLabels(): void
    {
        $web  = $this->create_event(['ticket_url' => 'https://tickets.example.org']);
        $mail = $this->create_event(['ticket_url' => 'mailto:a@example.org']);

        $this->assertSame('Tickets', $this->dom($this->render($web))->query('//a[contains(@class,"dinkycal-btn--primary")]')->item(0)->textContent);
        $this->assertSame('Register by email', $this->dom($this->render($mail))->query('//a[contains(@class,"dinkycal-btn--primary")]')->item(0)->textContent);
    }

    public function testMultiDayEventShowsBothDates(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-03', 'date_to' => '2026-12-06', 'time_from' => '18:00']);

        $xp = $this->dom($this->render($id));

        $this->assertSame(2, $xp->query('//dl/dd[1]/time')->length);
        $this->assertSame('2026-12-06', $xp->query('//dl/dd[1]/time[2]/@datetime')->item(1 - 1)->nodeValue);
    }

    public function testFeaturedImageComesWithItsCaption(): void
    {
        $id         = $this->create_event();
        $attachment = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/canola.jpg', $id);

        if (!is_int($attachment) || $attachment <= 0) {
            $this->markTestSkipped('Could not create the test image.');
        }

        wp_update_post(['ID' => $attachment, 'post_excerpt' => 'Photo: Someone']);
        set_post_thumbnail($id, $attachment);

        $xp = $this->dom($this->render($id));

        $this->assertSame(1, $xp->query('//figure[@class="dinkycal-event-image"]//img')->length);
        $this->assertSame('Photo: Someone', $xp->query('//figure[@class="dinkycal-event-image"]/figcaption')->item(0)->textContent);
    }

    public function testRelatedEventsAreTheNextThreeWithoutThisOneAndCancelled(): void
    {
        $this_id = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'This']);
        $this->create_event(['date_from' => '2026-12-04'], ['post_title' => 'R1']);
        $this->create_event(['date_from' => '2026-12-06', 'notice' => 'cancelled'], ['post_title' => 'Cancelled']);
        $this->create_event(['date_from' => '2026-12-07'], ['post_title' => 'R2']);
        $this->create_event(['date_from' => '2026-12-08'], ['post_title' => 'R3']);
        $this->create_event(['date_from' => '2026-12-09'], ['post_title' => 'R4']);
        $this->create_event(['date_from' => '2026-11-01'], ['post_title' => 'Past']);

        $xp     = $this->dom($this->render($this_id));
        $titles = array_map(static fn ($n) => $n->textContent, iterator_to_array($xp->query('//section[@class="dinkycal-related"]//h3')));

        $this->assertSame(['R1', 'R2', 'R3'], $titles);
        $this->assertSame('dinkycal-related-title', $xp->query('//section[@class="dinkycal-related"]/@aria-labelledby')->item(0)->nodeValue);
        $this->assertSame(1, $xp->query('//h2[@id="dinkycal-related-title"]')->length);
    }

    public function testNonEventsRenderNothing(): void
    {
        $this->assertSame('', SingleRenderer::render(get_post(self::factory()->post->create())));
        $this->assertSame('', SingleRenderer::render(null));
    }

    public function testThemeCanOverrideTheDetailTemplate(): void
    {
        $id  = $this->create_event([], ['post_title' => 'Custom']);
        $dir = sys_get_temp_dir() . '/dinkycal-single-' . wp_generate_password(6, false);
        mkdir($dir);
        file_put_contents($dir . '/event-single.php', '<div class="mine"><?php echo esc_html( $context["view"]["title"] ); ?></div>');

        add_filter('dinkycal_template_path', static fn ($path, $name) => 'event-single' === $name ? $dir . '/event-single.php' : $path, 10, 2);

        $this->assertSame('<div class="mine">Custom</div>', $this->render($id));

        unlink($dir . '/event-single.php');
        rmdir($dir);
    }

    public function testBlockPrintsTheCurrentEvent(): void
    {
        $id = $this->create_event(['performers' => 'Lunaar'], ['post_title' => 'Via block']);

        $this->go_to(get_permalink($id));

        $html = do_blocks('<!-- wp:dinkycal/event-single /-->');

        $this->assertStringContainsString('wp-block-dinkycal-event-single', $html);
        $this->assertStringContainsString('Via block', $html);
        $this->assertStringContainsString('Lunaar', $html);
    }

    public function testBlockRendersNothingOutsideEvents(): void
    {
        $this->go_to(get_permalink(self::factory()->post->create()));

        $this->assertSame('', do_blocks('<!-- wp:dinkycal/event-single /-->'));
    }

    public function testBlockTemplateAndClassicFallback(): void
    {
        $this->assertTrue(\WP_Block_Templates_Registry::get_instance()->is_registered('dinkycal//' . Single::TEMPLATE_SLUG));

        $id = $this->create_event();
        $this->go_to(get_permalink($id));

        $this->assertFalse(wp_is_block_theme());
        $this->assertStringEndsWith('templates/single-template.php', str_replace('\\', '/', (new Single())->classic_template('/theme/single.php')));

        $this->go_to(home_url('/'));
        $this->assertSame('/theme/index.php', (new Single())->classic_template('/theme/index.php'));
    }

    public function testStylesheetsLoadWithTheDetailPage(): void
    {
        wp_dequeue_style('dinkycal-single');
        wp_dequeue_style('dinkycal');

        $this->render($this->create_event());

        $this->assertTrue(wp_style_is('dinkycal-single', 'enqueued'));
        $this->assertTrue(wp_style_is('dinkycal', 'enqueued'));
    }

    public function testBreadcrumbItems(): void
    {
        $id = $this->create_event([], ['post_title' => 'Crumb']);

        $items = dinkycal_breadcrumb_items($id);

        $this->assertCount(3, $items);
        $this->assertSame('Home', $items[0]['label']);
        $this->assertSame(home_url('/'), $items[0]['url']);
        $this->assertSame(\Dinkycal\WP\Frontend\Renderer::archive_url(), $items[1]['url']);
        $this->assertSame(['label' => 'Crumb', 'url' => ''], $items[2]);

        add_filter('dinkycal_breadcrumb_items', static fn ($items) => array_slice($items, 1));
        $this->assertCount(2, dinkycal_breadcrumb_items($id));
    }

    public function testBreadcrumbWithoutAnEventStopsAtTheArchive(): void
    {
        $this->assertCount(2, dinkycal_breadcrumb_items(self::factory()->post->create()));
    }

    // --- slugs ---------------------------------------------------------------------------------

    public function testDuplicateTitleGetsTheEventDateAsSlugSuffix(): void
    {
        $first = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'EM-Breakfast']);

        $_POST['dinkycal'] = ['date_from' => '2027-01-09'];
        $second            = $this->create_event(['date_from' => '2027-01-09'], ['post_title' => 'EM-Breakfast']);

        $this->assertSame('em-breakfast', get_post_field('post_name', $first));
        $this->assertSame('em-breakfast-2027-01-09', get_post_field('post_name', $second));
    }

    public function testNumericSuffixIsReplacedWhenTheDateArrivesLater(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'EM-Breakfast']);

        // Block editor: the post is saved first (no date yet), the form with the date follows.
        $second = $this->create_event(['date_from' => '2027-02-06'], ['post_title' => 'EM-Breakfast']);
        $this->assertSame('em-breakfast-2', get_post_field('post_name', $second));

        Slugs::apply_date_suffix($second);

        $this->assertSame('em-breakfast-2027-02-06', get_post_field('post_name', $second));
    }

    public function testASlugTheEditorChoseIsLeftAlone(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Concert']);
        $id = $this->create_event(['date_from' => '2027-02-06'], ['post_title' => 'Concert 2']);

        Slugs::apply_date_suffix($id);

        $this->assertSame('concert-2', get_post_field('post_name', $id));
    }

    public function testReservedWordsCannotBecomeSlugs(): void
    {
        foreach (['Kategorie', 'Feed', 'Page', 'ICS'] as $title) {
            $id = $this->create_event([], ['post_title' => $title]);

            $this->assertNotContains(get_post_field('post_name', $id), Slugs::RESERVED, $title);
            $this->assertStringStartsWith(sanitize_title($title) . '-', get_post_field('post_name', $id), $title);
        }
    }

    public function testNormalTitlesKeepTheirSlug(): void
    {
        $id = $this->create_event([], ['post_title' => 'Awakenings All-Dayer']);

        $this->assertSame('awakenings-all-dayer', get_post_field('post_name', $id));
    }
}
