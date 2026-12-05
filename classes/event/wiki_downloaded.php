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

namespace report_wikidownload\event;

/**
 * A user downloaded a whole wiki.
 *
 * @property-read array $other {
 *      - int pages: how many pages the zip held.
 *      - int hidenames: 1 when student names were left out.
 * }
 * @package    report_wikidownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wiki_downloaded extends \core\event\base {
    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventwikidownloaded', 'report_wikidownload');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' downloaded {$this->other['pages']} pages " .
            "of the wiki with course module id '$this->contextinstanceid'.";
    }

    /**
     * Where to see it.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/report/wikidownload/index.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Check the data.
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_MODULE) {
            throw new \coding_exception('Context level must be CONTEXT_MODULE.');
        }
        if (!isset($this->other['pages']) || !isset($this->other['hidenames'])) {
            throw new \coding_exception('pages and hidenames must be set in other.');
        }
    }

    /**
     * Mapping of other for backup and restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
