<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\Notices;
use Dinkycal\WP\Admin\VenuePicker;
use Dinkycal\WP\Venues\VenueRepository;

/**
 * AJAX endpoints of the venue picker and the notice hand-over for the block editor.
 */
final class VenueAjaxTest extends WP_Ajax_UnitTestCase
{
    public function expectDeprecated(): void
    {
    }

    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();

        \Dinkycal\WP\Activator::activate();
    }

    public function set_up(): void
    {
        parent::set_up();

        \Dinkycal\WP\Plugin::register_content_types();
        (new \Dinkycal\WP\Meta\EventMeta())->register();
        (new VenuePicker())->register();
        (new Notices())->register();

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
    }

    /**
     * @return array<string, mixed>
     */
    private function call(string $action): array
    {
        try {
            $this->_handleAjax($action);
        } catch (WPAjaxDieContinueException $e) {
            // expected: wp_send_json_* ends the request
        } catch (WPAjaxDieStopException $e) {
            return ['stopped' => $e->getMessage()];
        }

        $decoded = json_decode($this->_last_response, true);
        $this->_last_response = '';

        return is_array($decoded) ? $decoded : [];
    }

    public function testSearchReturnsMatchesForEditors(): void
    {
        self::factory()->post->create(['post_type' => 'dinkycal_venue', 'post_title' => 'Immanuelskirche', 'post_status' => 'publish']);
        self::factory()->post->create(['post_type' => 'dinkycal_venue', 'post_title' => 'Toskana-Therme', 'post_status' => 'publish']);

        $_GET['nonce'] = wp_create_nonce(VenuePicker::NONCE_ACTION);
        $_REQUEST['nonce'] = $_GET['nonce'];
        $_GET['term']  = 'kirche';

        $response = $this->call('dinkycal_venue_search');

        $this->assertTrue($response['success']);
        $this->assertSame(['Immanuelskirche'], array_column($response['data'], 'title'));
    }

    public function testSearchNeedsAValidNonce(): void
    {
        $_GET['nonce']     = 'bogus';
        $_REQUEST['nonce'] = 'bogus';

        $this->assertArrayHasKey('stopped', $this->call('dinkycal_venue_search'));
    }

    public function testSearchIsDeniedForSubscribers(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        $_GET['nonce']     = wp_create_nonce(VenuePicker::NONCE_ACTION);
        $_REQUEST['nonce'] = $_GET['nonce'];

        $response = $this->call('dinkycal_venue_search');

        $this->assertFalse($response['success']);
    }

    public function testAdoptCreatesThenReuses(): void
    {
        $_POST['nonce']     = wp_create_nonce(VenuePicker::NONCE_ACTION);
        $_REQUEST['nonce']  = $_POST['nonce'];
        $_POST['name']      = 'Kunstraum Erlensee';
        $_POST['address']   = 'Friedrich-Ebert-Straße 16, Erlensee';

        $first = $this->call('dinkycal_venue_adopt');

        $this->assertTrue($first['success']);
        $this->assertFalse($first['data']['reused']);
        $this->assertSame('Kunstraum Erlensee – Friedrich-Ebert-Straße 16, Erlensee', $first['data']['label']);

        $second = $this->call('dinkycal_venue_adopt');

        $this->assertTrue($second['data']['reused']);
        $this->assertSame($first['data']['id'], $second['data']['id']);
        $this->assertCount(1, VenueRepository::all());
    }

    public function testAdoptWithoutNameIsRejected(): void
    {
        $_POST['nonce']    = wp_create_nonce(VenuePicker::NONCE_ACTION);
        $_REQUEST['nonce'] = $_POST['nonce'];
        $_POST['name']     = '   ';

        $response = $this->call('dinkycal_venue_adopt');

        $this->assertFalse($response['success']);
        $this->assertSame([], VenueRepository::all());
    }

    public function testAdoptIsDeniedWithoutPermission(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'author']));

        $_POST['nonce']    = wp_create_nonce(VenuePicker::NONCE_ACTION);
        $_REQUEST['nonce'] = $_POST['nonce'];
        $_POST['name']     = 'Nope';

        $this->assertFalse($this->call('dinkycal_venue_adopt')['success']);
        $this->assertSame([], VenueRepository::all());
    }

    public function testPendingNoticesAreHandedOverOnce(): void
    {
        Notices::add('warning', 'Possible duplicate');

        $_GET['nonce']     = wp_create_nonce(Notices::AJAX_NONCE);
        $_REQUEST['nonce'] = $_GET['nonce'];

        $first = $this->call('dinkycal_pending_notices');

        $this->assertSame([['level' => 'warning', 'text' => 'Possible duplicate']], $first['data']);

        $second = $this->call('dinkycal_pending_notices');

        $this->assertSame([], $second['data']);
    }
}
