<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Meta\Validation;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;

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

        return $id;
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
}
