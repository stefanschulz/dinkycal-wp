<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\Assets;
use Dinkycal\WP\Frontend\SingleRenderer;
use Dinkycal\WP\Settings\Settings;

/**
 * M9: the map that is loaded only after a click.
 */
final class ClickMapTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        wp_styles()->queue  = [];
        wp_scripts()->queue = [];
    }

    private function event_with_venue(): int
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum');

        return $this->create_event(['venue_id' => (string) $venue]);
    }

    private function mode(string $mode): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['map_mode' => $mode]));
    }

    public function testDefaultStaysAPlainLink(): void
    {
        $this->mode('link');

        $html = SingleRenderer::render(get_post($this->event_with_venue()));

        $this->assertStringContainsString('openstreetmap.org/search', $html);
        $this->assertStringNotContainsString('data-dinkycal-map', $html);
        $this->assertFalse(wp_script_is(Assets::MAP_HANDLE, 'enqueued'));
    }

    public function testClickModeShowsAPlaceholderWithTheNoticeAndLoadsNothing(): void
    {
        $this->mode('click');

        $html = SingleRenderer::render(get_post($this->event_with_venue()));

        $this->assertStringContainsString('data-dinkycal-map', $html);
        $this->assertStringContainsString('data-dinkycal-map-load', $html);
        $this->assertStringContainsString('only when you click the button', $html);
        $this->assertStringContainsString('Josephinenstraße 65, 44807 Bochum', $html, 'the address is the search text');

        // No request to another host while the page loads: the only outside address sits in the no-JavaScript fallback.
        $without_fallback = (string) preg_replace('#<noscript>.*?</noscript>#s', '', $html);
        $this->assertDoesNotMatchRegularExpression('#https?://(?!(?:[a-z0-9-]+\.)?example\.org|' . preg_quote((string) wp_parse_url(home_url(), PHP_URL_HOST), '#') . ')#i', $without_fallback);

        // The visible fallback of the plain link is not printed twice.
        $this->assertSame(1, substr_count($html, 'openstreetmap.org/search'));
    }

    public function testTheScriptComesWithTheDetailPageInClickModeOnly(): void
    {
        $this->mode('click');
        SingleRenderer::render(get_post($this->event_with_venue()));

        $this->assertTrue(wp_script_is(Assets::MAP_HANDLE, 'enqueued'));
    }

    public function testNoMapWithoutAVenue(): void
    {
        $this->mode('click');

        $html = SingleRenderer::render(get_post($this->create_event()));

        $this->assertStringNotContainsString('data-dinkycal-map', $html);
    }

    public function testLeafletIsShippedWithThePlugin(): void
    {
        $this->assertFileExists(DINKYCAL_DIR . 'assets/vendor/leaflet/leaflet.js');
        $this->assertFileExists(DINKYCAL_DIR . 'assets/vendor/leaflet/leaflet.css');
        $this->assertFileExists(DINKYCAL_DIR . 'assets/vendor/leaflet/LICENSE.txt');
        $this->assertFileExists(DINKYCAL_DIR . 'assets/js/map.js');
    }

    public function testTheSettingAcceptsClickAndNothingElse(): void
    {
        $this->assertSame('click', Settings::sanitize(['map_mode' => 'click'])['map_mode']);
        $this->assertSame('link', Settings::sanitize(['map_mode' => 'satellite'])['map_mode']);
    }
}
