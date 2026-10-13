<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Feeds\IcalWriter;
use PHPUnit\Framework\TestCase;

/**
 * Reference cases of DinkyCal's IcalExporter plus the feed header of the specification (05).
 */
final class IcalWriterTest extends TestCase
{
    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function event(array $override = []): array
    {
        return array_merge([
            'uid'       => 'dinkycal-12@example.org',
            'modified'  => '20261001T120000Z',
            'created'   => '20260901T080000Z',
            'date_from' => '2026-12-05',
            'date_to'   => '2026-12-05',
            'time_from' => '19:30',
            'time_to'   => '',
            'summary'   => 'Concert',
            'location'  => '',
            'description' => '',
            'url'       => 'https://example.org/termine/concert/',
            'categories' => '',
            'cancelled' => false,
        ], $override);
    }

    /** @return list<string> */
    private static function lines(array $override = []): array
    {
        return IcalWriter::event(self::event($override));
    }

    public function testCalendarHeaderAndFooter(): void
    {
        $text  = IcalWriter::calendar([self::event()], 'schallwende – Events', '1.2.3', 'de');
        $lines = explode("\r\n", $text);

        $this->assertSame('BEGIN:VCALENDAR', $lines[0]);
        $this->assertContains('VERSION:2.0', $lines);
        $this->assertContains('PRODID:-//dinkycal-wp//1.2.3//DE', $lines);
        $this->assertContains('CALSCALE:GREGORIAN', $lines);
        $this->assertContains('METHOD:PUBLISH', $lines);
        $this->assertContains('X-WR-CALNAME:schallwende – Events', $lines);
        $this->assertContains('REFRESH-INTERVAL;VALUE=DURATION:PT6H', $lines);
        $this->assertContains('X-PUBLISHED-TTL:PT6H', $lines);
        $this->assertSame('END:VCALENDAR', $lines[count($lines) - 2]);
        $this->assertSame('', $lines[count($lines) - 1], 'ends with CRLF');
    }

    public function testEveryLineEndsWithCrlfAndNoBareLineFeedExists(): void
    {
        $text = IcalWriter::calendar([self::event(['description' => "Line one\nLine two"])], 'Cal', '1');

        $this->assertSame(0, preg_match('/(?<!\r)\n/', $text), 'no bare LF');
        $this->assertStringEndsWith("\r\n", $text);
    }

    public function testTimedEventUsesFloatingTimes(): void
    {
        $lines = self::lines(['time_from' => '19:30', 'time_to' => '22:00']);

        $this->assertContains('DTSTART:20261205T193000', $lines);
        $this->assertContains('DTEND:20261205T220000', $lines);
        $this->assertSame(0, count(preg_grep('/^DT(START|END).*(Z|TZID)/', $lines)), 'no UTC marker and no time zone');
    }

    public function testAllDayEventEndsOnTheFollowingDay(): void
    {
        $lines = self::lines(['time_from' => '', 'date_to' => '2026-12-05']);

        $this->assertContains('DTSTART;VALUE=DATE:20261205', $lines);
        $this->assertContains('DTEND;VALUE=DATE:20261206', $lines);
    }

    public function testMultiDayAllDayEvent(): void
    {
        $lines = self::lines(['time_from' => '', 'date_from' => '2026-12-30', 'date_to' => '2027-01-02']);

        $this->assertContains('DTSTART;VALUE=DATE:20261230', $lines);
        $this->assertContains('DTEND;VALUE=DATE:20270103', $lines, 'also across the new year');
    }

    public function testMultiDayTimedEventWithoutEndTimeRunsThroughTheLastDay(): void
    {
        $lines = self::lines(['date_to' => '2026-12-07', 'time_from' => '18:00', 'time_to' => '']);

        $this->assertContains('DTEND:20261207T235959', $lines);
    }

    public function testMultiDayEventWithEndTime(): void
    {
        $lines = self::lines(['date_to' => '2026-12-07', 'time_from' => '18:00', 'time_to' => '02:00']);

        $this->assertContains('DTEND:20261207T020000', $lines, 'on a later day an earlier clock time is fine');
    }

    public function testSameDayEndNotAfterStartHasNoEnd(): void
    {
        $this->assertCount(0, preg_grep('/^DTEND/', self::lines(['time_from' => '22:00', 'time_to' => '02:00'])));
        $this->assertCount(0, preg_grep('/^DTEND/', self::lines(['time_from' => '22:00', 'time_to' => '22:00'])));
        $this->assertCount(0, preg_grep('/^DTEND/', self::lines(['time_from' => '22:00', 'time_to' => ''])));
    }

    public function testEventPastMidnightKeepsItsEnd(): void
    {
        $lines = self::lines(['date_to' => '2026-12-06', 'time_from' => '22:00', 'time_to' => '03:00']);

        $this->assertContains('DTSTART:20261205T220000', $lines);
        $this->assertContains('DTEND:20261206T030000', $lines);
    }

