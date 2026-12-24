<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Tags;

/**
 * Shared base for the Integration suite.
 *
 * WP_UnitTestCase::set_up() unconditionally calls expectDeprecated(), whose
 * PHPUnit-11-and-up fallback path calls the removed
 * \PHPUnit\Util\Test::parseTestMethodAnnotations() - a real gap in WP core's
 * own test-case class, not something yoast/phpunit-polyfills covers. None
 * of these tests use the old @expectedDeprecated docblock annotation, so
 * overriding it to a no-op is a safe, narrowly-scoped workaround rather
 * than patching WP core files.
 */
abstract class IntegrationTestCase extends WP_UnitTestCase
{
    public function expectDeprecated(): void
    {
    }

    /**
     * WP_UnitTestCase deletes all terms after each test class, so the default categories the plugin
     * seeds on activation are re-created before every class (committed, then removed again afterwards).
     */
    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();

        \Dinkycal\WP\Activator::activate();
    }

    public function set_up(): void
    {
        parent::set_up();

        // Styles enqueued by earlier tests would otherwise still count as enqueued (also as dependencies).
        wp_styles()->queue = [];

        // WP_UnitTestCase unregisters custom post types and registered meta after every test; the plugin
        // only registers them once on `init`, so register them again for each test.
        \Dinkycal\WP\Plugin::register_content_types();
        (new \Dinkycal\WP\Meta\EventMeta())->register();
    }

    /**
     * Create an event with validated meta (as if saved through the form).
     *
     * @param array<string, mixed> $fields Event fields (see Validation::validate()).
     * @param array<string, mixed> $post   Extra wp_insert_post() arguments.
     */
    protected function create_event(array $fields = [], array $post = []): int
    {
        $defaults = ['date_from' => '2027-01-15'];
        // `club_event` and `tags` are not event meta any more (the club flag is a tag); keep the tests short.
        $club = !empty($fields['club_event']);
        $tags = $fields['tags'] ?? [];
        unset($fields['club_event'], $fields['tags']);
        $result   = Validation::validate(array_merge($defaults, $fields));

        $id = wp_insert_post(
            wp_slash(array_merge(
                [
                    'post_type'   => EventPostType::NAME,
                    'post_status' => 'publish',
                    'post_title'  => 'Event ' . wp_generate_password(6, false),
                ],
                $post
            ))
        );

        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);

        EventMeta::save($id, $result['values']);

        if ([] !== $tags) {
            wp_set_object_terms($id, $tags, TagTaxonomy::NAME);
        }

        if ($club) {
            Tags::set_club($id, true);
        }

        return $id;
    }

    /** Give an event one of the default categories (required for publishing in the admin). */
    protected function categorise(int $event_id, string $slug = 'konzerte'): int
    {
        wp_set_object_terms($event_id, [$slug], \Dinkycal\WP\PostTypes\CategoryTaxonomy::NAME);

        return $event_id;
    }

    protected function create_venue(string $title, string $address = ''): int
    {
        $id = wp_insert_post(['post_type' => VenuePostType::NAME, 'post_status' => 'publish', 'post_title' => $title]);

        $this->assertIsInt($id);

        if ('' !== $address) {
            update_post_meta($id, '_dinkycal_address', $address);
        }

        return $id;
    }

    /**
     * Run the event list query for a scope and return the titles in order.
     *
     * @param array<string, mixed> $params
     * @return string[]
     */
    protected function titles(array $params): array
    {
        $args                   = \Dinkycal\WP\Query\EventQuery::args($params);
        $args['posts_per_page'] = 100;

        return array_map(static fn ($post) => $post->post_title, (new WP_Query($args))->posts);
    }

    protected function set_today(string $date): void
    {
        remove_all_filters('dinkycal_today');
        add_filter('dinkycal_today', static fn () => $date);
    }

    /** @var string[] */
    private array $tmp_files = [];

    public function tear_down(): void
    {
        foreach ($this->tmp_files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->tmp_files = [];

        parent::tear_down();
    }

    /**
     * Write a temporary file that is removed after the test.
     */
    protected function write_tmp(string $content, string $extension = 'json'): string
    {
        $path = sys_get_temp_dir() . '/dinkycal-test-' . wp_generate_password(10, false) . '.' . $extension;

        file_put_contents($path, $content);
        $this->tmp_files[] = $path;

        return $path;
    }

    /**
     * An export document with the given sections.
     *
     * @param array<string, mixed> $extra Extra top-level keys (e.g. media).
     * @return array<string, mixed>
     */
    protected function export_document(array $events = [], array $venues = [], array $categories = [], array $extra = []): array
    {
        return array_merge([
            'format'            => 'dinkycal-export',
            'format_version'    => 1,
            'component_version' => '1.5.0',
            'exported_at'       => '2026-10-13T00:00:00Z',
            'categories'        => $categories,
            'venues'            => $venues,
            'events'            => $events,
        ], $extra);
    }

    /**
     * An event record as DinkyCal writes it.
     *
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    protected function export_event(int $id, array $override = []): array
    {
        return array_merge([
            'id' => $id, 'title' => 'Event ' . $id, 'alias' => '', 'category_id' => null, 'venue_id' => null,
            'date_from' => '2026-12-05', 'date_to' => '2026-12-05', 'time_from' => null, 'time_to' => null,
            'description' => '', 'image' => '', 'location' => '', 'address' => '', 'link' => '',
            'notice' => '', 'notice_text' => '', 'tour' => '', 'published' => 1, 'ordering' => 0,
            'created' => null, 'modified' => null,
        ], $override);
    }

    /**
     * Import a document (as a file, like the real thing).
     *
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    protected function import_document(array $document, bool $dry_run = false): array
    {
        $json = wp_json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->assertIsString($json);

        return \Dinkycal\WP\Transfer\Service::import($this->write_tmp($json), $dry_run);
    }

    /**
     * @return int[] IDs of all events in any status
     */
    protected function all_event_ids(): array
    {
        return array_map(static fn ($post) => $post->ID, \Dinkycal\WP\Transfer\Posts::all(EventPostType::NAME));
    }
}
