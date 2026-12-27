<?php

declare(strict_types=1);

use Dinkycal\WP\Frontend\Archive;
use Dinkycal\WP\Frontend\Renderer;
use Dinkycal\WP\PostTypes\CategoryTaxonomy;
use Dinkycal\WP\Settings\Settings;

/**
 * M3: the archive page - main query, templates, robots.
 */
final class ArchiveTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option(Settings::OPTION, Settings::defaults());
        (new Archive())->register();
    }

    public function tear_down(): void
    {
        $_GET = [];
        $_REQUEST = [];
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    /** @return string[] titles of the main query */
    private function visit(string $query = ''): array
    {
        $this->go_to(home_url('/?post_type=dinkycal_event' . $query));

        global $wp_query;

        return array_map(static fn ($post) => $post->post_title, $wp_query->posts);
    }

    public function testArchiveListsUpcomingEventsAscendingByDefault(): void
    {
        $this->create_event(['date_from' => '2026-12-20'], ['post_title' => 'Later']);
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Sooner']);
        $this->create_event(['date_from' => '2026-11-05'], ['post_title' => 'Past']);
        $this->create_event(['date_from' => '2026-12-10'], ['post_title' => 'Draft', 'post_status' => 'draft']);

        $this->assertSame(['Sooner', 'Later'], $this->visit());
    }

    public function testArchiveViewAndFilterParameters(): void
    {
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $a    = $this->create_event(['date_from' => '2026-12-05', 'club_event' => true, 'location' => 'Lunaar'], ['post_title' => 'Club']);
        wp_set_object_terms($a, [$term], CategoryTaxonomy::NAME);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Other']);
        $this->create_event(['date_from' => '2026-11-01'], ['post_title' => 'Old 1']);
        $this->create_event(['date_from' => '2026-11-20'], ['post_title' => 'Old 2']);

        $this->assertSame(['Old 2', 'Old 1'], $this->visit('&ansicht=archiv'));
        $this->assertSame(['Club', 'Other'], $this->visit('&ansicht=kommend'));
        $this->assertSame(['Club'], $this->visit('&verein=1'));
        $this->assertSame(['Club'], $this->visit('&kategorie=verein'));
        $this->assertSame(['Club'], $this->visit('&q=lunaar'));
        $this->assertSame(['Other'], $this->visit('&von=2026-12-06&bis=2026-12-31'));
        $this->assertSame(['Club', 'Other'], $this->visit('&von=garbage&bis=2026-99-99&seite=-1'));
    }

    public function testTagFilterAndTermPagesListEventsByEventDate(): void
    {
        $this->create_event(['date_from' => '2026-12-20', 'tags' => ['open-air']], ['post_title' => 'Later']);
        $this->categorise($this->create_event(['date_from' => '2026-12-05', 'tags' => ['open-air']], ['post_title' => 'Sooner']), 'verein');
        $this->create_event(['date_from' => '2026-11-05', 'tags' => ['open-air']], ['post_title' => 'Past']);
        $this->create_event(['date_from' => '2026-12-10'], ['post_title' => 'Untagged']);

        $this->assertSame(['Sooner', 'Later'], $this->visit('&schlagwort=open-air'));
        $this->assertSame(['Sooner', 'Later'], $this->visit_url('/?dinkycal_tag=open-air'));
        $this->assertSame(['Past'], $this->visit_url('/?dinkycal_tag=open-air&ansicht=archiv'));
        $this->assertSame(['Sooner'], $this->visit_url('/?dinkycal_category=verein'));

        // Another category or tag chosen on a term page: the term of the page stays.
        $this->assertSame(['Sooner', 'Later'], $this->visit_url('/?dinkycal_tag=open-air&schlagwort=other'));
    }

    public function testTermPagesUseTheArchiveTemplate(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'tags' => ['open-air']]);
        $this->go_to(home_url('/?dinkycal_tag=open-air'));

        $templates = apply_filters('taxonomy_template_hierarchy', ['taxonomy-dinkycal_tag-open-air.php', 'taxonomy-dinkycal_tag.php', 'taxonomy.php']);

        $this->assertSame(
            ['taxonomy-dinkycal_tag-open-air.php', 'taxonomy-dinkycal_tag.php', 'archive-dinkycal_event.php', 'taxonomy.php'],
            $templates
        );

        $html = Renderer::archive();
        $this->assertStringContainsString('<option value="open-air" selected', $html);
    }

    /** @return string[] titles of the main query */
    private function visit_url(string $path): array
    {
        $this->go_to(home_url($path));

        global $wp_query;

        return array_map(static fn ($post) => $post->post_title, $wp_query->posts);
    }

    public function testDefaultScopeSettingAppliesWhenTheUrlNamesNone(): void
    {
        $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Upcoming']);
        $this->create_event(['date_from' => '2026-11-05'], ['post_title' => 'Past']);

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['default_scope' => 'past']));

        $this->assertSame(['Past'], $this->visit());
        $this->assertSame(['Upcoming'], $this->visit('&ansicht=kommend'));
    }

    public function testPerPageSettingAndPagingParameter(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->create_event(['date_from' => '2026-12-0' . $i], ['post_title' => 'E' . $i]);
        }

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['per_page' => 2]));

        $this->assertSame(['E1', 'E2'], $this->visit());
        $this->assertSame(['E3', 'E4'], $this->visit('&seite=2'));
        $this->assertSame(['E5'], $this->visit('&seite=3'));
    }

    public function testRenderedArchiveUsesTheMainQueryAndKeepsFilters(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'club_event' => true, 'location' => 'Lunaar'], ['post_title' => 'Club']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Other']);

        $this->visit('&verein=1');
        $html = Renderer::archive();

        $this->assertStringContainsString('Club', $html);
        $this->assertStringNotContainsString('Other', $html);
        $this->assertStringContainsString('dinkycal-chips', $html);
        $this->assertStringContainsString('dinkycal-filter', $html);
        $this->assertStringContainsString('name="q"', $html, 'search field follows the setting');

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['show_search' => false]));
        $this->visit();
        $this->assertStringNotContainsString('name="q"', Renderer::archive());
    }

    public function testArchiveBlockUsesTheMainQuery(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'club_event' => true, 'location' => 'Lunaar'], ['post_title' => 'Club']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Other']);

        $this->visit('&verein=1');

        $html = do_blocks('<!-- wp:dinkycal/events {"archive":true} /-->');

        $this->assertStringContainsString('Club', $html);
        $this->assertStringNotContainsString('Other', $html);
        $this->assertStringContainsString('dinkycal-chips', $html, 'the archive block shows the filters');
        $this->assertStringContainsString('dinkycal-filter', $html);
        $this->assertStringContainsString('dinkycal-month-heading', $html, 'grouping follows the setting');
    }

    public function testCategoryArchiveIsFilteredByTheTerm(): void
    {
        $term = (int) term_exists('verein', CategoryTaxonomy::NAME)['term_id'];
        $a    = $this->create_event(['date_from' => '2026-12-05'], ['post_title' => 'Club']);
        wp_set_object_terms($a, [$term], CategoryTaxonomy::NAME);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Other']);

        $this->go_to(get_term_link($term, CategoryTaxonomy::NAME));

        global $wp_query;

        $this->assertSame(['Club'], array_map(static fn ($p) => $p->post_title, $wp_query->posts));
    }

    public function testFilteredResultsAreNoindex(): void
    {
        $this->visit('&q=jazz');
        $this->assertArrayHasKey('noindex', (new Archive())->robots(['index' => true, 'follow' => true]));

        $this->visit('&von=2026-12-01');
        $this->assertArrayHasKey('noindex', (new Archive())->robots(['index' => true]));

        $this->visit('&verein=1&ansicht=archiv');
        $this->assertSame(['index' => true], (new Archive())->robots(['index' => true]));

        $this->visit();
        $this->assertSame(['index' => true], (new Archive())->robots(['index' => true]));
    }

    public function testBlockTemplateIsRegisteredForBlockThemes(): void
    {
        $this->assertTrue(\WP_Block_Templates_Registry::get_instance()->is_registered('dinkycal//' . Archive::TEMPLATE_SLUG));

        $template = \WP_Block_Templates_Registry::get_instance()->get_registered('dinkycal//' . Archive::TEMPLATE_SLUG);

        $this->assertNotNull($template);
        $this->assertStringContainsString('wp:dinkycal/events {"archive":true}', $template->content);
    }

    public function testClassicThemesFallBackToThePluginTemplate(): void
    {
        $this->visit();

        $this->assertFalse(wp_is_block_theme(), 'the test theme is a classic theme');

        $path = (new Archive())->classic_template('/theme/index.php');

        $this->assertStringEndsWith('templates/archive-template.php', str_replace('\\', '/', $path));
    }

    public function testOtherPagesKeepTheirTemplate(): void
    {
        $this->go_to(home_url('/'));

        $this->assertSame('/theme/index.php', (new Archive())->classic_template('/theme/index.php'));
    }
}
