<?php
declare(strict_types=1);

use Dinkycal\WP\Updater;

/**
 * The update check against the version file on the-loom.de (the request is answered here).
 */
final class UpdaterTest extends IntegrationTestCase
{
    public function tear_down(): void
    {
        remove_all_filters('pre_http_request');

        parent::tear_down();
    }

    /**
     * @param array<string, string> $change
     */
    private function answer(array $change = [], int $code = 200): void
    {
        $body = $change + [
            'version' => '9.0.0', 'url' => 'https://www.the-loom.de/', 'package' => 'https://www.the-loom.de/extensions/dinkycal-wp/dinkycal-wp-9.0.0.zip',
            'requires' => '7.0', 'requires_php' => '8.2', 'tested' => '7.1', 'changelog' => '<p>New.</p><script>x()</script>',
        ];

        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', function ($pre, array $args, string $url) use ($body, $code): array {
            $this->assertSame(Updater::VERSION_FILE, $url);
            $this->assertSame('DinkyCal WP', $args['user-agent'], 'the address of the site is not sent');

            return ['response' => ['code' => $code], 'body' => (string) wp_json_encode($body), 'headers' => [], 'cookies' => []];
        }, 10, 3);
    }

    public function testTheHeaderNamesTheHostThatIsAsked(): void
    {
        $uri = get_file_data(DINKYCAL_FILE, ['uri' => 'Update URI'])['uri'];

        $this->assertSame(Updater::HOST, wp_parse_url($uri, PHP_URL_HOST));
        $this->assertStringStartsWith($uri, Updater::VERSION_FILE);
    }

    public function testOnlyThisPluginIsAnswered(): void
    {
        $this->answer();

        $this->assertFalse(Updater::check(false, [], 'other/other.php'));

        $update = Updater::check(false, [], plugin_basename(DINKYCAL_FILE));

        $this->assertSame('9.0.0', $update['version']);
        $this->assertSame('dinkycal-wp', $update['slug']);
    }

    public function testAForeignPackageOrAFailedRequestChangesNothing(): void
    {
        $file = plugin_basename(DINKYCAL_FILE);

        $this->answer(['package' => 'https://example.org/dinkycal-wp.zip']);
        $this->assertFalse(Updater::check(false, [], $file));

        $this->answer([], 404);
        $this->assertFalse(Updater::check(false, [], $file));
    }

    public function testTheDetailsShowTheChangesWithoutScripts(): void
    {
        $this->answer();

        $info = Updater::details(false, 'plugin_information', (object) ['slug' => 'dinkycal-wp']);

        $this->assertSame('<p>New.</p>', $info->sections['changelog']);
        $this->assertFalse(Updater::details(false, 'plugin_information', (object) ['slug' => 'other']));
    }
}
