<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\Fields;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;

/**
 * Publishing over the REST API: without the form there is no other place that asks for date and category.
 */
final class ApiPublishTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        global $wp_rest_server;
        $wp_rest_server = null;
    }

    public function tear_down(): void
    {
        global $wp_rest_server;
        $wp_rest_server = null;

        parent::tear_down();
    }

    private function category(): int
    {
        return (int) get_terms(['taxonomy' => CategoryTaxonomy::NAME, 'hide_empty' => false, 'fields' => 'ids'])[0];
    }

    /** @param array<string, mixed> $params */
    private function send(array $params, int $id = 0, bool $editor = false): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/wp/v2/dinkycal-events' . ($id > 0 ? '/' . $id : ''));
        $request->set_body_params($params);

        if ($editor) {
            $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        }

        return rest_do_request($request);
    }

    public function testADateAndACategoryAreNeeded(): void
    {
        $response = $this->send(['title' => 'A', 'status' => 'publish']);
        $this->assertSame(400, $response->get_status());
        $this->assertSame('dinkycal_missing_date', $response->get_data()['code']);

        $response = $this->send(['title' => 'A', 'status' => 'publish', 'meta' => [Fields::key('date_from') => '2027-03-01']]);
        $this->assertSame('dinkycal_missing_category', $response->get_data()['code']);

        $response = $this->send([
            'title' => 'A', 'status' => 'publish',
            'meta' => [Fields::key('date_from') => '2027-03-01'], 'dinkycal-categories' => [$this->category()],
        ]);
        $this->assertSame(201, $response->get_status());
        $this->assertSame('publish', $response->get_data()['status']);
    }

    public function testDraftsAreSavedAndCheckedWhenPublished(): void
    {
        $draft = $this->send(['title' => 'B', 'status' => 'draft']);
        $this->assertSame(201, $draft->get_status());

        foreach (['publish', 'future', 'private'] as $status) {
            $this->assertSame(400, $this->send(['status' => $status], $draft->get_data()['id'])->get_status(), $status);
        }

        $this->assertSame('draft', get_post_status($draft->get_data()['id']));
    }

    public function testEventsAlreadyPublishedCanStillBeEdited(): void
    {
        $id = $this->create_event();

        $this->assertSame(200, $this->send(['title' => 'C', 'status' => 'publish'], $id)->get_status());
    }

    public function testTheEditorIsNotHeldBack(): void
    {
        // The block editor publishes first and sends the form (date, category) afterwards.
        $this->assertSame(201, $this->send(['title' => 'D', 'status' => 'publish'], 0, true)->get_status());
    }
}
