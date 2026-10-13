<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Time;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeValidationTest extends TestCase
{
    #[DataProvider('dates')]
    public function testIsValidDate(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, Time::is_valid_date($value));
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function dates(): array
    {
        return [
            'regular date'      => ['2026-12-05', true],
            'leap day'          => ['2028-02-29', true],
            'no leap day'       => ['2027-02-29', false],
            'impossible month'  => ['2026-13-01', false],
            'wrong format'      => ['05.12.2026', false],
            'with time'         => ['2026-12-05 10:00', false],
            'empty'             => ['', false],
            'not a string'      => [20261205, false],
        ];
    }
}
