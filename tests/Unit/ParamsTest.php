<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Frontend\Params;
use PHPUnit\Framework\TestCase;

final class ParamsTest extends TestCase
{
    public function testDefaultsWhenNothingIsGiven(): void
    {
        $this->assertSame(
            ['scope' => '', 'category' => '', 'tag' => '', 'club' => false, 'search' => '', 'from' => '', 'to' => '', 'paged' => 1],
            Params::parse([])
        );
    }

    public function testValidValuesAreKept(): void
    {
        $params = Params::parse([
            'ansicht'   => 'archiv',
            'kategorie' => 'Verein',
            'verein'    => '1',
            'q'         => '  EM   Breakfast ',
            'von'       => '2026-12-01',
            'bis'       => '2026-12-31',
            'seite'     => '3',
        ]);

        $this->assertSame('past', $params['scope']);
        $this->assertSame('verein', $params['category']);
        $this->assertTrue($params['club']);
        $this->assertSame('EM Breakfast', $params['search']);
        $this->assertSame('2026-12-01', $params['from']);
        $this->assertSame('2026-12-31', $params['to']);
        $this->assertSame(3, $params['paged']);
    }

    public function testInvalidAndOversizedValuesAreIgnoredNotReported(): void
    {
        $params = Params::parse([
            'ansicht'   => 'sometime',
            'kategorie' => "bad slug'; DROP",
            'verein'    => 'yes',
            'q'         => str_repeat('x', 500),
            'von'       => '2026-02-30',
            'bis'       => 'tomorrow',
            'seite'     => '-5',
        ]);

        $this->assertSame('', $params['scope']);
        $this->assertSame('', $params['category']);
        $this->assertFalse($params['club']);
        $this->assertSame(Params::MAX_SEARCH_LENGTH, mb_strlen($params['search']));
        $this->assertSame('', $params['from']);
        $this->assertSame('', $params['to']);
        $this->assertSame(1, $params['paged']);
    }

    public function testPageNumberIsCappedAndNonNumericIgnored(): void
    {
        $this->assertSame(1, Params::parse(['seite' => '99999'])['paged'], 'more than four digits is not a page number');
        $this->assertSame(1000, Params::parse(['seite' => '5000'])['paged']);
        $this->assertSame(1, Params::parse(['seite' => 'abc'])['paged']);
        $this->assertSame(1, Params::parse(['seite' => '0'])['paged']);
    }

    public function testArraysAndTagsInValuesAreHandledSafely(): void
    {
        $params = Params::parse(['q' => '<script>alert(1)</script>Jazz', 'kategorie' => ['a'], 'seite' => ['2']]);

        $this->assertSame('alert(1)Jazz', $params['search']);
        $this->assertSame('', $params['category']);
        $this->assertSame(1, $params['paged']);
    }

    public function testTagParameter(): void
    {
        $this->assertSame('open-air', Params::parse(['schlagwort' => 'Open-Air'])['tag']);
        $this->assertSame('', Params::parse(['schlagwort' => 'a b'])['tag']);
        $this->assertSame('', Params::parse(['tag' => 'open-air'])['tag'], 'the WordPress name is left alone');
        $this->assertTrue(Params::has_filters(Params::parse(['schlagwort' => 'open-air'])));
    }

    public function testToQueryLeavesOutDefaults(): void
    {
        $parsed = Params::parse([]);

        $this->assertSame([], Params::to_query($parsed));
        $this->assertSame([], Params::to_query(array_merge($parsed, ['scope' => 'upcoming'])), 'the default scope needs no parameter');
        $this->assertSame(['ansicht' => 'archiv'], Params::to_query(array_merge($parsed, ['scope' => 'past'])));
        $this->assertSame(['ansicht' => 'kommend'], Params::to_query(array_merge($parsed, ['scope' => 'upcoming']), 'past'));

        $this->assertSame(
            ['kategorie' => 'verein', 'schlagwort' => 'open-air', 'verein' => '1', 'q' => 'jazz', 'von' => '2026-01-01', 'bis' => '2026-02-01', 'seite' => '2'],
            Params::to_query(['scope' => '', 'category' => 'verein', 'tag' => 'open-air', 'club' => true, 'search' => 'jazz', 'from' => '2026-01-01', 'to' => '2026-02-01', 'paged' => 2])
        );
    }

    public function testFilterAndNoindexDetection(): void
    {
        $none = Params::parse([]);

        $this->assertFalse(Params::has_filters($none));
        $this->assertFalse(Params::has_filters(Params::parse(['ansicht' => 'archiv', 'seite' => '2'])));
        $this->assertTrue(Params::has_filters(Params::parse(['verein' => '1'])));

        $this->assertFalse(Params::is_noindex(Params::parse(['kategorie' => 'verein', 'ansicht' => 'archiv'])));
        $this->assertTrue(Params::is_noindex(Params::parse(['q' => 'x'])));
        $this->assertTrue(Params::is_noindex(Params::parse(['von' => '2026-01-01'])));
    }
}
