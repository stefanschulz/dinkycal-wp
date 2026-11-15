<?php

declare(strict_types=1);

namespace Dinkycal\WP\Tests;

use Dinkycal\WP\Transfer\MediaPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaPathTest extends TestCase
{
    #[DataProvider('accepted')]
    public function testAcceptedPaths(string $path): void
    {
        $this->assertSame($path, MediaPath::normalize($path));
    }

    /** @return array<string, array{string}> */
    public static function accepted(): array
    {
        return [
            'upload folder'       => ['images/2026/10/poster.jpg'],
            'joomla style'        => ['images/events/2023/a.jpeg'],
            'upper-case ext'      => ['images/2026/Poster.PNG'],
            'umlauts and spaces'  => ['images/2026/Plakat Käse (1).webp'],
            'avif'                => ['images/x/y.avif'],
        ];
    }

    #[DataProvider('rejected')]
    public function testRejectedPaths(string $path): void
    {
        $this->assertNull(MediaPath::normalize($path));
    }

    /** @return array<string, array{string}> */
    public static function rejected(): array
    {
        return [
            'empty'               => [''],
            'absolute'            => ['/images/a.jpg'],
            'other folder'        => ['wp-content/uploads/a.jpg'],
            'no folder'           => ['images'],
            'only a file'         => ['images/a.jpg.php'],
            'parent segment'      => ['images/../wp-config.jpg'],
            'dot segment'         => ['images/./a.jpg'],
            'backslash'           => ['images\\a.jpg'],
            'nul byte'            => ["images/a\0.jpg"],
            'hidden file'         => ['images/.htaccess.jpg'],
            'svg'                 => ['images/a.svg'],
            'php'                 => ['images/a.php'],
            'no extension'        => ['images/a'],
            'html in name'        => ['images/<script>.jpg'],
            'query character'     => ['images/a?b.jpg'],
            'percent'             => ['images/a%2e.jpg'],
            'hash'                => ['images/a#b.jpg'],
            'ampersand'           => ['images/a&b.jpg'],
        ];
    }

    public function testImageFieldsOfDinkyCalAreReducedToThePath(): void
    {
        $this->assertSame(
            'images/events/2023/a.jpg',
            MediaPath::from_image_field('images/events/2023/a.jpg#joomlaImage://local-images/events/2023/a.jpg?width=800&height=600')
        );
        $this->assertNull(MediaPath::from_image_field('#joomlaImage://x'));
        $this->assertNull(MediaPath::from_image_field('https://example.org/a.jpg'));
        $this->assertNull(MediaPath::from_image_field(''));
    }

    public function testUploadsPathsRoundTrip(): void
    {
        $portable = MediaPath::from_attached_file('2026/10/poster.jpg');

        $this->assertSame('images/uploads/2026/10/poster.jpg', $portable, 'WordPress files are told apart from DinkyCal J! images');
        $this->assertSame('2026/10/poster.jpg', MediaPath::to_attached_file((string) $portable));
        $this->assertSame('uploads/a.jpg', MediaPath::to_attached_file((string) MediaPath::from_attached_file('uploads/a.jpg')), 'only one prefix is removed');
        $this->assertNull(MediaPath::from_attached_file('2026/10/poster.svg'));
        $this->assertNull(MediaPath::from_attached_file('../secret.jpg'));
    }

    public function testDinkyCalStylePathsLandInTheUploadsFolderAsTheyAre(): void
    {
        $this->assertSame('events/2023/a.jpg', MediaPath::to_attached_file('images/events/2023/a.jpg'));
        $this->assertSame('2026/10/a.jpg', MediaPath::to_attached_file('images/uploads/2026/10/a.jpg'));
    }
}
