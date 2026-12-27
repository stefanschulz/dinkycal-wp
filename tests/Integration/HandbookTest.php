<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\Handbook;
use Dinkycal\WP\Support\MiniMarkdown;

/**
 * M9: the handbook page and its small Markdown converter.
 */
final class HandbookTest extends IntegrationTestCase
{
    public function testBlocksOfTheSubsetAreConverted(): void
    {
        $html = MiniMarkdown::to_html("# Title\n\nA **bold** and *slanted* word with `code`.\n\n## Part\n\n1. One\n2. Two\n\n- A\n- B\n");

        $this->assertStringContainsString('<h2>Title</h2>', $html, 'the page title is h2 inside the admin');
        $this->assertStringContainsString('<h3>Part</h3>', $html);
        $this->assertStringContainsString('<p>A <strong>bold</strong> and <em>slanted</em> word with <code>code</code>.</p>', $html);
        $this->assertStringContainsString('<ol><li>One</li><li>Two</li></ol>', $html);
        $this->assertStringContainsString('<ul><li>A</li><li>B</li></ul>', $html);
    }

    public function testTablesGetHeaderCells(): void
    {
        $html = MiniMarkdown::to_html("| Name | What |\n|---|---|\n| a | b |\n| c | d |\n");

        $this->assertStringContainsString('<th scope="col">Name</th>', $html);
        $this->assertSame(2, substr_count($html, '<tr><td>'));
        $this->assertStringNotContainsString('---', $html);
    }

    public function testCodeBlocksAreEscapedAndLeftAlone(): void
    {
        $html = MiniMarkdown::to_html("```bash\nwp dinkycal export <file> **x**\n```\n");

        $this->assertStringContainsString('<pre><code>wp dinkycal export &lt;file&gt; **x**</code></pre>', $html);
    }

    public function testHtmlIsEscapedAndUnsafeLinksAreDropped(): void
    {
        $html = MiniMarkdown::to_html("<script>alert(1)</script> [bad](javascript:alert(1)) [ok](https://example.org/a) [rel](THEME.md)\n");

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('<a href="https://example.org/a">ok</a>', $html);
        $this->assertStringNotContainsString('href="THEME.md"', $html, 'relative file links make no sense inside the admin');
    }

    public function testGermanUsersReadTheGermanHandbookAndOthersTheEnglishOne(): void
    {
        $german = static fn () => 'de_DE';
        add_filter('locale', $german);
        $source = Handbook::source();
        remove_filter('locale', $german);

        $this->assertMatchesRegularExpression('/(redaktion|USER_GUIDE)\.md$/', $source);
        $this->assertMatchesRegularExpression('/(editors|USER_GUIDE\.en)\.md$/', Handbook::source());
    }

    public function testTheRealHandbookConverts(): void
    {
        $source = Handbook::source();
        $this->assertNotSame('', $source, 'the handbook is found next to the plugin');

        $html = MiniMarkdown::to_html((string) file_get_contents($source));

        $this->assertStringContainsString('<h2>DinkyCal WP', $html);
        $this->assertStringContainsString('<table', $html);
        $this->assertStringNotContainsString('**', $html, 'no Markdown markers are left over');
    }

    public function testThePageIsForEditorsAndRendersTheHandbook(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        ob_start();
        (new Handbook())->render();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('dinkycal-handbook', $html);
        $this->assertStringContainsString('Add an event', $html);
    }

    public function testNoAccessWithoutTheCapability(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        $this->expectException(WPDieException::class);
        ob_start();

        try {
            (new Handbook())->render();
        } finally {
            ob_end_clean();
        }
    }
}
