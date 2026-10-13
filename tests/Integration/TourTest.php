<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\EventMetabox;
use Dinkycal\WP\Frontend\SingleRenderer;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Tours\Tours;

/**
 * M9: tours (the same programme on several dates).
 */
final class TourTest extends IntegrationTestCase
{
    private const KEY = '0123456789abcdef';

    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option('date_format', 'F j, Y');
        update_option(Settings::OPTION, Settings::defaults());
        (new EventMetabox())->register();
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
    }

    public function tear_down(): void
    {
        $_POST = [];
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    /** @param array<string, mixed> $form */
    private function submit(int $post_id, array $form): void
    {
        $_POST = ['dinkycal' => $form, 'dinkycal_event_nonce' => wp_create_nonce('dinkycal_save_event')];

        wp_update_post(['ID' => $post_id, 'post_title' => get_the_title($post_id)]);
    }

    private function tour_event(string $title, string $date): int
    {
        return $this->create_event(['date_from' => $date, 'tour' => self::KEY], ['post_title' => $title]);
    }

    public function testOptionsListToursWithCountAndSpan(): void
    {
        $this->tour_event('Bridge to Imla Erlensee', '2026-12-10');
        $this->tour_event('Bridge to Imla Würzburg', '2026-12-20');
        $this->create_event(['date_from' => '2026-12-12'], ['post_title' => 'No tour']);

        $options = Tours::options();

        $this->assertSame([self::KEY], array_keys($options));
        $this->assertStringContainsString('Bridge to Imla Erlensee', $options[self::KEY]);
        $this->assertStringContainsString('2 dates', $options[self::KEY]);
        $this->assertStringContainsString('2026-12-10 – 2026-12-20', $options[self::KEY]);
    }

    public function testTrashedEventsDoNotCount(): void
    {
        $this->tour_event('A', '2026-12-10');
        $gone = $this->tour_event('B', '2026-12-11');
        wp_trash_post($gone);

        $this->assertSame(1, Tours::count(self::KEY));
        $this->assertStringContainsString('1 date', Tours::options()[self::KEY]);
    }

    public function testTheQueryFiltersByTourAndIgnoresBadKeys(): void
    {
        $this->tour_event('In tour', '2026-12-10');
        $this->create_event(['date_from' => '2026-12-11'], ['post_title' => 'Outside']);

        $this->assertSame(['In tour'], $this->titles(['tour' => self::KEY]));
        $this->assertCount(2, $this->titles(['tour' => 'x OR 1=1']), 'an invalid key is ignored, never put into a query');
    }

    public function testStartingANewTourFromTheForm(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-10'], ['post_status' => 'draft']);

        $this->submit($id, ['date_from' => '2026-12-10', 'tour_choice' => 'new']);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', EventMeta::get($id)['tour']);
    }

    public function testJoiningAndLeavingATour(): void
    {
        $this->tour_event('First', '2026-12-10');
        $id = $this->create_event(['date_from' => '2026-12-15'], ['post_title' => 'Second']);

        $this->submit($id, ['date_from' => '2026-12-15', 'tour_choice' => self::KEY]);
        $this->assertSame(self::KEY, EventMeta::get($id)['tour']);
        $this->assertSame(2, Tours::count(self::KEY));

        $this->submit($id, ['date_from' => '2026-12-15', 'tour_choice' => '']);
        $this->assertSame('', EventMeta::get($id)['tour']);
        $this->assertSame(1, Tours::count(self::KEY));
    }

    public function testAMadeUpKeyInTheFormIsRefused(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-15']);

        $this->submit($id, ['date_from' => '2026-12-15', 'tour_choice' => 'not-a-key']);

        $this->assertSame('', EventMeta::get($id)['tour']);
    }

    public function testASaveWithoutTheTourFieldLeavesTheTourAlone(): void
    {
        $id = $this->tour_event('Keeps its tour', '2026-12-10');

        $this->submit($id, ['date_from' => '2026-12-10']);

        $this->assertSame(self::KEY, EventMeta::get($id)['tour']);
    }

    public function testTheMetaboxShowsTheOtherDates(): void
    {
        $this->tour_event('Other date', '2026-12-10');
        $id = $this->tour_event('This date', '2026-12-20');

        ob_start();
        (new EventMetabox())->render(get_post($id));
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('dinkycal-tour-dates', $html);
        $this->assertStringContainsString('Other date', $html);
        $this->assertStringNotContainsString('Start a new tour', $html, 'already in a tour');
    }

    public function testTheDetailPageListsTheFurtherUpcomingDatesOfTheTour(): void
    {
        $this->tour_event('Tour Würzburg', '2026-12-20');
        $this->tour_event('Tour Erlensee', '2026-12-10');
        $this->tour_event('Tour Past', '2026-11-01');
        $this->create_event(['date_from' => '2026-12-12', 'tour' => self::KEY, 'notice' => 'cancelled'], ['post_title' => 'Tour Cancelled']);
        $this->create_event(['date_from' => '2026-12-11'], ['post_title' => 'Not in the tour']);
        $this_one = $this->tour_event('Tour Here', '2026-12-30');

        $html = SingleRenderer::render(get_post($this_one));

        $this->assertStringContainsString('class="dinkycal-tour"', $html);
        $this->assertStringContainsString('More dates of this tour', $html);

        $section = substr($html, (int) strpos($html, 'class="dinkycal-tour"'));
        $section = substr($section, 0, (int) strpos($section, '</section>'));

        $this->assertLessThan(strpos($section, 'Tour Würzburg'), strpos($section, 'Tour Erlensee'), 'in date order');
        $this->assertStringNotContainsString('Tour Here', $section);
        $this->assertStringNotContainsString('Tour Past', $section);
        $this->assertStringNotContainsString('Tour Cancelled', $section);
        $this->assertStringNotContainsString('Not in the tour', $section);
    }

    public function testNoTourSectionWithoutOtherDates(): void
    {
        $alone = $this->tour_event('Alone', '2026-12-10');
        $plain = $this->create_event(['date_from' => '2026-12-11']);

        $this->assertStringNotContainsString('dinkycal-tour"', SingleRenderer::render(get_post($alone)));
        $this->assertStringNotContainsString('dinkycal-tour"', SingleRenderer::render(get_post($plain)));
    }
}
