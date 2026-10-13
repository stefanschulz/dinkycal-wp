<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\VenueList;
use Dinkycal\WP\Admin\VenueMetabox;
use Dinkycal\WP\Admin\VenuePicker;
use Dinkycal\WP\Admin\VenueTrash;
use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\Venues\VenueRepository;

/**
 * M2: venues - address, duplicates, reuse, usage, trash protection.
 */
final class VenueTest extends IntegrationTestCase
{
    private int $editor;

    public function set_up(): void
    {
        parent::set_up();

        (new VenueTrash())->register();
        (new VenueMetabox())->register();

        $this->editor = self::factory()->user->create(['role' => 'editor']);
        wp_set_current_user($this->editor);
    }

    public function tear_down(): void
    {
        $_POST = [];
        delete_transient('dinkycal_notices_' . $this->editor);

        parent::tear_down();
    }

    /** @return list<array{level: string, text: string}> */
    private function notices(): array
    {
        $stored = get_transient('dinkycal_notices_' . $this->editor);

        return is_array($stored) ? $stored : [];
    }

    public function testAddressIsSavedThroughTheMetabox(): void
    {
        $venue = $this->create_venue('Goeke');

        $_POST = [
            'dinkycal_venue_nonce' => wp_create_nonce('dinkycal_save_venue'),
            'dinkycal_venue'       => ['address' => '  <b>Josephinenstraße 65</b>, Bochum '],
        ];
        wp_update_post(['ID' => $venue, 'post_title' => 'Goeke']);

        $this->assertSame('Josephinenstraße 65, Bochum', VenueRepository::address_of($venue));

        $_POST['dinkycal_venue']['address'] = '';
        wp_update_post(['ID' => $venue, 'post_title' => 'Goeke']);

        $this->assertSame([], get_post_meta($venue, '_dinkycal_address'), 'an empty address is not stored');
    }

    public function testSavingWithoutNonceDoesNotTouchTheAddress(): void
    {
        $venue = $this->create_venue('Goeke', 'Original street 1');

        $_POST = ['dinkycal_venue' => ['address' => 'Hacked']];
        wp_update_post(['ID' => $venue, 'post_title' => 'Goeke']);

        $this->assertSame('Original street 1', VenueRepository::address_of($venue));
    }

    public function testAddressIsRegisteredForRestAndSanitized(): void
    {
        $venue = $this->create_venue('Goeke');
        update_post_meta($venue, '_dinkycal_address', '<script>x</script>Street 1');

        $this->assertSame('Street 1', VenueRepository::address_of($venue));
    }

    public function testSavingASimilarVenueWarnsButNeverBlocks(): void
    {
        $this->create_venue('De Stoelendans', 'De Loop 67, Oirschot');
        $second = $this->create_venue('De Stoelendans (NL)');

        $_POST = [
            'dinkycal_venue_nonce' => wp_create_nonce('dinkycal_save_venue'),
            'dinkycal_venue'       => ['address' => 'Elsewhere 1'],
        ];
        wp_update_post(['ID' => $second, 'post_title' => 'De Stoelendans (NL)']);

        $this->assertSame('publish', get_post_status($second));
        $this->assertNotEmpty(array_filter($this->notices(), static fn ($n) => 'warning' === $n['level'] && str_contains($n['text'], 'De Stoelendans')));
    }

    public function testDuplicateDetectionByNameAndByAddress(): void
    {
        $a = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, Bochum');
        $this->create_venue('Other', 'Street 1');

        $byName = VenueRepository::find_duplicates('gasthaus goeke (DE)', 'whatever');
        $this->assertSame([$a], array_column($byName, 'id'));
        $this->assertSame('name', $byName[0]['reason']);

        $byAddress = VenueRepository::find_duplicates('Different name', 'josephinenstraße 65 bochum');
        $this->assertSame([$a], array_column($byAddress, 'id'));
        $this->assertSame('address', $byAddress[0]['reason']);

        $this->assertSame([], VenueRepository::find_duplicates('Gasthaus Goeke', 'Josephinenstraße 65, Bochum', $a), 'the venue itself is ignored');
        $this->assertSame([], VenueRepository::find_duplicates('Brand new', ''), 'an empty address never matches');
    }

