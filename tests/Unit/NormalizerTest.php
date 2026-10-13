<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Venues\Normalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NormalizerTest extends TestCase
{
    #[DataProvider('names')]
    public function testName(string $input, string $expected): void
    {
        $this->assertSame($expected, Normalizer::name($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'case and spaces'           => ['  Gasthaus   GOEKE ', 'gasthaus goeke'],
            'country code removed'      => ['De Stoelendans (NL)', 'de stoelendans'],
            'three-letter code'         => ['Lea Hall Pavilion (GBR)', 'lea hall pavilion'],
            'inner brackets are kept'   => ['Halle (Nord) Eingang', 'halle (nord) eingang'],
            'umlauts'                   => ['Café ÄÖÜ', 'café äöü'],
            'empty'                     => ['', ''],
        ];
    }

    #[DataProvider('addresses')]
    public function testAddress(string $input, string $expected): void
    {
        $this->assertSame($expected, Normalizer::address($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function addresses(): array
    {
        return [
            'punctuation and case' => ['Josephinenstraße 65, 44807 Bochum-Grumme', 'josephinenstraße 65 44807 bochum-grumme'],
            'extra spaces'         => ["Am  Klostergang,\n27404 Zeven", 'am klostergang 27404 zeven'],
            'empty'                => ['', ''],
        ];
    }

    public function testSameVenueNeedsSameNameAndSameAddress(): void
    {
        $this->assertTrue(Normalizer::same_venue('Goeke', 'Josephinenstraße 65, Bochum', 'GOEKE (DE)', 'josephinenstraße 65 bochum'));
        $this->assertFalse(Normalizer::same_venue('Goeke', 'Street 1', 'Goeke', 'Street 2'));
        $this->assertFalse(Normalizer::same_venue('Goeke', 'Street 1', 'Other', 'Street 1'));
    }
}
