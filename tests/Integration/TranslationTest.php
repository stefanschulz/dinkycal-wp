<?php

declare(strict_types=1);

/**
 * M8: the German translation is complete and loads.
 */
final class TranslationTest extends IntegrationTestCase
{
    private function languages_dir(): string
    {
        return DINKYCAL_DIR . 'languages/';
    }

    public function testEveryStringIsTranslated(): void
    {
        $po = (string) file_get_contents($this->languages_dir() . 'dinkycal-de_DE.po');
        // Entries are separated by blank lines; the first one is the header.
        $entries = array_slice(preg_split('/\R\R/', trim($po)) ?: [], 1);
        $this->assertGreaterThan(300, count($entries));

        foreach ($entries as $entry) {
            if (str_contains($entry, 'msgid_plural')) {
                $this->assertMatchesRegularExpression('/msgstr\[0\] (""\R)?"[^"]+"/', $entry, $entry);
                $this->assertMatchesRegularExpression('/msgstr\[1\] (""\R)?"[^"]+"/', $entry, $entry);
                continue;
            }

            $this->assertMatchesRegularExpression('/msgstr (""\R)?"[^"]+"/', $entry, "untranslated:\n" . $entry);
        }
    }

    public function testPlaceholdersSurviveTranslation(): void
    {
        require_once ABSPATH . WPINC . '/pomo/po.php';
        $translations = new \PO();
        $this->assertTrue($translations->import_from_file($this->languages_dir() . 'dinkycal-de_DE.po'));

        foreach ($translations->entries as $entry) {
            $source = $entry->singular . ' ' . ($entry->plural ?? '');
            $target = implode(' ', $entry->translations);

            preg_match_all('/%(?:\d\$)?[sd]/', $source, $a);
            preg_match_all('/%(?:\d\$)?[sd]/', $target, $b);
            $a = array_unique($a[0]);
            $b = array_unique($b[0]);
            sort($a);
            sort($b);

            $this->assertSame($a, $b, 'placeholders differ in: ' . $entry->singular);
        }
    }

    public function testTheCompiledFileLoads(): void
    {
        $mo = new \MO();
        $this->assertTrue($mo->import_from_file($this->languages_dir() . 'dinkycal-de_DE.mo'));

        $this->assertSame('Nächster Termin', $mo->translate('Next event'));
        $this->assertSame('Kalender abonnieren (iCal)', $mo->translate('Subscribe to the calendar (iCal)'));
        $this->assertSame('Termin', $mo->translate('Event', 'post type singular name'));
        $this->assertSame('%d Termine geändert.', $mo->translate_plural('%d event changed.', '%d events changed.', 2));
    }

    public function testTheBlockScriptsHaveTranslationFiles(): void
    {
        $files = glob($this->languages_dir() . 'dinkycal-de_DE-*.json') ?: [];
        $this->assertGreaterThanOrEqual(4, count($files), 'one JSON file per block editor script');

        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            $this->assertIsArray($data, $file);
        }
    }
}
