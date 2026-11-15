<?php

declare(strict_types=1);

use Dinkycal\WP\Meta\EventMeta;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Transfer\ArchiveReader;
use Dinkycal\WP\Transfer\Exporter;
use Dinkycal\WP\Transfer\Posts;
use Dinkycal\WP\Transfer\Service;

/**
 * M7: archives are untrusted input - file formats, ZIP handling, images (specification 06 and 07).
 */
final class TransferArchiveTest extends IntegrationTestCase
{
    /** 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private string $folder = '';

    public function set_up(): void
    {
        parent::set_up();

        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The zip extension is missing.');
        }

        update_option(Settings::OPTION, Settings::defaults());
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $this->folder = 'dctest' . wp_generate_password(6, false, false);
    }

    private function png(): string
    {
        return (string) base64_decode(self::PNG, true);
    }

    /**
     * A ZIP archive with a document and files below media/.
     *
     * @param array<string, mixed>  $document
     * @param array<string, string> $files    entry name (below media/) => bytes
     */
    private function zip(array $document, array $files = [], ?array $manifest = null): string
    {
        if (null === $manifest) {
            $manifest = [];

            foreach ($files as $path => $bytes) {
                $manifest[] = ['path' => $path, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
            }
        }

        $document['media'] = $manifest;

        $path = $this->write_tmp('', 'zip');
        unlink($path);

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('dinkycal.json', (string) wp_json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        foreach ($files as $entry => $bytes) {
            $zip->addFromString('media/' . $entry, $bytes);
        }

        $zip->close();

        return $path;
    }

    private function eventTitled(string $title): WP_Post
    {
        foreach (Posts::all(EventPostType::NAME) as $post) {
            if ($post->post_title === $title) {
                return $post;
            }
        }

        $this->fail('Event not found: ' . $title);
    }

    // --- reading -------------------------------------------------------------------------------------------

    /** @dataProvider brokenFiles */
    #[\PHPUnit\Framework\Attributes\DataProvider('brokenFiles')]
    public function testUnusableFilesAreRefusedWithAMessage(string $content, string $expected): void
    {
        $reader = new ArchiveReader($this->write_tmp($content));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches($expected);

        $reader->open();
    }

    /** @return array<string, array{string, string}> */
    public static function brokenFiles(): array
    {
        $doc = static fn (array $override): string => (string) json_encode(array_merge(['format' => 'dinkycal-export', 'format_version' => 1, 'categories' => [], 'venues' => [], 'events' => []], $override));

        return [
            'not json'             => ['this is not json', '/not valid JSON/'],
            'empty'                => ['', '/not valid JSON/'],
            'json but not export'  => ['{"hello":"world"}', '/not a DinkyCal export/'],
            'a list'               => ['[1,2,3]', '/not a DinkyCal export/'],
            'other format'         => [$doc(['format' => 'icagenda']), '/not a DinkyCal export/'],
            'future version'       => [$doc(['format_version' => 2]), '/version 2 is not supported/'],
            'version zero'         => [$doc(['format_version' => 0]), '/version 0 is not supported/'],
            'missing events'       => [(string) json_encode(['format' => 'dinkycal-export', 'format_version' => 1, 'categories' => [], 'venues' => []]), '/no "events" section/'],
            'section not a list'   => [$doc(['venues' => 'x']), '/no "venues" section/'],
            'too deep'             => [str_repeat('[', 40) . str_repeat(']', 40), '/not valid JSON/'],
        ];
    }

    public function testAByteOrderMarkIsIgnored(): void
    {
        $reader = new ArchiveReader($this->write_tmp("\xEF\xBB\xBF" . wp_json_encode($this->export_document())));
        $reader->open();

        $this->assertSame('dinkycal-export', $reader->data()['format']);
    }

    public function testAFileThatIsNotAZipButStartsLikeOneIsRefused(): void
    {
        $reader = new ArchiveReader($this->write_tmp("PK\x03\x04garbage"));

        $this->expectException(RuntimeException::class);

        $reader->open();
    }

    public function testAZipWithoutTheDocumentIsRefused(): void
    {
        $path = $this->write_tmp('', 'zip');
        unlink($path);
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('other.txt', 'x');
        $zip->close();

        $reader = new ArchiveReader($path);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/does not contain dinkycal\.json/');

        $reader->open();
    }

    public function testOnlyManifestEntriesThatReallyAreInTheArchiveCount(): void
    {
        $bytes = $this->png();
        $path  = $this->zip(
            $this->export_document(),
            ['images/' . $this->folder . '/a.png' => $bytes],
            [
                ['path' => 'images/' . $this->folder . '/a.png', 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)],
                ['path' => 'images/' . $this->folder . '/missing.png', 'size' => 1, 'sha256' => str_repeat('a', 64)],
                ['path' => '../evil.png', 'size' => 1, 'sha256' => str_repeat('a', 64)],
                ['path' => 'images/' . $this->folder . '/bad-hash.png', 'size' => 1, 'sha256' => 'xyz'],
                'not an entry',
            ]
        );

        $reader = new ArchiveReader($path);
        $reader->open();

        $this->assertTrue($reader->has_images());
        $this->assertSame(['images/' . $this->folder . '/a.png'], array_keys($reader->media()));
    }

    public function testImageExtractionHashesWhatItWritesAndRefusesUnknownPaths(): void
    {
        $bytes = $this->png();
        $entry = 'images/' . $this->folder . '/a.png';
        $path  = $this->zip($this->export_document(), [$entry => $bytes]);

        $reader = new ArchiveReader($path);
        $reader->open();

        $target = $this->write_tmp('');

        $this->assertSame(hash('sha256', $bytes), $reader->extract_image($entry, $target));
        $this->assertSame($bytes, file_get_contents($target));
        $this->assertNull($reader->extract_image('images/other/b.png', $target), 'not in the manifest');
        $this->assertNull($reader->extract_image('../../wp-config.php', $target), 'nothing outside the manifest is ever read');
    }

    // --- images through the import ------------------------------------------------------------------------------

    public function testAnImageComesBackUnderItsPortablePathAndBecomesTheFeaturedImage(): void
    {
        $entry = 'images/' . $this->folder . '/poster.png';
        $path  = $this->zip($this->export_document([$this->export_event(1, ['title' => 'With image', 'image' => $entry . '#joomlaImage://local-images/x?width=1&height=1'])]), [$entry => $this->png()]);

        $result = Service::import($path, false);

        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['images_written']);

        $thumbnail = (int) get_post_thumbnail_id($this->eventTitled('With image'));

        $this->assertGreaterThan(0, $thumbnail);
        $this->assertSame($this->folder . '/poster.png', get_post_meta($thumbnail, '_wp_attached_file', true));
        $this->assertFileExists((string) get_attached_file($thumbnail));
        $this->assertSame(hash('sha256', $this->png()), hash_file('sha256', (string) get_attached_file($thumbnail)));
    }

