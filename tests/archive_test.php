<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace report_wikidownload;

use report_wikidownload\local\archive;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_wikidownload\local\archive::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_wikidownload\event\wiki_downloaded::class)]
/**
 * Tests for the wiki archive.
 *
 * @package    report_wikidownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_wikidownload\local\archive
 * @covers     \report_wikidownload\event\wiki_downloaded
 */
final class archive_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $teacher;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/wiki/locallib.php');
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * Create a wiki.
     *
     * @param array $options Module fields.
     * @return array [wiki record, cm_info]
     */
    private function wiki(array $options = []): array {
        $record = $this->getDataGenerator()->create_module('wiki', $options + [
            'course' => $this->course->id,
            'name' => 'Field guide',
            'wikimode' => 'collaborative',
            'defaultformat' => 'html',
            'firstpagetitle' => 'Home',
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($record->cmid);
        return [$record, $cm];
    }

    /**
     * Enrol a student.
     *
     * @param string $first First name.
     * @param string $last Last name.
     * @return \stdClass
     */
    private function student(string $first, string $last): \stdClass {
        return $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => $first, 'lastname' => $last]);
    }

    /**
     * Add a page.
     *
     * @param \stdClass $wiki Wiki.
     * @param string $title Title.
     * @param string $content Content.
     * @param array $options format, group, userid.
     * @return \stdClass Page record.
     */
    private function page(\stdClass $wiki, string $title, string $content, array $options = []): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_wiki');
        return $generator->create_page($wiki, ['title' => $title, 'content' => $content] + $options);
    }

    /**
     * Store a file in a subwiki's attachments.
     *
     * @param \cm_info $cm Course module.
     * @param int $subwikiid Subwiki id.
     * @param string $name File name.
     * @param string $content Content.
     */
    private function attach(\cm_info $cm, int $subwikiid, string $name, string $content = 'PNG'): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $cm->context->id,
            'component' => 'mod_wiki',
            'filearea' => 'attachments',
            'itemid' => $subwikiid,
            'filepath' => '/',
            'filename' => $name,
        ], $content);
    }

    /**
     * Sorted zip paths.
     *
     * @param archive $archive
     * @return string[]
     */
    private function paths(archive $archive): array {
        $paths = array_keys($archive->files());
        sort($paths);
        return $paths;
    }

    /**
     * Text content of an entry.
     *
     * @param archive $archive
     * @param string $path
     * @return string
     */
    private function html(archive $archive, string $path): string {
        $files = $archive->files();
        $this->assertArrayHasKey($path, $files);
        return $files[$path][0];
    }

    public function test_single_wiki_has_pages_index_all_pages_and_files_at_the_root(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $home = $this->page($wiki, 'Home', '<p>Start at [[Birds]].</p><img src="@@PLUGINFILE@@/owl.png" alt="Owl">');
        $this->page($wiki, 'Birds', '<p>Owls and herons.</p>');
        $this->attach($cm, $home->subwikiid, 'owl.png');

        $archive = new archive($wiki, $cm);
        $this->assertSame(['Birds.html', 'Home.html', 'all-pages.html', 'files/owl.png', 'index.html'], $this->paths($archive));
        $html = $this->html($archive, 'Home.html');
        $this->assertStringContainsString('href="Birds.html"', $html);
        $this->assertStringContainsString('src="files/owl.png"', $html);
        $this->assertStringNotContainsString('pluginfile.php', $html);
        $this->assertStringNotContainsString('view.php', $html);
        $index = $this->html($archive, 'index.html');
        $this->assertStringContainsString('href="Home.html"', $index);
        $this->assertStringContainsString('href="all-pages.html"', $index);
        $this->assertLessThan(strpos($index, 'Birds.html'), strpos($index, 'Home.html'), 'The first page comes first.');
    }

    public function test_creole_and_nwiki_images_and_links_are_local(): void {
        $this->setUser($this->teacher);
        $texts = ['creole' => '{{owl.png|Owl}} and [[Birds]]', 'nwiki' => '[[image:owl.png|Owl]] and [[Birds]]'];
        foreach ($texts as $format => $text) {
            [$wiki, $cm] = $this->wiki(['defaultformat' => $format, 'name' => $format]);
            $home = $this->page($wiki, 'Home', $text, ['format' => $format]);
            $this->page($wiki, 'Birds', 'Owls', ['format' => $format]);
            $this->attach($cm, $home->subwikiid, 'owl.png');

            $html = $this->html(new archive($wiki, $cm), 'Home.html');
            $this->assertStringContainsString('src="files/owl.png"', $html, $format);
            $this->assertStringContainsString('href="Birds.html"', $html, $format);
            $this->assertStringNotContainsString('pluginfile.php', $html, $format);
        }
    }

    public function test_links_to_missing_pages_become_text_and_edit_links_are_gone(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki(['defaultformat' => 'creole']);
        $this->page($wiki, 'Home', "= Habitats =\nSee [[Wetlands]].", ['format' => 'creole']);

        $html = $this->html(new archive($wiki, $cm), 'Home.html');
        $this->assertStringContainsString('Wetlands', $html);
        $this->assertStringNotContainsString('create.php', $html);
        $this->assertStringNotContainsString('edit.php', $html);
        $this->assertStringContainsString('Habitats', $html);
    }

    public function test_all_pages_file_links_inside_itself(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $this->page($wiki, 'Home', '<p>Go to [[Birds]].</p>');
        $birds = $this->page($wiki, 'Birds', '<p>Owls.</p>');

        $html = $this->html(new archive($wiki, $cm), 'all-pages.html');
        $this->assertStringContainsString('href="#page-' . $birds->id . '"', $html);
        $this->assertStringContainsString('id="page-' . $birds->id . '"', $html);
        $this->assertStringContainsString('Owls.', $html);
        $this->assertStringNotContainsString('Birds.html', $html);
    }

    public function test_all_pages_file_has_no_repeated_heading_anchors(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki(['defaultformat' => 'creole']);
        $this->page($wiki, 'Home', "= Birds =\nHerons.", ['format' => 'creole']);
        $this->page($wiki, 'Plants', "= Reeds =\nSedges.", ['format' => 'creole']);

        $archive = new archive($wiki, $cm);
        $this->assertStringContainsString('name="toc-1"', $this->html($archive, 'Home.html'));
        $this->assertStringNotContainsString('name="toc-', $this->html($archive, 'all-pages.html'));
        $this->assertStringContainsString('Reeds', $this->html($archive, 'all-pages.html'));
    }

    public function test_page_names_are_safe_and_unique(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $this->page($wiki, 'Home', '<p>[[Économie: notes?]] [[index]]</p>');
        $this->page($wiki, 'Économie: notes?', '<p>Money.</p>');
        $this->page($wiki, 'index', '<p>Not the contents page.</p>');

        $archive = new archive($wiki, $cm);
        $paths = $this->paths($archive);
        $this->assertContains('Économie notes.html', $paths);
        $this->assertContains('index (2).html', $paths);
        $this->assertStringContainsString('<p>Not the contents page.</p>', $this->html($archive, 'index (2).html'));
        $html = $this->html($archive, 'Home.html');
        $this->assertStringContainsString('href="%C3%89conomie%20notes.html"', $html);
        $this->assertStringContainsString('href="index%20%282%29.html"', $html);
    }

    public function test_individual_wikis_get_a_folder_per_student(): void {
        [$wiki, $cm] = $this->wiki(['wikimode' => 'individual']);
        foreach ([['Amira', 'Benali'], ['Tom', 'Hart']] as [$first, $last]) {
            $student = $this->getDataGenerator()->create_and_enrol(
                $this->course,
                'student',
                ['firstname' => $first, 'lastname' => $last]
            );
            $this->setUser($student);
            $this->page($wiki, 'Home', "<p>Notes by $first.</p>", ['userid' => $student->id]);
        }
        $this->setUser($this->teacher);

        $archive = new archive($wiki, $cm);
        $paths = $this->paths($archive);
        $this->assertContains('Benali Amira/Home.html', $paths);
        $this->assertContains('Hart Tom/index.html', $paths);
        $this->assertContains('index.html', $paths);
        $this->assertStringContainsString('href="Benali%20Amira/index.html"', $this->html($archive, 'index.html'));
        $this->assertSame(2, $archive->summary()->subwikis);
    }

    public function test_names_can_be_left_out(): void {
        [$wiki, $cm] = $this->wiki(['wikimode' => 'individual']);
        $student = $this->getDataGenerator()->create_and_enrol(
            $this->course,
            'student',
            ['firstname' => 'Amira', 'lastname' => 'Benali']
        );
        $this->setUser($student);
        $this->page($wiki, 'Home', '<p>My notes.</p>', ['userid' => $student->id]);
        $other = $this->student('Tom', 'Hart');
        $this->setUser($other);
        $this->page($wiki, 'Home', '<p>Mine.</p>', ['userid' => $other->id]);
        $this->setUser($this->teacher);

        $archive = new archive($wiki, $cm, true);
        $this->assertContains('Student 1/Home.html', $this->paths($archive));
        $all = implode('', array_map(fn($f) => is_array($f) ? $f[0] : '', $archive->files()));
        $this->assertStringNotContainsString('Benali', $all);
        $this->assertStringNotContainsString('Amira', $all);
        $this->assertStringNotContainsString('Hart', $all);
        $this->assertContains('Student 2/Home.html', $this->paths($archive));
    }

    public function test_wiki_of_a_student_who_left_is_kept(): void {
        [$wiki, $cm] = $this->wiki(['wikimode' => 'individual']);
        $student = $this->student('Ana', 'Left');
        $this->setUser($student);
        $this->page($wiki, 'Home', '<p>Old work.</p>', ['userid' => $student->id]);
        $enrol = enrol_get_plugin('manual');
        $instance = enrol_get_instances($this->course->id, true);
        $instance = reset($instance);
        $enrol->unenrol_user($instance, $student->id);
        $stays = $this->student('Bo', 'Stays');
        $this->setUser($stays);
        $this->page($wiki, 'Home', '<p>Current work.</p>', ['userid' => $stays->id]);
        $this->setUser($this->teacher);

        $this->assertContains('Left Ana/Home.html', $this->paths(new archive($wiki, $cm)));
    }

    public function test_a_student_only_gets_what_the_wiki_lets_them_see(): void {
        [$wiki, $cm] = $this->wiki(['wikimode' => 'individual']);
        $amira = $this->student('Amira', 'Benali');
        $tom = $this->student('Tom', 'Hart');
        foreach ([$amira, $tom] as $student) {
            $this->setUser($student);
            $this->page($wiki, 'Home', '<p>Notes.</p>', ['userid' => $student->id]);
        }

        $this->setUser($amira);
        $paths = $this->paths(new archive($wiki, $cm));
        $this->assertContains('Home.html', $paths);
        $this->assertSame(1, (new archive($wiki, $cm))->summary()->subwikis);
    }

    public function test_separate_groups_follow_the_wiki_rules(): void {
        [$wiki, $cm] = $this->wiki(['groupmode' => SEPARATEGROUPS]);
        $groups = [];
        foreach (['Group A', 'Group B'] as $name) {
            $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => $name]);
            $groups[$name] = $group;
            $this->setUser($this->teacher);
            $this->page($wiki, 'Home', "<p>$name notes.</p>", ['group' => $group->id]);
        }
        $marker = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $groups['Group A']->id, 'userid' => $student->id]);

        // Non-editing teachers can manage the wiki, and the wiki lets managers see every group.
        $this->setUser($marker);
        $paths = $this->paths(new archive($wiki, $cm));
        $this->assertContains('Group A/Home.html', $paths);
        $this->assertContains('Group B/Home.html', $paths);

        $this->setUser($student);
        $this->assertSame(['Home.html', 'all-pages.html', 'index.html'], $this->paths(new archive($wiki, $cm)));
    }

    public function test_subwikis_without_pages_are_left_out(): void {
        [$wiki, $cm] = $this->wiki(['wikimode' => 'individual']);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        wiki_add_subwiki($wiki->id, 0, $student->id);
        $this->setUser($this->teacher);

        $archive = new archive($wiki, $cm);
        $this->assertSame(0, $archive->summary()->subwikis);
        $this->assertSame(0, $archive->summary()->pages);
    }

    public function test_download_does_not_write_to_the_wiki(): void {
        global $DB;
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $page = $this->page($wiki, 'Home', '<p>Start.</p>');
        $before = $DB->get_record('wiki_pages', ['id' => $page->id]);
        $this->waitForSecond();

        (new archive($wiki, $cm))->files();

        $after = $DB->get_record('wiki_pages', ['id' => $page->id]);
        $this->assertEquals($before, $after);
    }

    public function test_summary_counts_without_building_pages(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $home = $this->page($wiki, 'Home', '<p>Start.</p>');
        $this->page($wiki, 'Birds', '<p>Owls.</p>');
        $this->attach($cm, $home->subwikiid, 'owl.png', str_repeat('x', 300));

        $summary = (new archive($wiki, $cm))->summary();
        $this->assertSame(1, $summary->subwikis);
        $this->assertSame(2, $summary->pages);
        $this->assertSame(1, $summary->files);
        $this->assertSame(300, $summary->bytes);
    }

    public function test_zip_file_holds_every_entry(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $this->page($wiki, 'Home', '<p>Start.</p>');

        $archive = new archive($wiki, $cm);
        $path = $archive->write(make_request_directory());
        $names = array_map(fn($f) => $f->pathname, get_file_packer('application/zip')->list_files($path));
        sort($names);
        $this->assertSame($this->paths($archive), $names);
    }

    public function test_download_is_logged(): void {
        $this->setUser($this->teacher);
        [$wiki, $cm] = $this->wiki();
        $this->page($wiki, 'Home', '<p>Start.</p>');
        $sink = $this->redirectEvents();

        (new archive($wiki, $cm))->log_download();

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(event\wiki_downloaded::class, $event);
        $this->assertEquals($cm->context, $event->get_context());
        $this->assertSame(1, $event->other['pages']);
        $this->assertSame(0, $event->other['hidenames']);
    }
}
