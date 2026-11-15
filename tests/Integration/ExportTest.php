<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Transfer\ArchiveReader;
use Dinkycal\WP\Transfer\Exporter;
use Dinkycal\WP\Transfer\Posts;
use Dinkycal\WP\Transfer\Service;

/**
 * M7: export format, DinkyCal compatibility mode, round trip, iCalendar export.
 */
final class ExportTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        update_option(Settings::OPTION, Settings::defaults());
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    /** @return array<string, mixed> */
    private function exported(bool $compat = true): array
    {
        return (new Exporter($compat))->build_data();
    }

    /** @return array<string, mixed> */
    private function event_row(array $data, string $title): array
    {
        foreach ($data['events'] as $event) {
            if ($event['title'] === $title) {
                return $event;
            }
        }

        $this->fail('Event not in the export: ' . $title);
    }

    public function testDocumentHeaderAndSectionsFollowTheExchangeFormat(): void
    {
        $data = $this->exported();

        $this->assertSame('dinkycal-export', $data['format']);
        $this->assertSame(1, $data['format_version']);
        $this->assertSame(DINKYCAL_VERSION, $data['component_version']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $data['exported_at']);
        $this->assertSame(['format', 'format_version', 'generator', 'component_version', 'exported_at', 'categories', 'tags', 'venues', 'events'], array_keys($data));
    }

    public function testEveryEventKeyOfTheDinkyCalFormatIsWritten(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'time_from' => '10:30'], ['post_title' => 'One']);

        $row = $this->event_row($this->exported(), 'One');

        foreach (['id', 'title', 'alias', 'category_id', 'venue_id', 'date_from', 'date_to', 'time_from', 'time_to', 'description', 'image', 'location', 'address', 'link', 'notice', 'notice_text', 'tour', 'published', 'ordering', 'created', 'modified', 'ext'] as $key) {
            $this->assertArrayHasKey($key, $row, $key);
        }

        $this->assertSame('10:30:00', $row['time_from'], 'MySQL TIME format');
        $this->assertNull($row['time_to']);
        $this->assertSame('2026-12-05', $row['date_from']);
        $this->assertSame(1, $row['published']);
        $this->assertIsInt($row['id']);
    }

    public function testCategoriesVenuesAndRelationsUseIdsOfTheFile(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, Bochum');
        $term  = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $id    = $this->create_event(['venue_id' => (string) $venue], ['post_title' => 'Related']);
        wp_set_object_terms($id, [$term], CategoryTaxonomy::NAME);

        $data = $this->exported();
        $row  = $this->event_row($data, 'Related');

        $this->assertSame($venue, $row['venue_id']);
        $this->assertSame($term, $row['category_id']);
        $this->assertContains('verein', array_column($data['categories'], 'alias'));

        $venue_row = array_values(array_filter($data['venues'], static fn ($v) => $v['id'] === $venue))[0];

        $this->assertSame('Gasthaus Goeke', $venue_row['title']);
        $this->assertSame('Josephinenstraße 65, Bochum', $venue_row['address']);
        $this->assertSame(1, $venue_row['published']);
    }

    public function testTheExportIsCompleteIncludingDraftsAndTheTrash(): void
    {
        $this->create_event([], ['post_title' => 'Live']);
        $this->create_event([], ['post_title' => 'Draft', 'post_status' => 'draft']);
        $trash = $this->create_event([], ['post_title' => 'Trash']);
        wp_trash_post($trash);

        $data = $this->exported();

        $this->assertSame(1, $this->event_row($data, 'Live')['published']);
        $this->assertSame(0, $this->event_row($data, 'Draft')['published']);
        $this->assertSame(-2, $this->event_row($data, 'Trash')['published']);
    }

    public function testCompatibilityModeMakesPostponedAChangedNoticeAndKeepsTheOriginal(): void
    {
        $this->create_event(['notice' => 'postponed'], ['post_title' => 'Later']);
        $this->create_event(['notice' => 'postponed', 'notice_text' => 'Moved to spring'], ['post_title' => 'Later own text']);
        $this->create_event(['notice' => 'cancelled'], ['post_title' => 'Off']);

        $data = $this->exported(true);
        $row  = $this->event_row($data, 'Later');

        $this->assertSame('changed', $row['notice']);
        $this->assertSame('postponed', $row['ext']['notice']);
        $this->assertSame('Postponed', $row['notice_text'], 'DinkyCal shows the wording of the original type');
        $this->assertSame('Moved to spring', $this->event_row($data, 'Later own text')['notice_text']);

        $off = $this->event_row($data, 'Off');
        $this->assertSame('cancelled', $off['notice']);
        $this->assertArrayNotHasKey('notice', $off['ext']);

        $plain = $this->event_row($this->exported(false), 'Later');
        $this->assertSame('postponed', $plain['notice']);
        $this->assertSame('', $plain['notice_text']);
    }

    public function testCompatibilityModeWritesTheFirstLinkAsTheSingleLink(): void
    {
        $this->create_event(['links' => [['label' => 'First', 'url' => 'https://example.org/1'], ['label' => 'Second', 'url' => 'https://example.org/2']]], ['post_title' => 'Links']);
        $this->create_event([], ['post_title' => 'No links']);

        $data = $this->exported();

        $this->assertSame('https://example.org/1', $this->event_row($data, 'Links')['link']);
        $this->assertCount(2, $this->event_row($data, 'Links')['ext']['links']);
        $this->assertSame('', $this->event_row($data, 'No links')['link']);
    }

    public function testClubEventsWithoutCategoryGetTheClubCategoryInCompatibilityMode(): void
    {
        $verein = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $this->create_event(['club_event' => true], ['post_title' => 'Club']);
        $other = $this->create_event(['club_event' => true], ['post_title' => 'Club with category']);
        $term  = wp_insert_term('Special', CategoryTaxonomy::NAME);
        wp_set_object_terms($other, [(int) $term['term_id']], CategoryTaxonomy::NAME);

        $data = $this->exported(true);

        $this->assertSame($verein, $this->event_row($data, 'Club')['category_id']);
        $this->assertSame((int) $term['term_id'], $this->event_row($data, 'Club with category')['category_id'], 'an own category is never replaced');
        $this->assertTrue($this->event_row($data, 'Club')['ext']['club_event']);
        $this->assertNull($this->event_row($this->exported(false), 'Club')['category_id']);
    }

    public function testTicketAndExtensionFields(): void
    {
        $this->create_event(['performers' => 'Lunaar', 'price' => 'free', 'ticket_label' => 'Tickets', 'ticket_url' => 'https://example.org/t'], ['post_title' => 'Full']);
        $this->create_event([], ['post_title' => 'Empty']);

        $data = $this->exported();

        $this->assertSame(['performers' => 'Lunaar', 'price' => 'free', 'ticket' => ['label' => 'Tickets', 'url' => 'https://example.org/t'], 'links' => [], 'club_event' => false], $this->event_row($data, 'Full')['ext']);
        $this->assertNull($this->event_row($data, 'Empty')['ext']['ticket']);
    }

    public function testDescriptionsLoseTheirBlockComments(): void
    {
        $this->create_event([], ['post_title' => 'Blocks', 'post_content' => "<!-- wp:paragraph -->\n<p>Hello</p>\n<!-- /wp:paragraph -->"]);

        $this->assertSame('<p>Hello</p>', $this->event_row($this->exported(), 'Blocks')['description']);
    }

    public function testTitlesAreWrittenAsPlainText(): void
    {
        $term = wp_insert_term('Rock & Roll', CategoryTaxonomy::NAME);
        $id   = $this->create_event([], ['post_title' => 'Tom &amp; Jerry']);
        wp_set_object_terms($id, [(int) $term['term_id']], CategoryTaxonomy::NAME);

        $data = $this->exported();

        $this->assertSame('Tom & Jerry', $this->event_row($data, 'Tom & Jerry')['title']);
        $this->assertContains('Rock & Roll', array_column($data['categories'], 'title'));
    }

    // --- files ----------------------------------------------------------------------------------------------

    public function testJsonFileIsReadableByTheImportReader(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'File']);
        $path = $this->write_tmp('', 'json');

        $counts = Service::export_json($path);

        $this->assertSame(1, $counts['events']);

        $reader = new ArchiveReader($path);
        $reader->open();

        $this->assertFalse($reader->has_images());
        $this->assertCount(1, $reader->data()['events']);
    }

    public function testExportWritesUnicodeAndSlashesUnescaped(): void
    {
        $this->create_event([], ['post_title' => 'Ünïcödé / slash']);
        $path = $this->write_tmp('', 'json');

        Service::export_json($path);

        $text = (string) file_get_contents($path);

        $this->assertStringContainsString('Ünïcödé / slash', $text);
        $this->assertStringNotContainsString('\\u00', $text);
    }

    public function testZipExportContainsTheJsonAndThePortableImagePaths(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The zip extension is missing.');
        }

        $this->create_event([], ['post_title' => 'Zipped']);
        $path = $this->write_tmp('', 'zip');

        $counts = Service::export_zip($path);

        $this->assertSame(0, $counts['images']);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertNotFalse($zip->locateName('dinkycal.json'));

        $document = json_decode((string) $zip->getFromName('dinkycal.json'), true);

        $this->assertSame([], $document['media']);
        $this->assertSame([], $document['media_missing']);
    }

    // --- round trip (specification 09, M7 b) ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalised(array $data): array
    {
        $categories = array_column($data['categories'], 'title', 'id');
        $venues     = array_column($data['venues'], 'title', 'id');

        $data['categories'] = array_map(static function ($c) {
            unset($c['id']);

            return $c;
        }, $data['categories']);
        $data['venues'] = array_map(static function ($v) {
            unset($v['id'], $v['created'], $v['modified']);

            return $v;
        }, $data['venues']);
        $data['events'] = array_map(static function ($e) use ($categories, $venues) {
            $e['category'] = $categories[$e['category_id']] ?? null;
            $e['venue']    = $venues[$e['venue_id']] ?? null;
            unset($e['id'], $e['category_id'], $e['venue_id'], $e['created'], $e['modified']);

            return $e;
        }, $data['events']);

        usort($data['events'], static fn ($a, $b) => [$a['date_from'], $a['title']] <=> [$b['date_from'], $b['title']]);
        unset($data['exported_at']);

        return $data;
    }

    private function wipe(): void
    {
        foreach ([EventPostType::NAME, VenuePostType::NAME] as $type) {
            foreach (Posts::all($type) as $post) {
                wp_delete_post($post->ID, true);
            }
        }

        foreach (get_terms(['taxonomy' => CategoryTaxonomy::NAME, 'hide_empty' => false, 'fields' => 'ids']) as $term_id) {
            wp_delete_term((int) $term_id, CategoryTaxonomy::NAME);
        }
    }

    public function testExportThenImportIntoAnEmptySiteThenExportGivesTheSameData(): void
    {
        Service::import(DINKYCAL_DIR . 'samples/beispieldaten-schallwende.json', false);

        // Add what the sample does not cover: extension fields, a postponed event, a club event, a ticket link.
        $this->create_event(['performers' => 'Meesha', 'price' => '33 €', 'ticket_label' => 'Tickets', 'ticket_url' => 'https://example.org/t', 'notice' => 'postponed', 'club_event' => true], ['post_title' => 'Round trip']);

        $first = (new Exporter(true))->build_data();

        $file = $this->write_tmp((string) wp_json_encode($first, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->wipe();

        $this->assertCount(0, $this->all_event_ids());

        $imported = Service::import($file, false);

        $this->assertSame([], $imported['errors']);
        $this->assertSame(count($first['events']), $imported['events_created']);

        $second = (new Exporter(true))->build_data();

        $this->assertEquals($this->normalised($first), $this->normalised($second));
    }

    // --- iCalendar export ----------------------------------------------------------------------------------------

    public function testIcsExportHasPublishedEventsOnly(): void
    {
        $this->set_today('2026-12-01');
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Upcoming']);
        $this->create_event(['date_from' => '2026-11-05'], ['post_title' => 'Past']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Draft', 'post_status' => 'draft']);

        $all = $this->write_tmp('', 'ics');
        $this->assertSame(['events' => 2], Service::export_ics($all, 'all'));

        $upcoming = $this->write_tmp('', 'ics');
        $this->assertSame(['events' => 1], Service::export_ics($upcoming, 'upcoming'));

        $text = (string) file_get_contents($upcoming);

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $text);
        $this->assertStringContainsString('SUMMARY:Upcoming', $text);
        $this->assertStringNotContainsString('SUMMARY:Past', $text);
        $this->assertStringNotContainsString('Draft', $text);
        remove_all_filters('dinkycal_today');
    }

    public function testIcsExportByCategory(): void
    {
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $a    = $this->create_event([], ['post_title' => 'In category']);
        wp_set_object_terms($a, [$term], CategoryTaxonomy::NAME);
        $this->create_event([], ['post_title' => 'Elsewhere']);

        $path = $this->write_tmp('', 'ics');

        $this->assertSame(['events' => 1], Service::export_ics($path, 'all', 'verein'));
        $this->assertStringContainsString('SUMMARY:In category', (string) file_get_contents($path));
    }

    public function testUnwritableTargetsGiveAClearError(): void
    {
        $this->expectException(RuntimeException::class);

        Service::export_json('/nonexistent-folder/export.json');
    }
}