    public function testStatusCancelledOtherwiseConfirmed(): void
    {
        $this->assertContains('STATUS:CANCELLED', self::lines(['cancelled' => true]));
        $this->assertContains('STATUS:CONFIRMED', self::lines(['cancelled' => false]));
    }

    public function testStampsAndStableUid(): void
    {
        $lines = self::lines();

        $this->assertContains('UID:dinkycal-12@example.org', $lines);
        $this->assertContains('DTSTAMP:20261001T120000Z', $lines);
        $this->assertContains('LAST-MODIFIED:20261001T120000Z', $lines);
        $this->assertContains('CREATED:20260901T080000Z', $lines);
        $this->assertContains('URL:https://example.org/termine/concert/', $lines);
    }

    public function testOptionalPropertiesAreOmittedWhenEmpty(): void
    {
        $lines = self::lines(['created' => '']);

        foreach (['CREATED', 'LOCATION', 'DESCRIPTION', 'CATEGORIES'] as $property) {
            $this->assertCount(0, preg_grep('/^' . $property . ':/', $lines), $property);
        }
    }

    public function testTextEscapingFollowsRfc5545(): void
    {
        $this->assertSame('a\\\\b\\;c\\,d\\ne', IcalWriter::text("a\\b;c,d\ne"));
        $this->assertSame('x\\ny', IcalWriter::text("x\r\ny"));
        $this->assertSame('x\\ny', IcalWriter::text("x\ry"));

        $lines = self::lines(['summary' => 'A, B; C', 'location' => 'Hall, Street 1', 'categories' => 'Music']);

        $this->assertContains('SUMMARY:A\\, B\\; C', $lines);
        $this->assertContains('LOCATION:Hall\\, Street 1', $lines);
    }

    public function testInvalidUtf8IsScrubbed(): void
    {
        $this->assertSame(true, mb_check_encoding(IcalWriter::text("bad \xC3\x28 bytes"), 'UTF-8'));
    }

    public function testShortLinesAreNotFolded(): void
    {
        $line = str_repeat('a', 75);

        $this->assertSame($line, IcalWriter::fold($line));
    }

    public function testLongLinesFoldAt75OctetsWithLeadingSpace(): void
    {
        $line   = 'DESCRIPTION:' . str_repeat('x', 200);
        $folded = IcalWriter::fold($line);

        foreach (explode("\r\n", $folded) as $i => $part) {
            $this->assertLessThanOrEqual(75, strlen($part), 'line ' . $i);

            if ($i > 0) {
                $this->assertStringStartsWith(' ', $part);
            }
        }

        $this->assertSame($line, str_replace("\r\n ", '', $folded), 'unfolding restores the line');
    }

    public function testFoldingNeverSplitsAMultibyteCharacter(): void
    {
        // Umlauts and an emoji around every possible boundary.
        for ($offset = 60; $offset < 80; $offset++) {
            $line   = 'SUMMARY:' . str_repeat('a', $offset - 8) . 'äöü€😀' . str_repeat('ß', 30);
            $folded = IcalWriter::fold($line);

            foreach (explode("\r\n", $folded) as $part) {
                $this->assertTrue(mb_check_encoding($part, 'UTF-8'), 'offset ' . $offset);
                $this->assertLessThanOrEqual(75, strlen($part), 'offset ' . $offset);
            }

            $this->assertSame($line, str_replace("\r\n ", '', $folded));
        }
    }

    public function testHtmlToText(): void
    {
        $html = '<p>First &amp; second</p><p>Line<br>break</p><ul><li>One</li><li>Two</li></ul>';

        $this->assertSame("First & second\n\nLine\nbreak\n\n- One\n\n- Two", IcalWriter::html_to_text($html));
        $this->assertSame('', IcalWriter::html_to_text('  '));
        $this->assertSame('x y', IcalWriter::html_to_text("x\u{00A0}  y"));
    }

    public function testRangeForClientsThatBuildTheEntryThemselves(): void
    {
        $timed = IcalWriter::range(self::event(['time_from' => '19:30', 'time_to' => '22:00']));
        $this->assertSame(['start' => '20261205T193000', 'end' => '20261205T220000', 'all_day' => false], $timed);

        $open = IcalWriter::range(self::event(['time_from' => '19:30']));
        $this->assertSame('', $open['end']);

        $allDay = IcalWriter::range(self::event(['time_from' => '']));
        $this->assertSame(['start' => '20261205', 'end' => '20261206', 'all_day' => true], $allDay);

        $multi = IcalWriter::range(self::event(['date_to' => '2026-12-07', 'time_from' => '18:00']));
        $this->assertSame('20261207T235959', $multi['end']);
    }

    public function testLeapDayAndMonthEnd(): void
    {
        $this->assertContains('DTEND;VALUE=DATE:20240301', self::lines(['time_from' => '', 'date_from' => '2024-02-29', 'date_to' => '2024-02-29']));
        $this->assertContains('DTEND;VALUE=DATE:20261201', self::lines(['time_from' => '', 'date_from' => '2026-11-30', 'date_to' => '2026-11-30']));
    }
}
