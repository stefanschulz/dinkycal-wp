<?php

declare(strict_types=1);

use Dinkycal\WP\Admin\DuplicateAction;
use Dinkycal\WP\Frontend\Cards;
use Dinkycal\WP\Frontend\Renderer;
use Dinkycal\WP\Frontend\SingleRenderer;
use Dinkycal\WP\Migration;
use Dinkycal\WP\PostTypes\TagTaxonomy;
use Dinkycal\WP\Schema\JsonLd;
use Dinkycal\WP\Settings\Settings;
use Dinkycal\WP\Tags;
use Dinkycal\WP\PostTypes\EventPostType;
use Dinkycal\WP\Transfer\Exporter;
use Dinkycal\WP\Transfer\Posts;

/**
 * Tags replace the club flag: any number of tags per event, one of them stands for "club events".
 */
final class TagTest extends IntegrationTestCase
{
    public function set_up(): void
    {
        parent::set_up();

        $this->set_today('2026-12-01');
        update_option(Settings::OPTION, Settings::defaults());
    }

    public function tear_down(): void
    {
        remove_all_filters('dinkycal_today');

        parent::tear_down();
    }

    private function eventByTitle(string $title): WP_Post
    {
        foreach (Posts::all(EventPostType::NAME) as $post) {
            if (html_entity_decode($post->post_title, ENT_QUOTES | ENT_HTML5) === $title) {
                return $post;
            }
        }

        $this->fail('Event not found: ' . $title);
    }

    /** @return list<string> */
    private function titles_with(array $params): array
    {
        return $this->titles($params);
    }

    public function testTheTaxonomyIsRegisteredWithItsOwnCapabilities(): void
    {
        $taxonomy = get_taxonomy(TagTaxonomy::NAME);

        $this->assertNotFalse($taxonomy);
        $this->assertFalse($taxonomy->hierarchical);
        $this->assertTrue($taxonomy->show_in_rest);
        $this->assertSame('manage_dinkycal_tags', $taxonomy->cap->manage_terms);
        $this->assertContains('assign_dinkycal_tags', \Dinkycal\WP\Capabilities::all());
    }

