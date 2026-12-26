<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\SingleRenderer;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\PostTypes\VenuePostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Transfer\ArchiveReader;
use Dinkycal\WP\Transfer\Exporter;
use Dinkycal\WP\Transfer\Importer;
use Dinkycal\WP\Transfer\Posts;
use Dinkycal\WP\Venues\Position;
use Dinkycal\WP\Venues\VenueRepository;

/**
 * Position and map picture of a venue (optional fields of the exchange format).
 */
final class VenuePositionTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        update_option(Settings::OPTION, Settings::defaults());
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        (new \Dinkycal\WP\Venues\VenueMeta())->register();
    }

    private function jpeg(int $width = 40): string
    {
        $image = imagecreatetruecolor($width, 30);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function venue(): int
    {
        $venue = $this->create_venue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum');
        Position::save($venue, ['lat' => 51.5, 'lon' => 7.25, 'zoom' => 16]);
        $this->assertTrue(Position::save_image($venue, $this->jpeg()));

        return $venue;
    }

    private function export(bool $with_images): string
    {
        $path = get_temp_dir() . 'dinkycal-pos-' . wp_generate_password(6, false, false) . ($with_images ? '.zip' : '.json');
        (new Exporter())->export($path, $with_images);

        return $path;
    }

    /** @return array<string, mixed> */
    private function import(string $path): array
    {
        $reader = new ArchiveReader($path);
        $reader->open();
        $result = (new Importer(get_temp_dir()))->apply($reader, false);
        $reader->close();

        return $result;
    }

    private function remove_all(): void
    {
        foreach (array_merge(Posts::all(EventPostType::NAME), Posts::all(VenuePostType::NAME)) as $post) {
            wp_delete_post($post->ID, true);
        }
    }

    private function only_venue(): int
    {
        $venues = Posts::all(VenuePostType::NAME);
        $this->assertCount(1, $venues);

        return $venues[0]->ID;
    }

    public function testPositionAndPictureTravelThereAndBack(): void
    {
        $venue   = $this->venue();
        $picture = (string) file_get_contents(Position::image_path($venue));
        $path    = $this->export(true);

        $zip  = new ZipArchive();
        $zip->open($path);
        $row  = json_decode((string) $zip->getFromName('dinkycal.json'), true)['venues'][0];
        $this->assertSame([51.5, 7.25, 16], [$row['lat'], $row['lon'], $row['map_zoom']]);
        $this->assertMatchesRegularExpression('#^maps/venue-\d+-[0-9a-f]{8}\.jpg$#', $row['map_image']);
        $this->assertNotFalse($zip->locateName($row['map_image']));
        $zip->close();

        $this->remove_all();
        $result = $this->import($path);

        $new = $this->only_venue();
        $this->assertArrayNotHasKey('map_picture_dropped', $result['warnings']);
        $this->assertSame(['lat' => 51.5, 'lon' => 7.25, 'zoom' => 16], Position::of($new));
        $this->assertSame(getimagesizefromstring($picture)[0], getimagesize(Position::image_path($new))[0]);
    }

    public function testAPlainJsonExportHasThePositionButNoPicture(): void
    {
        $this->venue();
        $row = json_decode((string) file_get_contents($this->export(false)), true)['venues'][0];

        $this->assertSame(51.5, $row['lat']);
        $this->assertArrayNotHasKey('map_image', $row);
    }

    public function testAVenueWithoutPositionExportsNulls(): void
    {
        $this->create_venue('Ohne', 'Weg 1, 44807 Bochum');
        $row = json_decode((string) file_get_contents($this->export(false)), true)['venues'][0];

        $this->assertNull($row['lat']);
        $this->assertNull($row['lon']);
        $this->assertNull($row['map_zoom']);
    }

    public function testAnExistingVenueIsNotChangedByAnImport(): void
    {
        $venue = $this->venue();
        $path  = $this->export(true);
        Position::forget($venue);

        $this->import($path);

        $this->assertNull(Position::of($venue));
        $this->assertSame('', Position::image_path($venue));
    }

    public function testBadValuesAndPicturesAreNotTaken(): void
    {
        $this->assertNull(Position::parse(91, 7, 1));
        $this->assertNull(Position::parse(51, null, 1));
        $this->assertNull(Position::parse(51, 7, 25)['zoom']);

        $venue = $this->create_venue('Gasthaus', 'Weg 2, 44807 Bochum');
        $this->assertFalse(Position::save_image($venue, 'not a picture'));
        $this->assertFalse(Position::save_image($venue, $this->jpeg(1601)));
        $this->assertSame('', Position::image_path($venue));
    }

    public function testANewAddressDropsPositionAndPicture(): void
    {
        $venue = $this->venue();
        $file  = Position::image_path($venue);

        update_post_meta($venue, VenueRepository::ADDRESS_META, 'Andere Straße 1, 44807 Bochum');

        $this->assertNull(Position::of($venue));
        $this->assertFileDoesNotExist($file);
    }

    public function testDeletingAVenueRemovesItsPicture(): void
    {
        $venue = $this->venue();
        $file  = Position::image_path($venue);

        wp_delete_post($venue, true);

        $this->assertFileDoesNotExist($file);
    }

    private function page(string $mode): string
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['map_mode' => $mode]));
        $event = $this->create_event(['venue_id' => (string) $this->venue()]);

        return SingleRenderer::render(get_post($event));
    }

    public function testTheEventPageShowsThePictureAndLinksToThePosition(): void
    {
        $html = $this->page('picture');

        $this->assertStringContainsString('/dinkycal-maps/venue-', $html);
        $this->assertStringContainsString('alt="Map showing Gasthaus Goeke"', $html);
        $this->assertStringContainsString('openstreetmap.org/copyright', $html);
        $this->assertStringContainsString('mlat=51.5&#038;mlon=7.25#map=16/51.5/7.25', $html);
    }

    public function testLinkOnlyShowsNoPicture(): void
    {
        $html = $this->page('link');

        $this->assertStringNotContainsString('dinkycal-maps/', $html);
        $this->assertStringContainsString('mlat=51.5', $html);
    }

    public function testAVenueWithoutPictureHasTheSearchLink(): void
    {
        $venue = $this->create_venue('Ohne', 'Weg 3, 44807 Bochum');
        $html  = SingleRenderer::render(get_post($this->create_event(['venue_id' => (string) $venue])));

        $this->assertStringContainsString('openstreetmap.org/search', $html);
        $this->assertStringNotContainsString('<figure class="dinkycal-map"', $html);
    }


    /** @param array<string, string> $form */
    private function save_form(int $venue, array $form, string $address = 'Josephinenstraße 65, 44807 Bochum'): void
    {
        (new \Dinkycal\WP\Admin\VenueMetabox())->register();
        $_POST = wp_slash([
            'dinkycal_venue_nonce' => wp_create_nonce('dinkycal_save_venue'),
            'dinkycal_venue'       => $form + ['address' => $address, 'lat' => '', 'lon' => '', 'zoom' => '', 'picture' => ''],
        ]);
        wp_update_post(['ID' => $venue]);
        $_POST = [];
    }

    private function data_url(): string
    {
        return 'data:image/jpeg;base64,' . base64_encode($this->jpeg(50));
    }

    public function testTheFormStoresPositionAndPicture(): void
    {
        $venue = $this->create_venue('Gasthaus', 'Josephinenstraße 65, 44807 Bochum');
        $form  = ['lat' => '51.5', 'lon' => '7.25', 'zoom' => '16', 'picture' => $this->data_url()];

        $this->save_form($venue, $form);
        // The block editor sends the same fields again with the next save.
        $this->save_form($venue, $form);

        $this->assertSame(['lat' => 51.5, 'lon' => 7.25, 'zoom' => 16], Position::of($venue));
        $this->assertNotSame('', Position::image_path($venue));
    }

    public function testEmptyFieldsKeepTheMapAndAMovedMarkerDropsTheOldPicture(): void
    {
        $venue = $this->venue();

        $this->save_form($venue, []);
        $this->assertNotSame('', Position::image_path($venue));

        $this->save_form($venue, ['lat' => '50', 'lon' => '8', 'zoom' => '12']);
        $this->assertSame(50.0, Position::of($venue)['lat']);
        $this->assertSame('', Position::image_path($venue));
    }

    public function testTheMapCanBeRemovedAndGoesWithANewAddress(): void
    {
        $venue = $this->venue();
        $this->save_form($venue, ['remove_map' => '1']);
        $this->assertNull(Position::of($venue));

        $venue = $this->venue();
        $this->save_form($venue, [], 'Neue Straße 2, 44807 Bochum');
        $this->assertNull(Position::of($venue));
    }
}