    public function testAnImageIsNotImportedTwice(): void
    {
        $entry    = 'images/' . $this->folder . '/poster.png';
        $document = $this->export_document([
            $this->export_event(1, ['title' => 'First', 'image' => $entry]),
            $this->export_event(2, ['title' => 'Second', 'image' => $entry, 'date_from' => '2026-12-06', 'date_to' => '2026-12-06']),
        ]);
        $path = $this->zip($document, [$entry => $this->png()]);

        $result = Service::import($path, false);

        $this->assertSame(1, $result['images_written']);
        $this->assertSame(
            get_post_thumbnail_id($this->eventTitled('First')),
            get_post_thumbnail_id($this->eventTitled('Second')),
            'two events share one media item'
        );

        $again = Service::import($path, false);

        $this->assertSame(0, $again['events_created']);
        $this->assertSame(0, $again['images_written']);
    }

    public function testAnExistingIdenticalFileIsReused(): void
    {
        $entry = 'images/' . $this->folder . '/poster.png';
        Service::import($this->zip($this->export_document([$this->export_event(1, ['title' => 'First', 'image' => $entry])]), [$entry => $this->png()]), false);

        $result = Service::import($this->zip($this->export_document([$this->export_event(2, ['title' => 'Other event', 'image' => $entry])]), [$entry => $this->png()]), false);

        $this->assertSame(1, $result['images_identical']);
        $this->assertSame(0, $result['images_written']);
        $this->assertSame(
            get_post_thumbnail_id($this->eventTitled('First')),
            get_post_thumbnail_id($this->eventTitled('Other event'))
        );
    }