    public function testTheClubTagIsCreatedOnce(): void
    {
        $first  = Tags::ensure_club_tag();
        $second = Tags::ensure_club_tag();

        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, $second);
        $this->assertSame('verein', get_term($first)->slug);
    }

    public function testClubIsAnOrdinaryTagThatCanBeSetAndRemoved(): void
    {
        $id = $this->create_event();

        $this->assertFalse(Tags::is_club($id));
        Tags::set_club($id, true);
        $this->assertTrue(Tags::is_club($id));
        Tags::set_club($id, false);
        $this->assertFalse(Tags::is_club($id));
    }

    public function testTheClubTagFollowsTheSetting(): void
    {
        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['club_tag' => 'member-event']));

        $id = $this->create_event(['club_event' => true]);

        $this->assertSame('member-event', Tags::club_slug());
        $this->assertTrue(has_term('member-event', TagTaxonomy::NAME, $id));
        $this->assertFalse(has_term('verein', TagTaxonomy::NAME, $id));
    }

    public function testTheOldFlagBecomesTheTag(): void
    {
        $flagged = $this->create_event([], ['post_title' => 'Flagged']);
        $other   = $this->create_event([], ['post_title' => 'Other']);
        $off     = $this->create_event([], ['post_title' => 'Off']);
        update_post_meta($flagged, Migration::CLUB_FLAG_META, '1');
        update_post_meta($off, Migration::CLUB_FLAG_META, '0');

        $this->assertSame(1, Migration::club_flag_to_tag());

        $this->assertTrue(Tags::is_club($flagged));
        $this->assertFalse(Tags::is_club($other));
        $this->assertFalse(Tags::is_club($off));
        $this->assertSame('', (string) get_post_meta($flagged, Migration::CLUB_FLAG_META, true), 'the flag is gone');
        $this->assertSame(0, Migration::club_flag_to_tag(), 'running it again changes nothing');
    }

    public function testQueryByClubNonClubAndTag(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'club_event' => true, 'tags' => ['open-air']], ['post_title' => 'Club open air']);
        $this->create_event(['date_from' => '2026-12-06', 'tags' => ['open-air']], ['post_title' => 'Open air']);
        $this->create_event(['date_from' => '2026-12-07'], ['post_title' => 'Plain']);

        $this->assertSame(['Club open air'], $this->titles_with(['club' => true]));
        $this->assertSame(['Open air', 'Plain'], $this->titles_with(['non_club' => true]));
        $this->assertSame(['Club open air', 'Open air'], $this->titles_with(['tag' => 'open-air']));
        $this->assertSame(['Club open air'], $this->titles_with(['tag' => 'open-air', 'club' => true]));
        $this->assertSame([], $this->titles_with(['tag' => 'no-such-tag']));
        $this->assertCount(3, $this->titles_with(['tag' => '']), 'an empty tag filter is no filter');
    }

    public function testTagAndCategoryFiltersCombine(): void
    {
        $term = (int) term_exists('konzerte', \Dinkycal\WP\PostTypes\CategoryTaxonomy::NAME)['term_id'];
        $a    = $this->create_event(['date_from' => '2026-12-05', 'tags' => ['open-air']], ['post_title' => 'A']);
        $this->create_event(['date_from' => '2026-12-06', 'tags' => ['open-air']], ['post_title' => 'B']);
        wp_set_object_terms($a, [$term], \Dinkycal\WP\PostTypes\CategoryTaxonomy::NAME);

        $this->assertSame(['A'], $this->titles_with(['tag' => 'open-air', 'category' => 'konzerte']));
    }

    public function testListsAndShortcodesFilterByTag(): void
    {
        $this->create_event(['date_from' => '2026-12-05', 'tags' => ['open-air']], ['post_title' => 'Outside']);
        $this->create_event(['date_from' => '2026-12-06'], ['post_title' => 'Inside']);

        $html = do_shortcode('[dinkycal_events tag="open-air"]');

        $this->assertStringContainsString('Outside', $html);
        $this->assertStringNotContainsString('Inside', $html);
        $this->assertStringContainsString('Outside', do_shortcode('[dinkycal_next_event tag="open-air"]'));
        $this->assertStringNotContainsString('<script>', Renderer::events(['tag' => '"><script>']), 'a bad tag value is ignored, never printed');
    }

    public function testPillsShowTheTagsClubFirstAndAtMostThreeInLists(): void
    {
        $id = $this->create_event(['date_from' => '2026-12-05', 'tags' => ['zebra', 'alpha', 'beta', 'gamma'], 'club_event' => true], ['post_title' => 'Tagged']);

        $card = Cards::event($id);

        $this->assertSame(3, substr_count($card, 'dinkycal-badge--tag '), 'three pills at most');
        $this->assertLessThan(strpos($card, 'Alpha') ?: PHP_INT_MAX, (int) strpos($card, 'dinkycal-badge--club'), 'the club tag comes first');
        $this->assertStringContainsString('dinkycal-badge--tag-verein', $card);

        $single = SingleRenderer::render(get_post($id));

        $this->assertSame(5, substr_count($single, 'dinkycal-badge--tag '), 'the detail page shows all tags');
        $this->assertStringContainsString('dinkycal-event--club', $single);
    }

    public function testAPillLeadsToTheListThatHoldsTheEvent(): void
    {
        $url = static fn (int $event): string => \Dinkycal\WP\Tags::of_event($event)[0]['url'];

        $past   = $this->create_event(['date_from' => '2020-01-01', 'tags' => ['zeitraum']]);
        $coming = $this->create_event(['date_from' => '2027-01-01', 'tags' => ['zeitraum']]);

        $this->assertStringContainsString('ansicht=archiv', $url($past));
        $this->assertStringNotContainsString('ansicht=', $url($coming));

        update_option(Settings::OPTION, array_merge(Settings::defaults(), ['default_scope' => 'past']));

        $this->assertStringNotContainsString('ansicht=', $url($past));
        $this->assertStringContainsString('ansicht=kommend', $url($coming));
    }

    public function testOrganizerOnlyForTheClubTag(): void
    {
        $club = $this->create_event(['club_event' => true]);
        $open = $this->create_event(['tags' => ['open-air']]);

        $this->assertArrayHasKey('organizer', JsonLd::build(get_post($club)));
        $this->assertArrayNotHasKey('organizer', JsonLd::build(get_post($open)));
    }

    public function testDuplicateCopiesTheTags(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $source = $this->create_event(['tags' => ['open-air'], 'club_event' => true]);

        $copy = DuplicateAction::duplicate($source);

        $this->assertTrue(has_term('open-air', TagTaxonomy::NAME, $copy));
        $this->assertTrue(Tags::is_club($copy));
    }

    public function testExportListsTagsAndTagIdsAndKeepsTheOldClubInformation(): void
    {
        $this->create_event(['tags' => ['open-air'], 'club_event' => true], ['post_title' => 'Both']);

        $data = (new Exporter(true))->build_data();
        $row  = array_column($data['events'], null, 'title')['Both'];

        $this->assertEqualsCanonicalizing(['open-air', 'verein'], array_column($data['tags'], 'alias'));
        $this->assertCount(2, $row['tag_ids']);
        $this->assertTrue($row['ext']['club_event'], 'older versions still read the flag');
        $this->assertNotNull($row['category_id'], 'compatibility mode: the club category for DinkyCal (Joomla)');
    }

    public function testImportCreatesTagsAndAssignsThem(): void
    {
        $document         = $this->export_document([
            $this->export_event(1, ['title' => 'Tagged', 'tag_ids' => [5, 6]]),
            $this->export_event(2, ['title' => 'Untagged']),
        ]);
        $document['tags'] = [
            ['id' => 5, 'title' => 'Open air', 'alias' => 'open-air', 'description' => ''],
            ['id' => 6, 'title' => 'Club', 'alias' => 'verein', 'description' => ''],
        ];

        $dry = $this->import_document($document, true);
        $this->assertSame(2, $dry['tags_created'] + $dry['tags_reused']);
        $this->assertNull(term_exists('open-air', TagTaxonomy::NAME), 'a dry run writes nothing');

        $result = $this->import_document($document);

        $this->assertGreaterThanOrEqual(1, $result['tags_created']);
        $tagged = $this->eventByTitle('Tagged');
        $this->assertTrue(has_term('open-air', TagTaxonomy::NAME, $tagged->ID));
        $this->assertTrue(Tags::is_club($tagged->ID));
        $this->assertSame([], wp_get_object_terms($this->eventByTitle('Untagged')->ID, TagTaxonomy::NAME, ['fields' => 'ids']));

        $again = $this->import_document($document);
        $this->assertSame(0, $again['tags_created']);
        $this->assertSame(2, $again['tags_reused']);
    }

    public function testOlderFilesWithoutATagsSectionStillWork(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Old plain']),
            $this->export_event(2, ['title' => 'Old club', 'ext' => ['club_event' => true]]),
        ]));

        $this->assertFalse(Tags::is_club($this->eventByTitle('Old plain')->ID));
        $this->assertTrue(Tags::is_club($this->eventByTitle('Old club')->ID), 'ext.club_event becomes the club tag');
    }

    public function testBadTagRecordsAreSkippedWithoutHarm(): void
    {
        $document         = $this->export_document([$this->export_event(1, ['title' => 'With bad tag', 'tag_ids' => [1, 99, 'x']])]);
        $document['tags'] = [['id' => 1, 'title' => '!!!', 'alias' => '', 'description' => ''], 'not a record'];

        $result = $this->import_document($document);

        $this->assertSame(1, $result['events_created']);
        $this->assertSame([], wp_get_object_terms($this->eventByTitle('With bad tag')->ID, TagTaxonomy::NAME, ['fields' => 'ids']));
    }

    public function testAnUpdateGrantsNewCapabilitiesAndMigratesTheFlag(): void
    {
        $role = get_role('administrator');
        $role->remove_cap('assign_dinkycal_tags');
        $id = $this->create_event([], ['post_title' => 'Old flag']);
        update_post_meta($id, Migration::CLUB_FLAG_META, '1');
        update_option(\Dinkycal\WP\Plugin::DB_VERSION_OPTION, '0.10.0');

        (new \Dinkycal\WP\Plugin())->maybe_upgrade();

        $this->assertTrue(get_role('administrator')->has_cap('assign_dinkycal_tags'));
        $this->assertTrue(Tags::is_club($id));
        $this->assertSame(DINKYCAL_VERSION, get_option(\Dinkycal\WP\Plugin::DB_VERSION_OPTION));
    }

    public function testUnknownTagReferencesAreReportedAndSkipped(): void
    {
        $document         = $this->export_document([$this->export_event(1, ['title' => 'Dangling', 'tag_ids' => [1, 42]])]);
        $document['tags'] = [['id' => 1, 'title' => 'Open air', 'alias' => 'open-air', 'description' => '']];

        $result = $this->import_document($document);

        $this->assertArrayHasKey('tag_unknown', $result['warnings']);
        $this->assertTrue(has_term('open-air', TagTaxonomy::NAME, $this->eventByTitle('Dangling')->ID));
    }

    public function testTourKeysOfTheSharedFormatSurviveTheImport(): void
    {
        $this->import_document($this->export_document([
            $this->export_event(1, ['title' => 'Tour A', 'tour' => 'Abc123xyz', 'date_from' => '2027-02-01', 'date_to' => '2027-02-01']),
            $this->export_event(2, ['title' => 'Tour B', 'tour' => 'Abc123xyz', 'date_from' => '2027-02-02', 'date_to' => '2027-02-02']),
        ]));

        $this->assertSame('Abc123xyz', \Dinkycal\WP\Meta\EventMeta::get($this->eventByTitle('Tour A')->ID)['tour']);
        $this->assertSame(2, \Dinkycal\WP\Tours\Tours::count('Abc123xyz'));
    }
}
