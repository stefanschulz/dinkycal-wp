<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Frontend\Cards;
use PHPUnit\Framework\TestCase;

final class ShortenTest extends TestCase
{
    public function testShortTextsAreKept(): void
    {
        $this->assertSame('Meesha, Axess & Maxxess', Cards::shorten('Meesha, Axess & Maxxess', 80));
        $this->assertSame('', Cards::shorten('', 80));
    }

    public function testLongTextsAreCutAtAWordBoundaryWithAnEllipsis(): void
    {
        $text = 'Meesha, Axess & Maxxess, Lunaar, Dirk Scussel, Another Artist, Yet Another Artist, And More';

        $short = Cards::shorten($text, 40);

        $this->assertLessThanOrEqual(40, mb_strlen($short));
        $this->assertStringEndsWith('…', $short);
        $this->assertStringNotContainsString(',…', $short, 'no dangling separator before the ellipsis');
        $this->assertStringStartsWith('Meesha, Axess & Maxxess', $short);
        $this->assertSame(1, preg_match('/\w…$/u', $short), 'ends on a whole word');
    }

    public function testNeverSplitsAMultibyteCharacter(): void
    {
        $short = Cards::shorten(str_repeat('Ünïcödé€', 30), 25);

        $this->assertTrue(mb_check_encoding($short, 'UTF-8'));
        $this->assertSame(25, mb_strlen($short));
    }

    public function testTextWithoutSpacesIsCutHard(): void
    {
        $this->assertSame(str_repeat('x', 9) . '…', Cards::shorten(str_repeat('x', 50), 10));
    }
}