    public function testADifferentFileAtTheSamePathIsNeverOverwritten(): void
    {
        $entry = 'images/' . $this->folder . '/poster.png';
        Service::import($this->zip($this->export_document([$this->export_event(1, ['title' => 'First', 'image' => $entry])]), [$entry => $this->png()]), false);

        // Another valid PNG (differs in a trailing comment chunk).
        $other = $this->png() . '';
        $other = substr($other, 0, -12) . pack('N', 4) . 'tEXt' . 'a' . "\0" . 'b' . "\0" . substr($other, -12);
        $this->assertNotSame(hash('sha256', $this->png()), hash('sha256', $other));

        $result = Service::import($this->zip($this->export_document([$this->export_event(2, ['title' => 'Second', 'image' => $entry])]), [$entry => $other]), false);

        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['images_renamed'], 'stored under a new name - never silently replaced');
        $this->assertSame(0, $result['images_failed']);
        $this->assertArrayHasKey('image_renamed', $result['warnings']);

        $first = (int) get_post_thumbnail_id($this->eventTitled('First'));
        $this->assertSame(hash('sha256', $this->png()), hash_file('sha256', (string) get_attached_file($first)), 'the original file is untouched');

        $second = (int) get_post_thumbnail_id($this->eventTitled('Second'));
        $this->assertNotSame($first, $second);
        $this->assertStringContainsString('-' . substr(hash('sha256', $other), 0, 8), (string) get_post_meta($second, '_wp_attached_file', true));
    }

    public function testADryRunWritesNoImagesAndNoMediaItems(): void
    {
        $entry = 'images/' . $this->folder . '/poster.png';
        $path  = $this->zip($this->export_document([$this->export_event(1, ['title' => 'Dry', 'image' => $entry])]), [$entry => $this->png()]);

        $before = (int) wp_count_posts('attachment')->inherit;
        $result = Service::import($path, true);

        $this->assertSame(1, $result['images_written']);
        $this->assertSame($before, (int) wp_count_posts('attachment')->inherit);
        $this->assertFileDoesNotExist(wp_get_upload_dir()['basedir'] . '/' . $this->folder . '/poster.png');
    }

    public function testBrokenImagesAreDroppedWithAWarningButTheEventStays(): void
    {
        $good = 'images/' . $this->folder . '/good.png';
        $bad  = 'images/' . $this->folder . '/bad.png';
        $text = 'images/' . $this->folder . '/fake.png';
        $odd  = 'images/' . $this->folder . '/odd.png';

        $document = $this->export_document([
            $this->export_event(1, ['title' => 'Wrong checksum', 'image' => $bad]),
            $this->export_event(2, ['title' => 'Not an image', 'image' => $text, 'date_from' => '2026-12-06', 'date_to' => '2026-12-06']),
            $this->export_event(3, ['title' => 'Outside images', 'image' => '../../../wp-config.php', 'date_from' => '2026-12-07', 'date_to' => '2026-12-07']),
            $this->export_event(4, ['title' => 'Not in archive', 'image' => $odd, 'date_from' => '2026-12-08', 'date_to' => '2026-12-08']),
            $this->export_event(5, ['title' => 'SVG', 'image' => 'images/x/y.svg', 'date_from' => '2026-12-09', 'date_to' => '2026-12-09']),
        ]);

        $path = $this->zip(
            $document,
            [$good => $this->png(), $bad => $this->png(), $text => 'this is plain text, not an image'],
            [
                ['path' => $good, 'size' => 1, 'sha256' => hash('sha256', $this->png())],
                ['path' => $bad, 'size' => 1, 'sha256' => str_repeat('0', 64)],
                ['path' => $text, 'size' => 1, 'sha256' => hash('sha256', 'this is plain text, not an image')],
            ]
        );

        $result = Service::import($path, false);

        $this->assertSame([], $result['errors']);
        $this->assertSame(5, $result['events_created']);
        $this->assertSame(2, $result['images_failed']);
        $this->assertSame(1, $result['images_unavailable']);
        $this->assertCount(4, $result['warnings']['image_dropped'] ?? [], 'checksum, not an image, outside images/, SVG');
        $this->assertArrayHasKey('image_unavailable', $result['warnings']);

        foreach (['Wrong checksum', 'Not an image', 'Outside images', 'Not in archive', 'SVG'] as $title) {
            $this->assertSame(0, (int) get_post_thumbnail_id($this->eventTitled($title)), $title);
        }
    }

    public function testNothingIsWrittenOutsideTheUploadsFolder(): void
    {
        $marker = ABSPATH . 'dinkycal-escape-test.png';
        $path   = $this->zip(
            $this->export_document([$this->export_event(1, ['title' => 'Escape', 'image' => 'images/../../dinkycal-escape-test.png'])]),
            ['../../dinkycal-escape-test.png' => $this->png()]
        );

        $result = Service::import($path, false);

        $this->assertFileDoesNotExist($marker);
        $this->assertSame(0, $result['images_written']);
        $this->assertSame(1, $result['events_created']);
    }

    // --- export of images --------------------------------------------------------------------------------------

    public function testExportedImagesTravelInTheZipAndComeBack(): void
    {
        // A Joomla style archive (images/<folder>/…) comes in; WordPress writes its own files as images/uploads/<path>.
        $joomla = 'images/' . $this->folder . '/poster.png';
        $entry  = 'images/uploads/' . $this->folder . '/poster.png';
        Service::import($this->zip($this->export_document([$this->export_event(1, ['title' => 'Round', 'image' => $joomla])]), [$joomla => $this->png()]), false);

        $zip = $this->write_tmp('', 'zip');
        $counts = Service::export_zip($zip);

        $this->assertSame(1, $counts['images']);

        $reader = new ArchiveReader($zip);
        $reader->open();

        $this->assertSame($entry, (new Exporter())->build_data()['events'][0]['image']);
        $this->assertArrayHasKey($entry, $reader->media());
        $this->assertSame(hash('sha256', $this->png()), $reader->media()[$entry]['sha256']);

        // Into an empty library: the image is restored where it was in the uploads folder (the prefix is removed again).
        foreach (Posts::all(EventPostType::NAME) as $post) {
            $thumbnail = (int) get_post_thumbnail_id($post);
            wp_delete_post($post->ID, true);

            if ($thumbnail > 0) {
                wp_delete_attachment($thumbnail, true);
            }
        }

        $result = Service::import($zip, false);

        $this->assertSame(1, $result['images_written']);
        $this->assertSame($this->folder . '/poster.png', get_post_meta((int) get_post_thumbnail_id($this->eventTitled('Round')), '_wp_attached_file', true));
    }

    public function testMissingImageFilesAreReportedInTheExport(): void
    {
        $entry = 'images/' . $this->folder . '/gone.png';
        Service::import($this->zip($this->export_document([$this->export_event(1, ['title' => 'Gone', 'image' => $entry])]), [$entry => $this->png()]), false);

        $attachment = (int) get_post_thumbnail_id($this->eventTitled('Gone'));
        wp_delete_file((string) get_attached_file($attachment));

        $zip    = $this->write_tmp('', 'zip');
        $counts = Service::export_zip($zip);

        $this->assertSame(0, $counts['images']);
        $this->assertSame(1, $counts['missing']);
        $this->assertSame(EventMeta::get($this->eventTitled('Gone')->ID)['date_from'], '2026-12-05');
    }
}
