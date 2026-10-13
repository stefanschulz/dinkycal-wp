<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\Schema\JsonLd;
use Dinkycal\WP\Settings\Settings;

/**
 * M9: numeric admission amount and the `offers` entry of the structured data.
 */
final class OffersTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        update_option(Settings::OPTION, Settings::defaults());
    }

    public function tear_down(): void
    {
        remove_all_filters('dinkycal_currency');

        parent::tear_down();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function amounts(): array
    {
        return [
            'whole'              => ['15', '15.00'],
            'comma'              => ['15,5', '15.50'],
            'point'              => ['15.50', '15.50'],
            'euro sign'          => ['€ 15,00', '15.00'],
            'thousands'          => ['1.234,50', '1234.50'],
            'free'               => ['0', '0.00'],
            'empty'              => ['', ''],
            'text'               => ['15 VVK', ''],
            'two prices'         => ['15 / 18', ''],
            'negative'           => ['-5', ''],
            'too large'          => ['1000000', ''],
            'three decimals'     => ['1.234', ''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('amounts')]
    public function testAmountsAreNormalised(string $input, string $expected): void
    {
        $this->assertSame($expected, Validation::amount($input));
    }

    public function testAnInvalidAmountIsRemovedWithAWarning(): void
    {
        $result = Validation::validate(['date_from' => '2027-01-15', 'price_amount' => 'free of charge']);

        $this->assertSame('', $result['values']['price_amount']);
        $this->assertStringContainsString('not a number', $result['messages'][0]['text']);
    }

    public function testTheAmountIsStoredAndRead(): void
    {
        $id = $this->create_event(['price_amount' => '15,5']);

        $this->assertSame('15.50', EventMeta::get($id)['price_amount']);
    }

    public function testNoOffersWithoutAnAmount(): void
    {
        $id = $this->create_event(['price' => '€ 15 VVK']);

        $this->assertArrayNotHasKey('offers', JsonLd::build(get_post($id)));
    }

    public function testOffersFromTheAmount(): void
    {
        $id   = $this->create_event(['price_amount' => '15', 'ticket_url' => 'https://example.org/tickets']);
        $data = JsonLd::build(get_post($id));

        $this->assertSame(
            [
                '@type'         => 'Offer',
                'price'         => '15.00',
                'priceCurrency' => 'EUR',
                'url'           => 'https://example.org/tickets',
                'availability'  => 'https://schema.org/InStock',
            ],
            $data['offers']
        );
    }

    public function testFreeAdmissionIsAnOfferOfZero(): void
    {
        $id = $this->create_event(['price_amount' => '0']);

        $this->assertSame('0.00', JsonLd::build(get_post($id))['offers']['price']);
    }

    public function testTheOfferPointsToTheEventPageWithoutATicketLinkOrWithAMailAddress(): void
    {
        $plain = $this->create_event(['price_amount' => '10']);
        $mail  = $this->create_event(['price_amount' => '10', 'ticket_url' => 'mailto:tickets@example.org']);

        $this->assertSame(get_permalink($plain), JsonLd::build(get_post($plain))['offers']['url']);
        $this->assertSame(get_permalink($mail), JsonLd::build(get_post($mail))['offers']['url'], 'an offer URL must be a web page');
    }

    public function testAvailabilityFollowsTheNotice(): void
    {
        $sold      = $this->create_event(['price_amount' => '10', 'notice' => 'soldout']);
        $cancelled = $this->create_event(['price_amount' => '10', 'notice' => 'cancelled']);

        $this->assertSame('https://schema.org/SoldOut', JsonLd::build(get_post($sold))['offers']['availability']);
        $this->assertSame('https://schema.org/Discontinued', JsonLd::build(get_post($cancelled))['offers']['availability']);
    }

    public function testTheCurrencyCanBeChanged(): void
    {
        add_filter('dinkycal_currency', static fn () => 'CHF');

        $id = $this->create_event(['price_amount' => '20']);

        $this->assertSame('CHF', JsonLd::build(get_post($id))['offers']['priceCurrency']);
    }

    public function testTheAmountTravelsInTheExtensionOfTheExchangeFile(): void
    {
        $this->create_event(['price_amount' => '12.5'], ['post_title' => 'With amount']);
        $this->create_event([], ['post_title' => 'Without amount']);

        $document = (new \Dinkycal\WP\Transfer\Exporter())->build_data();
        $rows     = array_column($document['events'], null, 'title');

        $this->assertSame('12.50', $rows['With amount']['ext']['price_amount']);
        $this->assertArrayNotHasKey('price_amount', $rows['Without amount']['ext']);
    }

    public function testImportRestoresTheAmount(): void
    {
        $document = $this->export_document([$this->export_event(1, ['title' => 'Priced', 'ext' => ['price_amount' => '9,90']])]);

        $this->import_document($document);

        $ids = $this->all_event_ids();
        $this->assertSame('9.90', EventMeta::get($ids[0])['price_amount']);
    }
}
