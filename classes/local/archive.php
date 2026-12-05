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

namespace report_wikidownload\local;

use core_text;
use stored_file;

/**
 * A wiki as zip entries: for each subwiki a folder of web pages, a contents page,
 * every page in one file, and the attached files.
 *
 * @package    report_wikidownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class archive {
    /** @var int Longest file or folder name, in characters, before a number for duplicates. */
    public const MAX_NAME = 100;

    /** @var \stdClass Wiki record. */
    private $wiki;
    /** @var \cm_info Course module. */
    private $cm;
    /** @var bool Whether student names are left out. */
    private $hidenames;
    /** @var array|null Subwikis the user may download, with a label. */
    private $subwikis = null;
    /** @var array|null Zip entries. */
    private $entries = null;

    /**
     * Constructor.
     *
     * @param \stdClass $wiki Wiki record.
     * @param \cm_info $cm Its course module.
     * @param bool $hidenames Number individual wikis instead of naming them.
     */
    public function __construct(\stdClass $wiki, \cm_info $cm, bool $hidenames = false) {
        global $CFG;
        require_once($CFG->dirroot . '/mod/wiki/locallib.php');
        $this->wiki = $wiki;
        $this->cm = $cm;
        $this->hidenames = $hidenames;
    }

    /**
     * Subwikis with pages that the current user may view, as the wiki itself decides.
     * Every stored subwiki is checked, so wikis of students who left the course are kept.
     *
     * @return \stdClass[] Subwiki records with a label.
     */
    public function subwikis(): array {
        global $DB;
        if ($this->subwikis !== null) {
            return $this->subwikis;
        }
        $records = $DB->get_records_sql(
            "SELECT s.*
               FROM {wiki_subwikis} s
              WHERE s.wikiid = :wikiid
                AND EXISTS (SELECT 1 FROM {wiki_pages} p WHERE p.subwikiid = s.id)
           ORDER BY s.id",
            ['wikiid' => $this->wiki->id]
        );
        $visible = [];
        $n = 0;
        foreach ($records as $subwiki) {
            if (!wiki_user_can_view($subwiki, $this->wiki)) {
                continue;
            }
            $subwiki->label = $this->label($subwiki, ++$n);
            $visible[$subwiki->id] = $subwiki;
        }
        if (!$this->hidenames || $this->wiki->wikimode !== 'individual') {
            \core_collator::asort_objects_by_property($visible, 'label', \core_collator::SORT_NATURAL);
        }
        return $this->subwikis = $visible;
    }

    /**
     * Counts for the page, without building anything.
     *
     * @return \stdClass subwikis, pages, files, bytes
     */
    public function summary(): \stdClass {
        global $DB;
        $ids = array_keys($this->subwikis());
        $summary = (object) ['subwikis' => count($ids), 'pages' => 0, 'files' => 0, 'bytes' => 0];
        if (!$ids) {
            return $summary;
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $summary->pages = $DB->count_records_select('wiki_pages', "subwikiid $in", $params);
        $params += ['contextid' => $this->cm->context->id, 'dot' => '.'];
        $files = $DB->get_record_sql(
            "SELECT COUNT(1) AS files, COALESCE(SUM(filesize), 0) AS bytes
               FROM {files}
              WHERE contextid = :contextid AND component = 'mod_wiki' AND filearea = 'attachments'
                AND itemid $in AND filename <> :dot",
            $params
        );
        $summary->files = (int) $files->files;
        $summary->bytes = (int) $files->bytes;
        return $summary;
    }

    /**
     * The zip entries, in the form zip_packer takes: path => stored_file or [string content].
     *
     * @return array
     */
    public function files(): array {
        if ($this->entries !== null) {
            return $this->entries;
        }
        $this->entries = [];
        $subwikis = $this->subwikis();
        if (count($subwikis) === 1) {
            $this->add_subwiki(reset($subwikis), '');
            return $this->entries;
        }
        $used = [];
        $links = '';
        foreach ($subwikis as $subwiki) {
            $folder = self::unique_name($subwiki->label, $used);
            $this->add_subwiki($subwiki, $folder . '/');
            $links .= '<li><a href="' . rawurlencode($folder) . '/index.html">' . s($subwiki->label) . '</a></li>';
        }
        $this->entries['index.html'] = [$this->document(format_string($this->wiki->name), '<ul>' . $links . '</ul>', '')];
        return $this->entries;
    }

    /**
     * Write the zip into a directory.
     *
     * @param string $dir Directory, for example from make_request_directory().
     * @return string Path of the zip.
     */
    public function write(string $dir): string {
        $path = $dir . '/wiki-' . $this->cm->id . '.zip';
        if (!get_file_packer('application/zip')->archive_to_pathname($this->files(), $path)) {
            throw new \moodle_exception('cannotcreatezipfile', 'error');
        }
        return $path;
    }

    /**
     * Record the download in the logs.
     */
    public function log_download(): void {
        \report_wikidownload\event\wiki_downloaded::create([
            'context' => $this->cm->context,
            'other' => ['pages' => $this->summary()->pages, 'hidenames' => (int) $this->hidenames],
        ])->trigger();
    }

    /**
     * Folder label of a subwiki.
     *
     * @param \stdClass $subwiki Subwiki record.
     * @param int $n Its number, for hidden names.
     * @return string
     */
    private function label(\stdClass $subwiki, int $n): string {
        global $DB;
        $group = $subwiki->groupid ? groups_get_group_name($subwiki->groupid) : '';
        if ($subwiki->userid) {
            if ($this->hidenames) {
                return get_string('studentnumber', 'report_wikidownload', $n);
            }
            $user = $DB->get_record('user', ['id' => $subwiki->userid], 'id, firstname, lastname', IGNORE_MISSING);
            $name = $user ? trim($user->lastname . ' ' . $user->firstname) : get_string('studentnumber', 'report_wikidownload', $n);
            return $group ? $name . ' - ' . $group : $name;
        }
        return $group ?: get_string('allparticipants', 'report_wikidownload');
    }

    /**
     * Add one subwiki's pages, contents, all-pages file and attachments.
     *
     * @param \stdClass $subwiki Subwiki record.
     * @param string $prefix Folder in the zip, with a trailing slash, or ''.
     */
    private function add_subwiki(\stdClass $subwiki, string $prefix): void {
        global $DB;
        $pages = $DB->get_records('wiki_pages', ['subwikiid' => $subwiki->id], 'id', 'id, title');
        // The wiki's first page leads, the rest follow by title.
        \core_collator::asort_objects_by_property($pages, 'title', \core_collator::SORT_NATURAL);
        foreach ($pages as $id => $page) {
            if ($page->title === $this->wiki->firstpagetitle) {
                $pages = [$id => $page] + $pages;
                break;
            }
        }
        // File names first, so every link can point at its page.
        $used = ['index.html' => true, 'all-pages.html' => true];
        $names = [];
        foreach ($pages as $page) {
            $names[$page->id] = self::unique_name($page->title, $used, '.html');
        }
        $title = format_string($this->wiki->name);
        if ($prefix !== '') {
            $title .= ': ' . $subwiki->label;
        }
        $contents = '';
        $all = '';
        foreach ($pages as $page) {
            $parsed = $this->parse($page, $subwiki);
            $pagetitle = s($page->title);
            $file = $names[$page->id] . '.html';
            $body = '<h1>' . $pagetitle . '</h1>' . $this->local($parsed['toc'] . $parsed['parsed_text'], $names, $subwiki, false);
            $this->entries[$prefix . $file] = [$this->document($pagetitle, $body, 'index.html')];
            $contents .= '<li><a href="' . rawurlencode($file) . '">' . $pagetitle . '</a></li>';
            $all .= '<section id="page-' . $page->id . '"><h2>' . $pagetitle . '</h2>'
                . $this->local($parsed['parsed_text'], $names, $subwiki, true) . '</section>';
        }
        $intro = '<p><a href="all-pages.html">' . get_string('allpages', 'report_wikidownload') . '</a>: '
            . get_string('allpageshelp', 'report_wikidownload') . '</p>';
        $this->entries[$prefix . 'index.html'] = [$this->document(
            $title,
            $intro . '<h2>' . get_string('contents', 'report_wikidownload') . '</h2><ul>' . $contents . '</ul>',
            ''
        )];
        $this->entries[$prefix . 'all-pages.html'] = [$this->document($title, $all, 'index.html')];

        $files = get_file_storage()->get_area_files(
            $this->cm->context->id,
            'mod_wiki',
            'attachments',
            $subwiki->id,
            'filepath, filename',
            false
        );
        foreach ($files as $file) {
            $this->entries[$prefix . 'files' . $file->get_filepath() . $file->get_filename()] = $file;
        }
    }

    /**
     * Render a page the way the wiki's printer-friendly view does, without the edit links
     * and without writing anything back to the wiki.
     *
     * @param \stdClass $page Page record.
     * @param \stdClass $subwiki Subwiki record.
     * @return array toc and parsed_text
     */
    private function parse(\stdClass $page, \stdClass $subwiki): array {
        $version = wiki_get_current_version($page->id);
        if (!$version) {
            return ['toc' => '', 'parsed_text' => ''];
        }
        $parsed = wiki_parse_content(
            $version->contentformat,
            $version->content,
            ['swid' => $subwiki->id, 'pageid' => $page->id, 'pretty_print' => true]
        );
        return ['toc' => $parsed['toc'] ?? '', 'parsed_text' => $parsed['parsed_text'] ?? ''];
    }

    /**
     * Point page links and files at the copies in the zip.
     *
     * @param string $html Parsed page.
     * @param string[] $names File name (without .html) by page id.
     * @param \stdClass $subwiki Subwiki record.
     * @param bool $inpage Link to anchors in the all-pages file instead of page files.
     * @return string Cleaned HTML.
     */
    private function local(string $html, array $names, \stdClass $subwiki, bool $inpage): string {
        $html = str_replace('@@PLUGINFILE@@/', 'files/', $html);
        if ($inpage) {
            // Every page numbers its headings from toc-1, so in one file they would clash.
            $html = preg_replace('#<a name="toc-\d+"></a>#', '', $html);
        }
        $base = preg_quote('/mod_wiki/attachments/' . $subwiki->id . '/', '#');
        $html = preg_replace('#[^"\'\s]*pluginfile\.php(?:\?file=)?/' . $this->cm->context->id . $base . '#', 'files/', $html);
        $html = preg_replace_callback(
            '#<a\b([^>]*?)href="([^"]*)"([^>]*)>(.*?)</a>#is',
            function (array $m) use ($names, $inpage): string {
                $href = html_entity_decode($m[2], ENT_QUOTES);
                if (preg_match('#/mod/wiki/view\.php\?pageid=(\d+)#', $href, $id) && isset($names[$id[1]])) {
                    $target = $inpage ? '#page-' . $id[1] : rawurlencode($names[$id[1]] . '.html');
                    return '<a' . $m[1] . 'href="' . $target . '"' . $m[3] . '>' . $m[4] . '</a>';
                }
                if (preg_match('#/mod/wiki/[a-z]+\.php#', $href)) {
                    // A page that does not exist yet, or another wiki screen: keep the words only.
                    return $m[4];
                }
                return $m[0];
            },
            $html
        );
        return format_text($html, FORMAT_HTML, ['context' => $this->cm->context, 'filter' => false,
            'para' => false, 'allowid' => true]);
    }

    /**
     * A standalone web page.
     *
     * @param string $title Escaped title.
     * @param string $body Body HTML.
     * @param string $back Link to the contents page, or '' for none.
     * @return string
     */
    private function document(string $title, string $body, string $back): string {
        $nav = $back === '' ? '' : '<nav><a href="' . $back . '">' . get_string('contents', 'report_wikidownload') . '</a></nav>';
        return '<!DOCTYPE html><html lang="' . s(current_language()) . '"><head><meta charset="utf-8">'
            . '<title>' . $title . '</title><style>body{font-family:sans-serif;max-width:46em;margin:2em auto;'
            . 'padding:0 1em;line-height:1.5}img{max-width:100%;height:auto}table{border-collapse:collapse}'
            . 'td,th{border:1px solid #999;padding:.25em .5em}section{margin-bottom:2em}'
            . '@media print{nav{display:none}section{break-after:page}}</style></head><body>'
            . $nav . ($back === '' ? '<h1>' . $title . '</h1>' : '') . $body . '</body></html>';
    }

    /**
     * A safe file or folder name, unique in a set (ignoring case).
     *
     * @param string $name Wanted name.
     * @param array $used Names taken, with their suffix, updated.
     * @param string $suffix Added after the name, for example '.html'.
     * @return string The name without the suffix.
     */
    public static function unique_name(string $name, array &$used, string $suffix = ''): string {
        // Characters Windows refuses in names become spaces, then core cleans the rest.
        $name = preg_replace('#[/\\\\:*?"<>|]+#', ' ', strip_tags($name));
        $name = trim(preg_replace('/\s+/u', ' ', clean_filename($name)), ' .');
        $name = core_text::substr($name, 0, self::MAX_NAME);
        if ($name === '') {
            $name = 'Page';
        }
        $candidate = $name;
        $i = 2;
        while (isset($used[core_text::strtolower($candidate . $suffix)])) {
            $candidate = $name . ' (' . $i++ . ')';
        }
        $used[core_text::strtolower($candidate . $suffix)] = true;
        return $candidate;
    }
}