    public function testCreateOrReuseReusesSameNameAndAddress(): void
    {
        $first = VenueRepository::create_or_reuse('Kunstraum Erlensee', 'Friedrich-Ebert-Straße 16, Erlensee');

        $this->assertNotNull($first);
        $this->assertFalse($first['reused']);
        $this->assertSame('publish', get_post_status($first['id']));
        $this->assertSame('Friedrich-Ebert-Straße 16, Erlensee', VenueRepository::address_of($first['id']));

        $again = VenueRepository::create_or_reuse('  kunstraum erlensee ', 'friedrich-ebert-straße 16 erlensee');

        $this->assertNotNull($again);
        $this->assertTrue($again['reused']);
        $this->assertSame($first['id'], $again['id']);

        $different = VenueRepository::create_or_reuse('Kunstraum Erlensee', 'Another street 5');

        $this->assertNotNull($different);
        $this->assertFalse($different['reused'], 'same name but another address is a different venue');
        $this->assertNotSame($first['id'], $different['id']);

        $this->assertNull(VenueRepository::create_or_reuse('   ', 'x'));
    }

    public function testSearchByNameOrStartOfAddress(): void
    {
        $this->create_venue('Immanuelskirche', 'Sternstraße 73, Wuppertal');
        $this->create_venue('Toskana-Therme', 'Wunderwaldstraße 2a, Bad Sulza');
        $draft = wp_insert_post(['post_type' => 'dinkycal_venue', 'post_status' => 'draft', 'post_title' => 'Draft Hall']);
        $this->assertIsInt($draft);

        $this->assertSame(['Immanuelskirche'], array_column(VenueRepository::search('kirche'), 'title'));
        $this->assertSame(['Toskana-Therme'], array_column(VenueRepository::search('Wunderwald'), 'title'), 'start of the address');
        $this->assertSame([], VenueRepository::search('Sulza'), 'the middle of an address does not match');
        $this->assertSame(['Immanuelskirche', 'Toskana-Therme'], array_column(VenueRepository::search(''), 'title'), 'drafts are not offered');
        $this->assertSame([], VenueRepository::search('%'), 'LIKE wildcards are escaped, not interpreted');
    }

    public function testUsageCountsIgnoreTrashedEvents(): void
    {
        $v1 = $this->create_venue('One');
        $v2 = $this->create_venue('Two');
        $v3 = $this->create_venue('Three');

        $this->create_event(['venue_id' => (string) $v1]);
        $this->create_event(['venue_id' => (string) $v1], ['post_status' => 'draft']);
        $trashed = $this->create_event(['venue_id' => (string) $v1]);
        wp_trash_post($trashed);
        $this->create_event(['venue_id' => (string) $v2]);

        $counts = VenueRepository::usage_counts([$v1, $v2, $v3]);

        $this->assertSame([$v1 => 2, $v2 => 1], $counts);
        $this->assertSame([], VenueRepository::usage_counts([]));
    }

    public function testDetachingTurnsTheVenueIntoFreeTextInEveryEvent(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65');
        $live  = $this->create_event(['venue_id' => (string) $venue]);
        $trash = $this->create_event(['venue_id' => (string) $venue]);
        wp_trash_post($trash);

        $this->assertSame(2, VenueRepository::detach_from_events($venue));

        foreach ([$live, $trash] as $event) {
            $meta = EventMeta::get($event);

            $this->assertSame(0, $meta['venue_id']);
            $this->assertSame('Gasthaus Goeke', $meta['location']);
            $this->assertSame('Josephinenstraße 65', $meta['address']);
        }
    }

    public function testAVenueInUseCannotBeTrashedDirectly(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke');
        $event = $this->create_event(['venue_id' => (string) $venue]);

        $this->assertFalse(wp_trash_post($venue) ? true : false);
        $this->assertSame('publish', get_post_status($venue));
        $this->assertSame($venue, EventMeta::get($event)['venue_id'], 'the event keeps its venue');
        $this->assertNotEmpty(array_filter($this->notices(), static fn ($n) => 'warning' === $n['level']));
    }

