<?php
/**
 * DinkyCal WP build script: reads the version from the plugin header and creates
 * dinkycal-wp-<version>.zip (plus a .sha256 file) from the dinkycal-wp/ folder.
 */

$plugin_file = __DIR__ . '/dinkycal-wp/dinkycal-wp.php';

if (!file_exists($plugin_file)) {
    die("ERROR: dinkycal-wp/dinkycal-wp.php not found\n");
}

if (!preg_match('/^\s*\*\s*Version:\s*([\d.]+)/m', file_get_contents($plugin_file), $matches)) {
    die("ERROR: No valid Version number found in dinkycal-wp/dinkycal-wp.php!\n");
}
$version = $matches[1];

echo "Building dinkycal-wp-$version.zip...\n";

foreach (glob(__DIR__ . '/dinkycal-wp-*.zip*') ?: [] as $old) {
    unlink($old);
    echo '  Deleted: ' . basename($old) . "\n";
}

$zip_file = __DIR__ . '/dinkycal-wp-' . $version . '.zip';
$zip = new ZipArchive();

if ($zip->open($zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("ERROR: Could not create zip file\n");
}

$source_dir = __DIR__ . '/dinkycal-wp';
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($source_dir, RecursiveDirectoryIterator::SKIP_DOTS)
);

// The editors' handbook ships inside the plugin (shown under Events > Handbook).
$handbook = __DIR__ . '/.doc/USER_GUIDE.md';
if (file_exists($handbook)) {
    $zip->addFile($handbook, 'dinkycal-wp/docs/redaktion.md');
    $zip->addFile(__DIR__ . '/.doc/USER_GUIDE.en.md', 'dinkycal-wp/docs/editors.md');
}

foreach ($iterator as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source_dir) + 1));
    if (str_starts_with($relative, 'docs/')) {
        continue; // the handbook is added from .doc/ above (a file here is only a Docker placeholder)
    }
    $zip->addFile($file->getPathname(), 'dinkycal-wp/' . $relative);
}

$zip->close();

$hash = hash_file('sha256', $zip_file);
file_put_contents($zip_file . '.sha256', $hash . '  ' . basename($zip_file) . "\n");

echo "Package created: dinkycal-wp-$version.zip\n";
echo "SHA-256: $hash\n";
