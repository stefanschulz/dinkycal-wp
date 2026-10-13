<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Capabilities;
use PHPUnit\Framework\TestCase;

final class CapabilitiesTest extends TestCase
{
    public function testPostTypeCapabilitiesUseThePluralBase(): void
    {
        $caps = Capabilities::for_post_type('dinkycal_events');

        $this->assertContains('edit_dinkycal_events', $caps);
        $this->assertContains('publish_dinkycal_events', $caps);
        $this->assertContains('delete_others_dinkycal_events', $caps);
        $this->assertCount(10, $caps);
    }

    public function testAllCoversEventsVenuesAndCategories(): void
    {
        $all = Capabilities::all();

        $this->assertContains('edit_dinkycal_events', $all);
        $this->assertContains('edit_dinkycal_venues', $all);
        $this->assertContains('manage_dinkycal_categories', $all);
        $this->assertSame(count($all), count(array_unique($all)), 'capability list must not contain duplicates');
    }

    public function testAuthorIsNotAManagingRole(): void
    {
        $this->assertSame(['administrator', 'editor'], Capabilities::ROLES);
    }
}
