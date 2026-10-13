<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\ImportExportPage;
use Dinkycal\WP\Admin\SettingsPage;
use Dinkycal\WP\Plugin;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Transfer\Report;
use Dinkycal\WP\Transfer\Service;
use Dinkycal\WP\Transfer\Storage;

/**
 * M7: transfer folder, report, settings and the admin pages.
 */
final class TransferAdminTest extends IntegrationTestCase
{
    private string $dir = '';

    public function set_up(): void
    {
        parent::set_up();

        update_option(Settings::OPTION, Settings::defaults());
        $this->dir = sys_get_temp_dir() . '/dinkycal-storage-' . wp_generate_password(8, false);
    }

    public function tear_down(): void
    {
        foreach (glob($this->dir . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->dir);
        delete_option(Settings::FLUSH_FLAG);
        $_POST = [];

        parent::tear_down();
    }

    // --- storage ------------------------------------------------------------------------------------------

    public function testTheFolderIsCreatedAndClosedToTheWeb(): void
    {
        $storage = new Storage($this->dir);
        $storage->ensure();

        $this->assertDirectoryExists($this->dir);
        $this->assertStringContainsString('Require all denied', (string) file_get_contents($this->dir . '/.htaccess'));
        $this->assertFileExists($this->dir . '/index.php');
    }

    public function testTheDefaultFolderLivesInTheUploadsFolderUnlessConfigured(): void
    {
        $this->assertStringEndsWith('/dinkycal-transfer', str_replace('\\', '/', Storage::default()->directory()));
        $this->assertStringStartsWith(str_replace('\\', '/', wp_get_upload_dir()['basedir']), str_replace('\\', '/', Storage::default()->directory()));
    }

    public function testFileNamesAreNeverTrusted(): void
    {
        $storage = new Storage($this->dir);
        $storage->ensure();
        file_put_contents($this->dir . '/good.json', '{}');
        file_put_contents($this->dir . '/script.php', '<?php');
        file_put_contents($this->dir . '/.htaccess2.json', '{}');

        $this->assertSame($this->dir . '/good.json', $storage->resolve('good.json'));
        $this->assertNull($storage->resolve('script.php'), 'wrong type');
        $this->assertNull($storage->resolve('../good.json'), 'path parts');
        $this->assertNull($storage->resolve('..\\good.json'));
        $this->assertNull($storage->resolve('/etc/passwd'));
        $this->assertNull($storage->resolve('.htaccess2.json'), 'hidden file');
        $this->assertNull($storage->resolve('missing.json'));
        $this->assertNull($storage->resolve("good.json\0.php"));
        $this->assertFalse($storage->delete('script.php'));
        $this->assertFileExists($this->dir . '/script.php');
    }

    public function testFilesAreListedNewestFirstAndOnlyImportantTypes(): void
    {
        $storage = new Storage($this->dir);
        $storage->ensure();
        file_put_contents($this->dir . '/old.json', '{}');
        touch($this->dir . '/old.json', time() - 100);
        file_put_contents($this->dir . '/new.zip', 'zip');
        file_put_contents($this->dir . '/cal.ics', 'ics');
        file_put_contents($this->dir . '/readme.txt', 'x');

        $names = array_column($storage->files(), 'name');

        $this->assertCount(3, $names);
        $this->assertSame('old.json', $names[2], 'the oldest file comes last');
        $this->assertEqualsCanonicalizing(['new.zip', 'cal.ics'], array_slice($names, 0, 2));
        $this->assertNotContains('readme.txt', array_column($storage->files(), 'name'));
        $this->assertNotContains('.htaccess', array_column($storage->files(), 'name'));
    }

    public function testNewPathsAreUnguessableAndUploadNamesAreSanitised(): void
    {
        $storage = new Storage($this->dir);

        $a = $storage->new_file_path('json');
        $b = $storage->new_file_path('json');

        $this->assertNotSame($a, $b);
        $this->assertMatchesRegularExpression('#/dinkycal-export-\d{8}-\d{6}-[0-9a-f]{8}\.json$#', $a);

        $upload = $storage->new_upload_path('../../My Events (2026)!.json', 'json');

        $this->assertStringStartsWith($this->dir . '/', $upload);
        $this->assertStringNotContainsString('..', substr($upload, strlen($this->dir)));
        $this->assertMatchesRegularExpression('#^[A-Za-z0-9._-]+-[0-9a-f]{8}\.json$#', basename($upload));
        $this->assertStringStartsWith($this->dir . '/upload-', $storage->new_upload_path('???', 'json'));
    }

    public function testFilesCanBeDeleted(): void
    {
        $storage = new Storage($this->dir);
        $storage->ensure();
        file_put_contents($this->dir . '/a.json', '{}');

        $this->assertTrue($storage->delete('a.json'));
        $this->assertFileDoesNotExist($this->dir . '/a.json');
        $this->assertFalse($storage->delete('a.json'));
    }

    public function testSizesAreReadable(): void
    {
        $this->assertSame('1 KB', Storage::format_size(10));
        $this->assertSame('3 KB', Storage::format_size(3000));
        $this->assertSame('1.5 MB', Storage::format_size((int) (1.5 * 1048576)));
    }

    // --- report -------------------------------------------------------------------------------------------------

    public function testTheReportListsProblemsInWords(): void
    {
        $result = $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Bad link', 'link' => 'ftp://example.org']),
            $this->export_event(2, ['title' => '']),
        ]));

        $problems = Report::problems($result);
        $kinds    = array_column($problems, 'kind');

        $this->assertContains('error', $kinds);
        $this->assertContains('warning', $kinds);
        $this->assertContains('Link removed (only http:// and https:// addresses are allowed)', array_column($problems, 'what'));

        $summary = array_column(Report::summary($result), 'value', 'label');

        $this->assertSame(1, $summary['Events created']);
    }

    public function testTheCsvReportDefusesSpreadsheetFormulas(): void
    {
        $result = $this->import_document($this->export_document([
            $this->export_event(1, ['title' => '=HYPERLINK("http://evil.example","click")', 'link' => 'javascript:x']),
        ]));

        $csv = Report::csv($result);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(';=HYPERLINK', $csv);
        $this->assertSame("'=1+1", Report::safe('=1+1'));
        $this->assertSame("'-2", Report::safe('-2'));
        $this->assertSame("'@x", Report::safe('@x'));
        $this->assertSame('plain', Report::safe('plain'));
    }

    // --- settings -----------------------------------------------------------------------------------------------

    public function testSettingsAreSanitisedValueByValue(): void
    {
        $clean = Settings::sanitize([
            'default_scope'     => 'sometime',
            'per_page'          => '9999',
            'archive_slug'      => 'Events & More!',
            'feed_slug'         => '../Evil Feed.ICS',
            'map_mode'          => 'satellite',
            'club_event_label'  => '<b>Verein</b> ' . str_repeat('x', 100),
            'map_category_to_club' => 'Club Events',
            'unknown'           => 'dropped',
        ]);

        $this->assertSame('upcoming', $clean['default_scope']);
        $this->assertSame(100, $clean['per_page']);
        $this->assertSame('events-more', $clean['archive_slug']);
        $this->assertSame('feed.ics', $clean['feed_slug'], 'a name starting with a dot is refused');
        $this->assertSame('link', $clean['map_mode']);
        $this->assertSame(30, mb_strlen($clean['club_event_label']));
        $this->assertStringNotContainsString('<b>', $clean['club_event_label']);
        $this->assertSame('club-events', $clean['map_category_to_club']);
        $this->assertArrayNotHasKey('unknown', $clean);
        $this->assertFalse($clean['group_by_month'], 'a missing checkbox means off');
        $this->assertFalse($clean['uninstall_delete_data']);
        $this->assertEqualsCanonicalizing(array_keys(Settings::defaults()), array_keys($clean));
    }

    public function testCheckboxesAndValidValuesPassThrough(): void
    {
        $clean = Settings::sanitize([
            'default_scope' => 'past', 'per_page' => '12', 'group_by_month' => '1', 'show_search' => '1',
            'show_cancelled_in_lists' => '1', 'uninstall_delete_data' => '1', 'archive_slug' => 'konzerte',
            'feed_slug' => 'kalender.ics', 'map_mode' => 'off', 'club_event_label' => 'Verein', 'map_category_to_club' => '',
        ]);

        $this->assertSame('past', $clean['default_scope']);
        $this->assertSame(12, $clean['per_page']);
        $this->assertTrue($clean['group_by_month'] && $clean['show_search'] && $clean['show_cancelled_in_lists'] && $clean['uninstall_delete_data']);
        $this->assertSame('konzerte', $clean['archive_slug']);
        $this->assertSame('kalender.ics', $clean['feed_slug']);
        $this->assertSame('off', $clean['map_mode']);
        $this->assertSame('', $clean['map_category_to_club'], 'the club mapping can be switched off');
    }

    public function testDangerousOrReservedAddressesFallBackToTheDefault(): void
    {
        foreach (['', 'wp-admin', 'wp-json', 'page', 'feed', '!!!'] as $slug) {
            $this->assertSame('termine', Settings::sanitize(['archive_slug' => $slug])['archive_slug'], $slug);
        }

        $this->assertSame('feed.ics', Settings::sanitize(['feed_slug' => '.hidden'])['feed_slug']);
        $this->assertSame(Settings::defaults()['per_page'], Settings::sanitize('garbage')['per_page']);
    }

    public function testChangedAddressesScheduleOneRewriteFlush(): void
    {
        Settings::sanitize(Settings::defaults());
        $this->assertFalse(get_option(Settings::FLUSH_FLAG), 'unchanged addresses need no flush');

        Settings::sanitize(array_merge(Settings::defaults(), ['archive_slug' => 'konzerte']));
        $this->assertSame('1', (string) get_option(Settings::FLUSH_FLAG));

        (new Plugin())->maybe_flush_rewrite_rules();
        $this->assertFalse(get_option(Settings::FLUSH_FLAG), 'the flag is cleared once the rules are rewritten');

        Settings::sanitize(array_merge(Settings::defaults(), ['feed_slug' => 'cal.ics']));
        $this->assertSame('1', (string) get_option(Settings::FLUSH_FLAG));
    }

    public function testAPageWithTheSameAddressIsReported(): void
    {
        $this->assertSame('', SettingsPage::address_collision());

        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Termine', 'post_name' => 'termine']);

        $this->assertStringContainsString('/termine/', SettingsPage::address_collision());

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['archive_slug' => 'konzerte']));
        $this->assertSame('', SettingsPage::address_collision());
    }

    // --- pages ----------------------------------------------------------------------------------------------------

    public function testBothPagesAreForAdministratorsOnly(): void
    {
        $this->assertStringContainsString('page=dinkycal-transfer', ImportExportPage::url());
        $this->assertStringContainsString('tab=import', ImportExportPage::url(['tab' => 'import']));

        foreach (['editor', 'author'] as $role) {
            wp_set_current_user(self::factory()->user->create(['role' => $role]));

            $this->assertFalse(current_user_can('manage_options'));

            foreach ([new ImportExportPage(), new SettingsPage()] as $page) {
                try {
                    ob_start();
                    $page->render();
                    $this->fail('Rendering must be refused for ' . $role);
                } catch (WPDieException) {
                    ob_end_clean();
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function testActionsRefuseNonAdministratorsAndMissingNonces(): void
    {
        $page = new ImportExportPage();

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        foreach (['handle_export', 'handle_import_upload', 'handle_import_run', 'handle_file_delete', 'handle_file_download', 'handle_report_download'] as $handler) {
            try {
                $page->$handler();
                $this->fail($handler . ' must refuse editors');
            } catch (WPDieException) {
                $this->addToAssertionCount(1);
            }
        }

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        foreach (['handle_export', 'handle_import_run', 'handle_import_upload'] as $handler) {
            try {
                $page->$handler();
                $this->fail($handler . ' must check the nonce');
            } catch (WPDieException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheExportTabOffersEveryFormatAndTheImportTabTheUpload(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->create_event([], ['post_title' => 'x']);

        ob_start();
        (new ImportExportPage())->render();
        $export = (string) ob_get_clean();

        $this->assertStringContainsString('value="json"', $export);
        $this->assertStringContainsString('value="zip"', $export);
        $this->assertStringContainsString('value="ics"', $export);
        $this->assertStringContainsString('name="_wpnonce"', $export);
        $this->assertStringContainsString('name="action" value="dinkycal_export"', $export);
        $this->assertStringContainsString('Compatibility mode', $export);

        $_GET['tab'] = 'import';
        ob_start();
        (new ImportExportPage())->render();
        $import = (string) ob_get_clean();
        unset($_GET['tab']);

        $this->assertStringContainsString('enctype="multipart/form-data"', $import);
        $this->assertStringContainsString('name="archive"', $import);
        $this->assertStringContainsString('dinkycal_import_upload', $import);
        $this->assertStringContainsString('Analyse', $import);
    }

    public function testThePageShowsAReportOnlyToItsOwner(): void
    {
        $admin = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin);

        $token = 'abcdef0123456789';
        set_transient('dinkycal_report_' . $token, ['user' => $admin, 'file' => 'a.json', 'result' => Service::import(DINKYCAL_DIR . 'samples/beispieldaten-schallwende.json', true)], 300);

        $_GET['tab']    = 'import';
        $_GET['report'] = $token;

        ob_start();
        (new ImportExportPage())->render();
        $mine = (string) ob_get_clean();

        $this->assertStringContainsString('Analysis: nothing was written', $mine);
        $this->assertStringContainsString('Events created', $mine);
        $this->assertStringContainsString('Download report (CSV)', $mine);
        $this->assertStringContainsString('value="import"', $mine, 'an analysis offers "Import now"');

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        ob_start();
        (new ImportExportPage())->render();
        $others = (string) ob_get_clean();

        $this->assertStringNotContainsString('Analysis: nothing was written', $others);
        unset($_GET['tab'], $_GET['report']);
        delete_transient('dinkycal_report_' . $token);
    }
}
