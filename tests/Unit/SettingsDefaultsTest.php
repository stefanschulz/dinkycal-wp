<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Settings\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsDefaultsTest extends TestCase
{
    public function testDefaultsMatchTheSpecification(): void
    {
        $defaults = Settings::defaults();

        $this->assertSame('upcoming', $defaults['default_scope']);
        $this->assertSame(20, $defaults['per_page']);
        $this->assertSame('termine', $defaults['archive_slug']);
        $this->assertSame('feed.ics', $defaults['feed_slug']);
        $this->assertSame('picture', $defaults['map_mode']);
        $this->assertFalse($defaults['uninstall_delete_data']);
        $this->assertSame('none', $defaults['skin']);
        $this->assertSame('verein', $defaults['map_category_to_club']);
    }
}
