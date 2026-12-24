<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\EventMetabox;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Tags;

/**
 * Metabox saving, publish protection and the publish-date rule (M1 acceptance).
 */
final class EventSavingTest extends IntegrationTestCase
{
    private int $editor;

    public function set_up(): void
    {
        parent::set_up();

        (new EventMetabox())->register();

        $this->editor = self::factory()->user->create(['role' => 'editor']);
        wp_set_current_user($this->editor);
    }

    public function tear_down(): void
    {
        $_POST = [];
        delete_transient('dinkycal_notices_' . $this->editor);

        parent::tear_down();
    }

    /** @param array<string, mixed> $form */
    private function submit(int $post_id, array $form, bool $with_nonce = true): void
    {
        $_POST = ['dinkycal' => $form];

        if ($with_nonce) {
            $_POST['dinkycal_event_nonce'] = wp_create_nonce('dinkycal_save_event');
        }

        wp_update_post(['ID' => $post_id, 'post_title' => get_the_title($post_id)]);
    }

    private function draft(): int
    {
        return $this->create_event(['date_from' => ''], ['post_status' => 'draft']);
    }

    /** @return list<array{level: string, text: string}> */
    private function notices(): array
    {
        $stored = get_transient('dinkycal_notices_' . $this->editor);

        return is_array($stored) ? $stored : [];
    }

    public function testAllFieldsAreSavedAndReadBack(): void
    {
        $venue    = $this->create_venue('Gasthaus Goeke');
        $post_id  = $this->draft();
        $category = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];

        $this->submit($post_id, [
            'date_from'    => '2026-12-05',
            'date_to'      => '',
            'time_from'    => '10:30',
            'time_to'      => '12:30',
            'venue_id'     => (string) $venue,
            'performers'   => 'Lunaar',
            'price'        => 'free',
            'ticket_label' => 'Registration',
            'ticket_url'   => 'mailto:info@example.org',
            'links'        => [['label' => 'Venue', 'url' => 'https://example.org']],
            'notice'       => 'postponed',
            'notice_text'  => 'New date follows',
            'club_event'   => '1',
            'category'     => (string) $category,
        ]);

        $meta = EventMeta::get($post_id);

