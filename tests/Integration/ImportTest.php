<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Transfer\Posts;
use Dinkycal\WP\Transfer\Service;
use Dinkycal\WP\Venues\VenueRepository;
use Dinkycal\WP\Tags;

/**
 * M7: import rules (specification 06) - the sample data, DinkyCal files, idempotency, validation.
 */
final class ImportTest extends IntegrationTestCase
{
    private const SAMPLE = 'samples/beispieldaten-schallwende.json';

    public function set_up(): void
    {
        parent::set_up();

        update_option(Settings::OPTION, Settings::defaults());
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    public function tear_down(): void
    {
        remove_all_actions('dinkycal_after_import');

        parent::tear_down();
    }

    /** @return int[] */
    private function venue_ids(): array
    {
        return array_map(static fn ($post) => $post->ID, Posts::all(VenuePostType::NAME));
    }

    private function eventByTitle(string $title): WP_Post
    {
        foreach (Posts::all(EventPostType::NAME) as $post) {
            if (html_entity_decode($post->post_title, ENT_QUOTES | ENT_HTML5) === $title) {
                return $post;
            }
        }

        $this->fail('Event not found: ' . $title);
    }

    // --- the reference acceptance test (specification 09, M7 a) ----------------------------------------

    public function testTheSampleDataImportsCompletelyAndATwoTimesImportCreatesNothing(): void
    {
        $first = Service::import(DINKYCAL_DIR . self::SAMPLE, false);

        $this->assertSame([], $first['errors']);
        $this->assertSame(15, $first['events_created']);
        $this->assertSame(13, $first['venues_created']);
        $this->assertSame(2, $first['categories_created'] + $first['categories_reused'], 'two categories (the defaults are reused)');
        $this->assertCount(15, $this->all_event_ids());
        $this->assertCount(13, $this->venue_ids());

        $second = Service::import(DINKYCAL_DIR . self::SAMPLE, false);

        $this->assertSame(0, $second['events_created']);
        $this->assertSame(0, $second['venues_created']);
        $this->assertSame(0, $second['categories_created']);
        $this->assertSame(15, $second['events_existing']);
        $this->assertSame(13, $second['venues_reused']);
        $this->assertCount(15, $this->all_event_ids(), 'nothing new');
        $this->assertCount(13, $this->venue_ids());
    }

    public function testSampleContentArrivesIntact(): void
    {
        Service::import(DINKYCAL_DIR . self::SAMPLE, false);

        $cancelled = $this->eventByTitle('Kirchenkonzert mit Joerg Dankert');
        $meta      = EventMeta::get($cancelled->ID);

        $this->assertSame('cancelled', $meta['notice']);
        $this->assertSame('19:00', $meta['time_from']);
        $this->assertSame('21:00', $meta['time_to']);
        $this->assertSame('publish', $cancelled->post_status);
        $this->assertCount(2, $meta['links']);
        $this->assertStringContainsString('Zeven', VenueRepository::address_of($meta['venue_id']));

        $tour = $this->eventByTitle('Konzert mit Bridge to Imla');
        $this->assertSame('0b2f6c1a9d3e4f57', EventMeta::get($tour->ID)['tour']);

        $over_night = array_filter(
            Posts::all(EventPostType::NAME),
            static fn ($post) => '2026-11-08' === EventMeta::get($post->ID)['date_to'] && '2026-11-07' === EventMeta::get($post->ID)['date_from']
        );
        $this->assertCount(1, $over_night, 'an event past midnight keeps both dates');

        $all_day = array_filter(Posts::all(EventPostType::NAME), static fn ($post) => '2027-03-20' === EventMeta::get($post->ID)['date_from']);
        $this->assertSame('', EventMeta::get(array_values($all_day)[0]->ID)['time_from'], 'an event without a time stays without one');

        $this->assertNotEmpty(wp_get_object_terms($cancelled->ID, CategoryTaxonomy::NAME, ['fields' => 'slugs']));
    }

    public function testDryRunWritesNothingAndReportsWhatARealRunDoes(): void
    {
        $dry = Service::import(DINKYCAL_DIR . self::SAMPLE, true);

        $this->assertTrue($dry['dry_run']);
        $this->assertCount(0, $this->all_event_ids());
        $this->assertCount(0, $this->venue_ids());

        $real = Service::import(DINKYCAL_DIR . self::SAMPLE, false);

        foreach (['events_created', 'events_existing', 'venues_created', 'venues_reused', 'categories_created', 'categories_reused'] as $key) {
            $this->assertSame($real[$key], $dry[$key], $key);
        }
        $this->assertSame($real['warnings'], $dry['warnings']);
    }

    public function testRepeatedDryRunsOnAFilledSiteReportNothingToDo(): void
    {
        Service::import(DINKYCAL_DIR . self::SAMPLE, false);

        $dry = Service::import(DINKYCAL_DIR . self::SAMPLE, true);

        $this->assertSame(0, $dry['events_created']);
        $this->assertSame(15, $dry['events_existing']);
    }

    // --- idempotency rules ------------------------------------------------------------------------------

    public function testAnExistingEventIsNeverUpdated(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05', 'time_from' => '19:30', 'performers' => 'Local edit'], ['post_title' => 'Concert']);

        $result = $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'concert', 'time_from' => '19:30:00', 'description' => '<p>From the file</p>']),
        ]));

        $this->assertSame(1, $result['events_existing']);
        $this->assertSame(0, $result['events_created']);
        $this->assertSame('Local edit', EventMeta::get($id)['performers']);
        $this->assertSame('', get_post_field('post_content', $id));
    }

    public function testTwoIdenticalEventsInOneFileBecomeOne(): void
    {
        $result = $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Twin']),
            $this->export_event(2, ['title' => 'Twin']),
        ]));

        $this->assertSame(1, $result['events_created']);
        $this->assertSame(1, $result['events_existing']);
    }

    public function testSameTitleAtAnotherPlaceOrTimeIsAnotherEvent(): void
    {
        $venues = [
            ['id' => 1, 'title' => 'Hall A', 'alias' => '', 'address' => 'Street 1, Bochum', 'description' => '', 'published' => 1, 'ordering' => 1, 'created' => null, 'modified' => null],
            ['id' => 2, 'title' => 'Hall B', 'alias' => '', 'address' => 'Street 2, Bochum', 'description' => '', 'published' => 1, 'ordering' => 2, 'created' => null, 'modified' => null],
        ];

        $result = $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Tour show', 'venue_id' => 1, 'time_from' => '20:00:00']),
            $this->export_event(2, ['title' => 'Tour show', 'venue_id' => 2, 'time_from' => '20:00:00']),
            $this->export_event(3, ['title' => 'Tour show', 'venue_id' => 2, 'time_from' => '21:00:00']),
        ], $venues));

        $this->assertSame(3, $result['events_created']);
    }

    public function testVenuesAndCategoriesAreReusedAndNeverChanged(): void
    {
        $existing = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65');
        $term     = wp_insert_term('Own name', CategoryTaxonomy::NAME, ['slug' => 'custom']);
        $this->assertIsArray($term);

        $result = $this->import_document($this->export_document(
            [$this->export_event(1, ['category_id' => 7, 'venue_id' => 3])],
            [['id' => 3, 'title' => 'GASTHAUS GOEKE', 'alias' => '', 'address' => 'josephinenstraße 65', 'description' => 'new text', 'published' => 1, 'ordering' => 1, 'created' => null, 'modified' => null]],
            [['id' => 7, 'title' => 'Imported name', 'alias' => 'custom', 'description' => 'new', 'published' => 1, 'ordering' => 1, 'created' => null, 'modified' => null]]
        ));

        $this->assertSame(1, $result['venues_reused']);
        $this->assertSame(1, $result['categories_reused']);
        $this->assertSame(0, $result['venues_created'] + $result['categories_created']);
        $this->assertSame('Gasthaus Goeke', get_the_title($existing));
        $this->assertSame('Own name', get_term((int) $term['term_id'])->name);

        $event = $this->eventByTitle('Event 1');
        $this->assertSame($existing, EventMeta::get($event->ID)['venue_id']);
        $this->assertSame([(int) $term['term_id']], array_map('intval', wp_get_object_terms($event->ID, CategoryTaxonomy::NAME, ['fields' => 'ids'])));
    }

    public function testVenueWithSameNameButOtherAddressIsANewVenue(): void
    {
        $this->create_venue('Hall', 'Street 1');

        $result = $this->import_document($this->export_document(
            [],
            [['id' => 1, 'title' => 'Hall', 'alias' => '', 'address' => 'Street 2', 'description' => '', 'published' => 1, 'ordering' => 1, 'created' => null, 'modified' => null]]
        ));

        $this->assertSame(1, $result['venues_created']);
    }

    public function testPlaceholderVenuesAndVenuesWithoutAddressBecomeFreeText(): void
    {
        $result = $this->import_document($this->export_document(
            [
                $this->export_event(1, ['title' => 'Stream night', 'venue_id' => 1]),
                $this->export_event(2, ['title' => 'Club night', 'venue_id' => 2]),
                $this->export_event(3, ['title' => 'Real place', 'venue_id' => 3]),
            ],
            [
                ['id' => 1, 'title' => 'Online', 'alias' => '', 'address' => 'Somewhere in Norfolk', 'description' => '', 'published' => 1, 'ordering' => 1, 'created' => null, 'modified' => null],
                ['id' => 2, 'title' => 'Kulturbunker', 'alias' => '', 'address' => '', 'description' => '', 'published' => 1, 'ordering' => 2, 'created' => null, 'modified' => null],
                ['id' => 3, 'title' => 'Gasthaus', 'alias' => '', 'address' => 'Street 1', 'description' => '', 'published' => 1, 'ordering' => 3, 'created' => null, 'modified' => null],
            ]
        ));

        $this->assertSame(1, $result['venues_created']);
        $this->assertSame(2, $result['venues_as_text']);

        $stream = EventMeta::get($this->eventByTitle('Stream night')->ID);
        $this->assertSame(0, $stream['venue_id']);
        $this->assertSame('Online', $stream['location']);
        $this->assertSame('', $stream['address'], 'the meaningless geocoded address is not kept');

        $this->assertSame('Kulturbunker', EventMeta::get($this->eventByTitle('Club night')->ID)['location']);
        $this->assertGreaterThan(0, EventMeta::get($this->eventByTitle('Real place')->ID)['venue_id']);
    }

    // --- validation -----------------------------------------------------------------------------------------

    public function testInvalidEventsAreReportedAndNothingElseIsAffected(): void
    {
        $result = $this->import_document($this->export_document([
            $this->export_event(1, ['title' => '']),
            $this->export_event(2, ['title' => 'No date', 'date_from' => null]),
            $this->export_event(3, ['title' => 'Impossible date', 'date_from' => '2026-02-30']),
            $this->export_event(4, ['title' => 'Backwards', 'date_from' => '2026-12-05', 'date_to' => '2026-12-01']),
            $this->export_event(5, ['title' => 'Fine']),
            'not an event',
        ]));

        $this->assertSame(1, $result['events_created']);
        $this->assertCount(5, $result['errors']);
        $this->assertSame([1, 2, 3, 4, 0], array_column($result['errors'], 'id'));
        $this->assertCount(1, $this->all_event_ids());
    }

    public function testBadValuesAreDroppedWithWarnings(): void
    {
        $result = $this->import_document($this->export_document([
            $this->export_event(1, [
                'title'       => 'Dirty',
                'time_from'   => '25:99:00',
                'time_to'     => 'later',
                'link'        => 'javascript:alert(1)',
                'notice'      => 'on-fire',
                'notice_text' => '<b>Text</b>',
                'tour'        => 'not-a-tour',
            ]),
        ]));

        $this->assertSame(1, $result['events_created']);

        foreach (['time_dropped', 'link_dropped', 'notice_dropped', 'tour_dropped'] as $code) {
            $this->assertArrayHasKey($code, $result['warnings'], $code);
        }

        $meta = EventMeta::get($this->eventByTitle('Dirty')->ID);

        $this->assertSame('', $meta['time_from']);
        $this->assertSame('', $meta['time_to']);
        $this->assertSame([], $meta['links']);
        $this->assertSame('', $meta['notice']);
        $this->assertSame('', $meta['notice_text']);
        $this->assertSame('', $meta['tour']);
    }

    public function testEndTimeWithoutStartTimeIsDropped(): void
    {
        $result = $this->import_document($this->export_document([$this->export_event(1, ['title' => 'Odd', 'time_from' => null, 'time_to' => '22:00:00'])]));

        $this->assertArrayHasKey('time_dropped', $result['warnings']);
        $this->assertSame('', EventMeta::get($this->eventByTitle('Odd')->ID)['time_to']);
    }

    public function testDescriptionsAreFilteredLikeFormInput(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Filtered', 'description' => '<p>Hello <script>alert(1)</script><b onclick="x()">bold</b> <a href="javascript:evil()">link</a></p>']),
        ]));

        $content = get_post_field('post_content', $this->eventByTitle('Filtered')->ID);

        $this->assertStringContainsString('Hello', $content);
        $this->assertStringContainsString('<b>bold</b>', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('javascript:', $content);
    }

    public function testStatesMapToPostStatus(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Public', 'published' => 1]),
            $this->export_event(2, ['title' => 'Hidden', 'published' => 0]),
            $this->export_event(3, ['title' => 'Trashed', 'published' => -2]),
            $this->export_event(4, ['title' => 'Strange', 'published' => 7]),
        ]));

        $this->assertSame('publish', $this->eventByTitle('Public')->post_status);
        $this->assertSame('draft', $this->eventByTitle('Hidden')->post_status);
        $this->assertSame('trash', $this->eventByTitle('Trashed')->post_status);
        $this->assertSame('draft', $this->eventByTitle('Strange')->post_status, 'an unknown state never publishes');
    }

    public function testUnknownReferencesAreWarnedAbout(): void
    {
        $result = $this->import_document($this->export_document([$this->export_event(1, ['title' => 'Lost', 'category_id' => 99, 'venue_id' => 98])]));

        $this->assertArrayHasKey('category_unknown', $result['warnings']);
        $this->assertArrayHasKey('venue_unknown', $result['warnings']);
        $this->assertSame(1, $result['events_created']);
    }

    // --- DinkyCal (Joomla) files ------------------------------------------------------------------------------

    public function testTheOldSingleLinkBecomesTheFirstInfoLinkAndExtensionFieldsAreOptional(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'From Joomla', 'link' => 'https://example.org/info', 'notice' => 'changed', 'notice_text' => 'New hall']),
        ]));

        $meta = EventMeta::get($this->eventByTitle('From Joomla')->ID);

        $this->assertSame([['label' => 'Website', 'url' => 'https://example.org/info']], $meta['links']);
        $this->assertSame('changed', $meta['notice']);
        $this->assertSame('New hall', $meta['notice_text']);
        $this->assertSame('', $meta['performers']);
        $this->assertFalse(Tags::is_club($this->eventByTitle('From Joomla')->ID));
    }

    public function testExtensionFieldsAreUsedWhenPresent(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, [
                'title' => 'Plugin export',
                'link'  => 'https://example.org/first',
                'notice' => 'changed',
                'ext'   => [
                    'performers' => 'Lunaar',
                    'price'      => 'free',
                    'ticket'     => ['label' => 'Register', 'url' => 'mailto:info@example.org'],
                    'links'      => [['label' => 'Own', 'url' => 'https://example.org/own']],
                    'club_event' => true,
                    'notice'     => 'postponed',
                ],
            ]),
        ]));

        $meta = EventMeta::get($this->eventByTitle('Plugin export')->ID);

        $this->assertSame('Lunaar', $meta['performers']);
        $this->assertSame('free', $meta['price']);
        $this->assertSame('mailto:info@example.org', $meta['ticket_url']);
        $this->assertSame('Register', $meta['ticket_label']);
        $this->assertSame([['label' => 'Own', 'url' => 'https://example.org/own']], $meta['links'], 'the list wins over the old single link');
        $this->assertTrue(Tags::is_club($this->eventByTitle('Plugin export')->ID));
        $this->assertSame('postponed', $meta['notice'], 'the original type wins over the Joomla-compatible one');
    }

    public function testTheClubCategoryMarksClubEventsUnlessTheExtensionSaysOtherwise(): void
    {
        $categories = [['id' => 2, 'title' => 'Verein', 'alias' => 'verein', 'description' => '', 'published' => 1, 'ordering' => 1, 'created' => null, 'modified' => null]];

        $this->import_document($this->export_document(
            [
                $this->export_event(1, ['title' => 'By category', 'category_id' => 2]),
                $this->export_event(2, ['title' => 'Explicit no', 'category_id' => 2, 'ext' => ['club_event' => false]]),
                $this->export_event(3, ['title' => 'No category']),
            ],
            [],
            $categories
        ));

        $this->assertTrue(Tags::is_club($this->eventByTitle('By category')->ID));
        $this->assertFalse(Tags::is_club($this->eventByTitle('Explicit no')->ID));
        $this->assertFalse(Tags::is_club($this->eventByTitle('No category')->ID));

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['map_category_to_club' => '']));
        $this->import_document($this->export_document([$this->export_event(9, ['title' => 'Mapping off', 'category_id' => 2])], [], $categories));

        $this->assertFalse(Tags::is_club($this->eventByTitle('Mapping off')->ID));
    }

    public function testAliasDatesAndSourceAreKept(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(41, ['title' => 'Aliased', 'alias' => 'my-alias', 'created' => '2020-05-17 12:30:00']),
        ]));

        $post = $this->eventByTitle('Aliased');

        $this->assertSame('my-alias', $post->post_name);
        $this->assertSame('2020-05-17 12:30:00', $post->post_date_gmt);
        $this->assertMatchesRegularExpression('/^dinkycal:[0-9a-f]{8}:41$/', EventMeta::get($post->ID)['source_id']);
    }

    public function testAFutureCreationDateNeverSchedulesTheEvent(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'From the future', 'created' => '2099-01-01 00:00:00']),
        ]));

        $this->assertSame('publish', $this->eventByTitle('From the future')->post_status);
    }

    public function testDuplicateTitlesGetTheDateInTheirAddress(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Breakfast']);

        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Breakfast', 'date_from' => '2027-01-09', 'date_to' => '2027-01-09']),
        ]));

        $slugs = array_map(static fn ($post) => $post->post_name, array_filter(Posts::all(EventPostType::NAME), static fn ($post) => 'Breakfast' === $post->post_title));

        $this->assertContains('breakfast', $slugs);
        $this->assertContains('breakfast-2027-01-09', $slugs);
    }

    public function testTheAfterImportHookRunsOnlyForRealImports(): void
    {
        $calls = [];
        add_action('dinkycal_after_import', static function ($result) use (&$calls) {
            $calls[] = $result['events_created'];
        });

        $this->import_document($this->export_document([$this->export_event(1)]), true);
        $this->assertSame([], $calls);

        $this->import_document($this->export_document([$this->export_event(1)]));
        $this->assertSame([1], $calls);
    }

    public function testNoExternalRequestsAreMade(): void
    {
        $requests = [];
        add_filter('pre_http_request', static function ($pre, $args, $url) use (&$requests) {
            $requests[] = $url;

            return new WP_Error('blocked', 'no requests expected');
        }, 10, 3);

        Service::import(DINKYCAL_DIR . self::SAMPLE, false);

        $this->assertSame([], $requests);
    }
}
