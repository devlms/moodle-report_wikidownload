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
 * Navigation hooks.
 *
 * @package    report_wikidownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Download wiki" to a wiki's menu.
 *
 * @param navigation_node $navigation
 * @param cm_info|stdClass $cm
 */
function report_wikidownload_extend_navigation_module($navigation, $cm) {
    if ($cm->modname !== 'wiki') {
        return;
    }
    $context = context_module::instance($cm->id);
    if (has_all_capabilities(['report/wikidownload:view', 'mod/wiki:viewpage'], $context)) {
        $navigation->add(
            get_string('downloadwiki', 'report_wikidownload'),
            new moodle_url('/report/wikidownload/index.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'report_wikidownload',
            new pix_icon('t/download', '')
        );
    }
}