    public function testAnUnusedVenueCanBeTrashed(): void
    {
        $venue = $this->create_venue('Unused');

        $this->assertNotFalse(wp_trash_post($venue));
        $this->assertSame('trash', get_post_status($venue));
    }

    public function testRowActionLeadsToTheConfirmationPageWhenInUse(): void
    {
        $used   = $this->create_venue('Used');
        $unused = $this->create_venue('Unused');
        $this->create_event(['venue_id' => (string) $used]);

        $trash = new VenueTrash();

        $actions = $trash->row_actions(['trash' => '<a href="x">Trash</a>'], get_post($used));
        $this->assertStringContainsString('page=dinkycal-venue-trash', $actions['trash']);
        $this->assertStringContainsString('venue=' . $used, $actions['trash']);

        $this->assertSame(['trash' => '<a href="x">Trash</a>'], $trash->row_actions(['trash' => '<a href="x">Trash</a>'], get_post($unused)));
    }

    public function testPermanentDeletionKeepsNameAndAddressInTheEvents(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65');
        $event = $this->create_event(['venue_id' => (string) $venue]);

        wp_delete_post($venue, true);

        $meta = EventMeta::get($event);

        $this->assertSame(0, $meta['venue_id']);
        $this->assertSame('Gasthaus Goeke', $meta['location']);
        $this->assertSame('Josephinenstraße 65', $meta['address']);
    }

    public function testVenueListColumnsAndEventCounts(): void
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65');
        $this->create_event(['venue_id' => (string) $venue]);
        $this->create_event(['venue_id' => (string) $venue]);

        $list = new VenueList();

        $this->assertSame(['cb', 'title', 'dinkycal_address', 'dinkycal_events', 'dinkycal_status'], array_keys($list->columns(['cb' => 'x'])));

        ob_start();
        $list->render_column('dinkycal_address', $venue);
        $this->assertSame('Josephinenstraße 65', ob_get_clean());

        ob_start();
        $list->render_column('dinkycal_events', $venue);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('>2</a>', $html);
        $this->assertStringContainsString('dinkycal_venue=' . $venue, $html);
    }

    public function testPickerEmbedsVenuesAndAlwaysKeepsTheSelectedOne(): void
    {
        $a = $this->create_venue('Alpha', 'Street 1');
        $draft = wp_insert_post(['post_type' => 'dinkycal_venue', 'post_status' => 'draft', 'post_title' => 'Beta (draft)']);
        $this->assertIsInt($draft);

        ob_start();
        (new VenuePicker())->render('dinkycal[venue_id]', $draft, 'help');
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('data-ajax="0"', $html);
        $this->assertStringContainsString('Alpha – Street 1', $html);
        $this->assertStringContainsString('<option value="' . $draft . '" selected=\'selected\'>Beta (draft)</option>', $html);
        $this->assertStringContainsString('name="dinkycal[venue_id]"', $html);
        $this->assertNotSame(0, $a);
    }

    public function testPickerSwitchesToAjaxForManyVenues(): void
    {
        $filter = static fn () => (object) ['publish' => VenuePicker::LOCAL_LIMIT + 1];
        add_filter('wp_count_posts', static fn ($counts, $type) => 'dinkycal_venue' === $type ? $filter() : $counts, 10, 2);

        $this->create_venue('Alpha');

        ob_start();
        (new VenuePicker())->render('dinkycal[venue_id]', 0, 'help');
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('data-ajax="1"', $html);
        $this->assertStringContainsString('data-venues="[]"', $html);
        $this->assertStringNotContainsString('>Alpha<', $html);
    }

    public function testPickerLabelIsShortened(): void
    {
        $this->assertSame('Goeke', VenuePicker::label('Goeke', ''));
        $this->assertSame('Goeke – Street 1', VenuePicker::label('Goeke', 'Street 1'));
        $this->assertSame('Goeke – ' . str_repeat('a', 44) . '…', VenuePicker::label('Goeke', str_repeat('a', 80)));
    }
}
