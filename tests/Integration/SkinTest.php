<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\Assets;
use Dinkycal\WP\Settings\Settings;

/**
 * M8: the optional skin is loaded only when chosen, after the basic styles.
 */
final class SkinTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        update_option(Settings::OPTION, Settings::defaults());
        wp_styles()->queue = [];
    }

    public function tear_down(): void
    {
        remove_all_filters('dinkycal_skin');
        wp_styles()->queue = [];

        parent::tear_down();
    }

    public function testNoSkinByDefault(): void
    {
        Assets::enqueue();

        $this->assertTrue(wp_style_is(Assets::STYLE_HANDLE, 'enqueued'));
        $this->assertFalse(wp_style_is(Assets::SKIN_HANDLE, 'enqueued'));
    }

    public function testTheSkinFollowsTheSetting(): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['skin' => 'schallwende']));

        Assets::enqueue();

        $this->assertTrue(wp_style_is(Assets::SKIN_HANDLE, 'enqueued'));
    }

    public function testTheSkinLoadsAfterTheDetailPageStyles(): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['skin' => 'schallwende']));

        Assets::enqueue();
        Assets::enqueue_single();

        $styles = wp_styles();
        $styles->all_deps($styles->queue);

        $this->assertSame(
            [Assets::STYLE_HANDLE, Assets::SINGLE_STYLE_HANDLE, Assets::SKIN_HANDLE],
            array_values(array_filter($styles->to_do, static fn ($h) => str_starts_with((string) $h, 'dinkycal')))
        );
    }

    public function testTheFilterCanChooseTheSkin(): void
    {
        add_filter('dinkycal_skin', static fn () => 'schallwende');

        Assets::enqueue();

        $this->assertTrue(wp_style_is(Assets::SKIN_HANDLE, 'enqueued'));
    }

    public function testNoStylesAtAllWhenSwitchedOff(): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['skin' => 'schallwende']));
        add_filter('dinkycal_enqueue_styles', '__return_false');

        Assets::enqueue();

        $this->assertFalse(wp_style_is(Assets::SKIN_HANDLE, 'enqueued'));
        remove_all_filters('dinkycal_enqueue_styles');
    }

    public function testAnUnknownSkinInTheSettingsIsRefused(): void
    {
        $clean = Settings::sanitize(['skin' => '../evil']);

        $this->assertSame('none', $clean['skin']);
        $this->assertSame('schallwende', Settings::sanitize(['skin' => 'schallwende'])['skin']);
    }
}
