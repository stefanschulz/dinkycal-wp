<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\Validation;

/**
 * One test per validation rule of specification 02 (section "Validierung beim Speichern").
 */
final class ValidationTest extends IntegrationTestCase
{
    private function messageLevels(array $result): array
    {
        return array_column($result['messages'], 'level');
    }

    public function testValidDatesAreKept(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'date_to' => '2026-12-07']);

        $this->assertSame('2026-12-05', $result['values']['date_from']);
        $this->assertSame('2026-12-07', $result['values']['date_to']);
        $this->assertSame([], $result['messages']);
    }

    public function testInvalidStartDateIsEmptyAndReported(): void
    {
        $result = Validation::validate(['date_from' => '2026-02-30']);

        $this->assertSame('', $result['values']['date_from']);
        $this->assertSame(['error'], $this->messageLevels($result));
    }

    public function testEmptyEndDateDefaultsToStartDate(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'date_to' => '']);

        $this->assertSame('2026-12-05', $result['values']['date_to']);
        $this->assertSame([], $result['messages']);
    }

    public function testEndDateBeforeStartIsCorrectedWithMessage(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'date_to' => '2026-12-01']);

        $this->assertSame('2026-12-05', $result['values']['date_to']);
        $this->assertSame(['warning'], $this->messageLevels($result));
    }

    public function testEndTimeWithoutStartTimeIsDiscarded(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'time_from' => '', 'time_to' => '22:00']);

        $this->assertSame('', $result['values']['time_to']);
        $this->assertCount(1, $result['messages']);
    }

    public function testSameDayEndBeforeStartWarnsButKeepsValues(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'date_to' => '', 'time_from' => '22:00', 'time_to' => '02:00']);

        $this->assertSame('22:00', $result['values']['time_from']);
        $this->assertSame('02:00', $result['values']['time_to']);
        $this->assertSame(['warning'], $this->messageLevels($result));
    }

    public function testEndBeforeStartOnFollowingDayIsFine(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'date_to' => '2026-12-06', 'time_from' => '22:00', 'time_to' => '02:00']);

        $this->assertSame([], $result['messages']);
    }

    public function testTimesAreNormalizedAndInvalidOnesRemoved(): void
    {
        $result = Validation::validate(['date_from' => '2026-12-05', 'time_from' => '9:30', 'time_to' => '25:99']);

        $this->assertSame('09:30', $result['values']['time_from']);
        $this->assertSame('', $result['values']['time_to']);
        $this->assertSame('19:30', Validation::time('19:30:00'));
    }

    public function testUrlsAllowOnlyHttpAndMailtoForTickets(): void
    {
        $this->assertSame('https://example.org/t', Validation::url('https://example.org/t'));
        $this->assertSame('', Validation::url('javascript:alert(1)'));
        $this->assertSame('', Validation::url('data:text/html,<script>alert(1)</script>'));
        $this->assertSame('', Validation::url('mailto:a@example.org'), 'mailto is only for the ticket link');
        $this->assertSame('mailto:a@example.org', Validation::url('mailto:a@example.org', true));
        $this->assertSame('', Validation::url('ftp://example.org'));

        $result = Validation::validate(['ticket_url' => 'javascript:alert(1)']);
        $this->assertSame('', $result['values']['ticket_url']);
        $this->assertCount(1, $result['messages']);
    }

    public function testLinksAreLimitedAndFiltered(): void
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $rows[] = ['label' => 'L' . $i, 'url' => 'https://example.org/' . $i];
        }
        $rows[] = ['label' => 'bad', 'url' => 'javascript:alert(1)'];
        $rows[] = ['label' => '', 'url' => ''];

        $result = Validation::validate(['links' => $rows]);

        $this->assertCount(8, $result['values']['links']);
        $this->assertSame('https://example.org/0', $result['values']['links'][0]['url']);
        $this->assertSame(['warning'], $this->messageLevels($result));
    }

    public function testTextsAreSanitizedAndCut(): void
    {
        $result = Validation::validate([
            'performers' => '<b>Meesha</b> & friends',
            'price'      => str_repeat('x', 300),
            'location'   => "Line one\nLine two",
        ]);

        $this->assertSame('Meesha & friends', $result['values']['performers']);
        $this->assertSame(120, mb_strlen($result['values']['price']));
        $this->assertStringNotContainsString("\n", $result['values']['location']);
    }

    public function testNoticeUsesAllowlist(): void
    {
        $this->assertSame('cancelled', Validation::validate(['notice' => 'cancelled'])['values']['notice']);
        $this->assertSame('postponed', Validation::validate(['notice' => 'postponed'])['values']['notice']);
        $this->assertSame('', Validation::validate(['notice' => 'on-fire'])['values']['notice']);
    }

    public function testTourKeyMustBe16LowercaseHexCharacters(): void
    {
        $this->assertSame('0123456789ABCDEF', Validation::tour('0123456789ABCDEF'), 'the key is kept as written');
        $this->assertSame('xyz', Validation::tour('xyz'), 'the shared format allows 1 to 32 letters and digits');
        $this->assertSame('a1', Validation::tour(' a1 '));
        $this->assertSame('', Validation::tour(str_repeat('a', 33)));
        $this->assertSame('', Validation::tour('not a key!'));
        $this->assertSame('', Validation::tour(''));
    }

    public function testVenueMustExistAndReplacesFreeText(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke');

        $result = Validation::validate(['venue_id' => (string) $venue, 'location' => 'Elsewhere', 'address' => 'Street 1']);

        $this->assertSame($venue, $result['values']['venue_id']);
        $this->assertSame('', $result['values']['location']);
        $this->assertSame('', $result['values']['address']);

        $missing = Validation::validate(['venue_id' => '999999', 'location' => 'Elsewhere']);

        $this->assertSame(0, $missing['values']['venue_id']);
        $this->assertSame('Elsewhere', $missing['values']['location']);
        $this->assertCount(1, $missing['messages']);
    }

    public function testOnlyProvidedFieldsAreProcessed(): void
    {
        $result = Validation::validate(['price' => '12 €']);

        $this->assertSame(['price'], array_keys($result['values']));
    }

    public function testDirectMetaWritesAreSanitizedToo(): void
    {
        $id = $this->create_event();

        update_post_meta($id, '_dinkycal_ticket_url', 'javascript:alert(1)');
        update_post_meta($id, '_dinkycal_notice', 'bogus');
        update_post_meta($id, '_dinkycal_date_from', 'not a date');

        $this->assertSame('', get_post_meta($id, '_dinkycal_ticket_url', true));
        $this->assertSame('', get_post_meta($id, '_dinkycal_notice', true));
        $this->assertSame('', get_post_meta($id, '_dinkycal_date_from', true));
    }
}
