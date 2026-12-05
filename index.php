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

/**
 * Download a whole wiki as one zip.
 *
 * @package    report_wikidownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_wikidownload\local\archive;

$id = required_param('id', PARAM_INT);
$download = optional_param('download', 0, PARAM_BOOL);
$hidenames = optional_param('hidenames', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'wiki');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('report/wikidownload:view', $context);
require_capability('mod/wiki:viewpage', $context);

$url = new moodle_url('/report/wikidownload/index.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$title = get_string('downloadwiki', 'report_wikidownload');
$PAGE->set_title(format_string($cm->name) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);

$wiki = $DB->get_record('wiki', ['id' => $cm->instance], '*', MUST_EXIST);
$archive = new archive($wiki, $cm, (bool) $hidenames);

if ($download) {
    require_sesskey();
    core_php_time_limit::raise();
    raise_memory_limit(MEMORY_EXTRA);
    $path = $archive->write(make_request_directory());
    $archive->log_download();
    send_temp_file($path, clean_filename(format_string($cm->name, true, ['context' => $context])) . '.zip');
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$summary = $archive->summary();
if (!$summary->pages) {
    echo $OUTPUT->notification(get_string('nopages', 'report_wikidownload'), 'info', false);
} else {
    $key = $summary->subwikis > 1 ? 'summary' : 'summaryone';
    echo html_writer::tag('p', html_writer::tag('strong', get_string($key, 'report_wikidownload', (object) [
        'subwikis' => $summary->subwikis,
        'pages' => $summary->pages,
        'files' => $summary->files,
        'size' => display_size($summary->bytes),
    ])));
    echo html_writer::tag('p', get_string('intro', 'report_wikidownload'));
    $link = new moodle_url($url, ['download' => 1, 'sesskey' => sesskey()]);
    $buttons = html_writer::link($link, $OUTPUT->pix_icon('t/download', '') . ' ' .
        get_string('download', 'report_wikidownload'), ['class' => 'btn btn-primary']);
    if ($wiki->wikimode === 'individual' && $summary->subwikis > 1) {
        $buttons .= ' ' . html_writer::link(
            new moodle_url($link, ['hidenames' => 1]),
            get_string('downloadhidden', 'report_wikidownload'),
            ['class' => 'btn btn-secondary']
        );
    }
    echo html_writer::div($buttons);
    if ($wiki->wikimode === 'individual' && $summary->subwikis > 1) {
        echo html_writer::tag('p', get_string('hidenameshelp', 'report_wikidownload'), ['class' => 'text-muted mt-2']);
    }
}

echo $OUTPUT->footer();