        $this->assertSame('2026-12-05', $meta['date_from']);
        $this->assertSame('2026-12-05', $meta['date_to']);
        $this->assertSame('10:30', $meta['time_from']);
        $this->assertSame($venue, $meta['venue_id']);
        $this->assertSame('mailto:info@example.org', $meta['ticket_url']);
        $this->assertSame([['label' => 'Venue', 'url' => 'https://example.org']], $meta['links']);
        $this->assertFalse(Tags::is_club($post_id), 'the club tag is not a form field: the tag box handles it');
        $this->assertSame('postponed', $meta['notice']);
        $this->assertSame([(int) $category], array_map('intval', wp_get_object_terms($post_id, CategoryTaxonomy::NAME, ['fields' => 'ids'])));
    }

    public function testClearingAFieldRemovesIt(): void
    {
        $post_id = $this->create_event(['performers' => 'Someone', 'club_event' => true]);

        $this->submit($post_id, ['date_from' => '2027-01-15', 'performers' => '']);

        $this->assertSame('', get_post_meta($post_id, '_dinkycal_performers', true));
        $this->assertSame([], get_post_meta($post_id, '_dinkycal_performers'), 'empty optional fields are not stored');
    }

    public function testSubmissionWithoutNonceIsIgnored(): void
    {
        $post_id = $this->create_event(['performers' => 'Original']);

        $this->submit($post_id, ['date_from' => '2030-01-01', 'performers' => 'Hacked'], false);

        $this->assertSame('Original', EventMeta::get($post_id)['performers']);
        $this->assertSame('2027-01-15', EventMeta::get($post_id)['date_from']);
    }

    public function testQuickEditAndBulkEditNeverTouchEventMeta(): void
    {
        $post_id = $this->create_event(['performers' => 'Original', 'time_from' => '19:30']);

        // Quick edit posts title/status/etc. but none of the metabox fields and no nonce.
        $_POST = ['action' => 'inline-save', 'post_ID' => $post_id, 'post_title' => 'Renamed'];
        wp_update_post(['ID' => $post_id, 'post_title' => 'Renamed']);

        $meta = EventMeta::get($post_id);

        $this->assertSame('Original', $meta['performers']);
        $this->assertSame('19:30', $meta['time_from']);
        $this->assertSame('2027-01-15', $meta['date_from']);
    }

    public function testRevisionsAndAutosavesDoNotWriteMeta(): void
    {
        $post_id = $this->create_event(['performers' => 'Original']);
        $this->submit($post_id, ['date_from' => '2027-01-15', 'performers' => 'Saved']);

        $revision = wp_save_post_revision($post_id);

        if (is_int($revision) && $revision > 0) {
            $_POST = [
                'dinkycal_event_nonce' => wp_create_nonce('dinkycal_save_event'),
                'dinkycal'             => ['date_from' => '2030-01-01', 'performers' => 'From revision'],
            ];
            (new EventMetabox())->save($revision, get_post($revision));
            $this->assertSame([], get_post_meta($revision, '_dinkycal_performers'));
        }

        $this->assertSame('Saved', EventMeta::get($post_id)['performers']);
    }

    public function testUserWithoutPermissionCannotSave(): void
    {
        $post_id = $this->create_event(['performers' => 'Original']);

        $author = self::factory()->user->create(['role' => 'author']);
        wp_set_current_user($author);

        $_POST = [
            'dinkycal_event_nonce' => wp_create_nonce('dinkycal_save_event'),
            'dinkycal'             => ['date_from' => '2027-01-15', 'performers' => 'Hacked'],
        ];
        (new EventMetabox())->save($post_id, get_post($post_id));

        $this->assertSame('Original', EventMeta::get($post_id)['performers']);
    }

    public function testPublishingWithoutDateFallsBackToDraftWithMessage(): void
    {
        $post_id = $this->draft();

        $_POST = [
            'dinkycal'             => ['date_from' => '', 'performers' => 'x'],
            'dinkycal_event_nonce' => wp_create_nonce('dinkycal_save_event'),
        ];
        wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);

        $this->assertSame('draft', get_post_status($post_id));
        $this->assertNotEmpty(array_filter($this->notices(), static fn ($n) => 'error' === $n['level']));
    }

    public function testDraftWithoutDateCanBeSaved(): void
    {
        $post_id = $this->draft();

        $this->submit($post_id, ['date_from' => '', 'performers' => 'x']);

        $this->assertSame('draft', get_post_status($post_id));
        $this->assertSame('x', EventMeta::get($post_id)['performers']);
    }

    public function testPublishingWithDateWorks(): void
    {
        $post_id  = $this->draft();
        $category = (int) term_exists('konzerte', CategoryTaxonomy::NAME)['term_id'];

        $_POST = [
            'dinkycal'             => ['date_from' => '2027-03-01', 'category' => (string) $category],
            'dinkycal_event_nonce' => wp_create_nonce('dinkycal_save_event'),
        ];
        wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);

        $this->assertSame('publish', get_post_status($post_id));
    }

    public function testPublishingWithoutCategoryFallsBackToDraftWithMessage(): void
    {
        $post_id = $this->draft();

        $_POST = [
            'dinkycal'             => ['date_from' => '2027-03-01', 'category' => '0'],
            'dinkycal_event_nonce' => wp_create_nonce('dinkycal_save_event'),
        ];
        wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);

        $this->assertSame('draft', get_post_status($post_id));
        $this->assertNotEmpty(array_filter($this->notices(), static fn ($n) => 'error' === $n['level']));
    }

    /** The block editor publishes first and sends the form in a second request. */
    public function testFormSentAfterPublishingStillRequiresACategory(): void
    {
        $post_id = $this->create_event([], ['post_status' => 'draft']);
        wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);

        $this->submit($post_id, ['date_from' => '2027-03-01']);

        $this->assertSame('draft', get_post_status($post_id));
    }

    public function testPublishedEventWithoutCategoryStaysOnlineWithAWarning(): void
    {
        $post_id = $this->create_event();
        delete_transient('dinkycal_published_' . $post_id);

        $this->submit($post_id, ['date_from' => '2027-03-01']);

        $this->assertSame('publish', get_post_status($post_id));
        $this->assertNotEmpty(array_filter($this->notices(), static fn ($n) => 'warning' === $n['level']));
    }

    public function testBulkEditCannotPublishAnEventWithoutDate(): void
    {
        $post_id = $this->draft();

        $_REQUEST['bulk_edit'] = 'Update';
        wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);
        unset($_REQUEST['bulk_edit']);

        $this->assertSame('draft', get_post_status($post_id));
    }

    public function testQuickEditCannotPublishAnEventWithoutCategory(): void
    {
        $post_id = $this->create_event([], ['post_status' => 'draft']);

        $_REQUEST['bulk_edit'] = 'Update';
        wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);
        unset($_REQUEST['bulk_edit']);

        $this->assertSame('draft', get_post_status($post_id));
        $this->assertNotEmpty(array_filter($this->notices(), static fn ($n) => 'error' === $n['level']));
    }

    public function testQuickEditKeepsAnOlderPublishedEventWithoutCategory(): void
    {
        $post_id = $this->create_event();

        $_REQUEST['bulk_edit'] = 'Update';
        wp_update_post(['ID' => $post_id, 'post_title' => 'Renamed']);
        unset($_REQUEST['bulk_edit']);

        $this->assertSame('publish', get_post_status($post_id));
    }

    public function testFuturePublishDateNeverSchedulesAnEvent(): void
    {
        $future = gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS);

        $post_id = $this->create_event(
            [],
            ['post_status' => 'publish', 'post_date' => get_date_from_gmt($future), 'post_date_gmt' => $future]
        );

        $this->assertSame('publish', get_post_status($post_id), 'not "future"/scheduled');
        $this->assertLessThanOrEqual(time() + 120, strtotime(get_post_field('post_date_gmt', $post_id) . ' UTC'));
    }

    public function testEventsAreRestVisibleWithMeta(): void
    {
        $post_id = $this->create_event(['performers' => 'Lunaar']);
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $request  = new WP_REST_Request('GET', '/wp/v2/dinkycal-events/' . $post_id);
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame('Lunaar', $response->get_data()['meta']['_dinkycal_performers']);
    }
}
