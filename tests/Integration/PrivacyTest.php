<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\Privacy;

/**
 * M8: suggested privacy policy text.
 */
final class PrivacyTest extends IntegrationTestCase
{
    public function testTheTextAnswersTheDataProtectionQuestions(): void
    {
        $text = Privacy::text();

        $this->assertStringContainsString('cookies', $text);
        $this->assertStringContainsString('third parties', $text);
        $this->assertStringContainsString('IP address', $text);
    }

    public function testTheTextIsOfferedToTheWordPressGuide(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';

        set_current_screen('dashboard'); // policy text is accepted in the admin only
        // WordPress accepts policy text only while `admin_init` runs.
        (new Privacy())->register();
        do_action('admin_init');

        $content = WP_Privacy_Policy_Content::get_suggested_policy_text();
        $found   = array_filter($content, static fn ($item) => 'DinkyCal WP' === ($item['plugin_name'] ?? ''));

        $this->assertNotEmpty($found);
    }
}
