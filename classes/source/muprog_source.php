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
 * MuTMS Programs (tool_muprog) curriculum source adapter.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport\source;

use report_programreport\program_helper;
use stdClass;

/**
 * Curriculum source implementation for MuTMS Programs.
 */
class muprog_source implements curriculum_source {
    /** @var bool|null Cached availability status. */
    private static ?bool $available = null;

    /**
     * Return source prefix.
     *
     * @return string
     */
    public function get_type(): string {
        return 'muprog';
    }

    /**
     * Check whether tool_muprog tables are present.
     *
     * @return bool
     */
    public function is_available(): bool {
        global $DB;

        if (self::$available === null) {
            $dbman = $DB->get_manager();
            self::$available = $dbman->table_exists('tool_muprog_program') &&
                $dbman->table_exists('tool_muprog_allocation') &&
                $dbman->table_exists('tool_muprog_item');
        }

        return self::$available;
    }

    /**
     * Reset cached availability flag.
     *
     * @return void
     */
    public function reset_cache(): void {
        self::$available = null;
    }

    /**
     * Parse positive integer ID from composite key.
     *
     * @param string $key Composite key.
     * @return int
     */
    private function parse_id(string $key): int {
        if (strpos($key, 'muprog_') !== 0) {
            return 0;
        }
        $id = (int)substr($key, 7);
        return $id > 0 ? $id : 0;
    }

    /**
     * List all active non-archived MuTMS programs.
     *
     * @param int $viewerid Viewer user ID.
     * @return array<string, stdClass>
     */
    public function get_accessible_items(int $viewerid = 0): array {
        global $DB;

        if (!$this->is_available()) {
            return [];
        }

        $syscontext = \context_system::instance();
        $sourcelabel = get_string('source_tool_muprog', 'report_programreport');
        $records = $DB->get_records(
            'tool_muprog_program',
            ['archived' => 0],
            'fullname ASC',
            'id, fullname, idnumber'
        );

        $items = [];
        foreach ($records as $rec) {
            $key = 'muprog_' . $rec->id;
            $items[$key] = (object)[
                'key' => $key,
                'source' => 'tool_muprog',
                'sourcelabel' => $sourcelabel,
                'id' => (int)$rec->id,
                'fullname' => format_string($rec->fullname, true, ['context' => $syscontext, 'escape' => false]),
                'idnumber' => $rec->idnumber ?? '',
            ];
        }

        return $items;
    }

    /**
     * Retrieve metadata for a single active MuTMS program.
     *
     * @param string $key Composite key.
     * @return stdClass|null
     */
    public function get_item_info(string $key): ?stdClass {
        global $DB;

        if (!$this->is_available()) {
            return null;
        }

        $id = $this->parse_id($key);
        if ($id <= 0) {
            return null;
        }

        $rec = $DB->get_record('tool_muprog_program', ['id' => $id, 'archived' => 0]);
        if (!$rec) {
            return null;
        }

        $syscontext = \context_system::instance();
        return (object)[
            'key' => $key,
            'source' => 'tool_muprog',
            'sourcelabel' => get_string('source_tool_muprog', 'report_programreport'),
            'id' => $id,
            'fullname' => format_string($rec->fullname, true, ['context' => $syscontext, 'escape' => false]),
            'idnumber' => $rec->idnumber ?? '',
        ];
    }

    /**
     * Extract ordered course IDs from program item sequence and active enrol instances.
     *
     * @param string $key Composite key.
     * @return array<int>
     */
    public function get_course_ids(string $key): array {
        global $DB;

        if (!$this->is_available()) {
            return [];
        }

        $id = $this->parse_id($key);
        if ($id <= 0) {
            return [];
        }

        $courseids = program_helper::parse_items_tree(
            'tool_muprog_item',
            $id,
            '\tool_muprog\local\content\top'
        );

        $enrolcourses = $DB->get_fieldset_select(
            'enrol',
            'courseid',
            'enrol = ? AND customint1 = ? AND status = 0',
            ['muprog', $id]
        );
        if (!empty($enrolcourses)) {
            foreach ($enrolcourses as $ecid) {
                $ecid = (int)$ecid;
                if ($ecid > 0 && !in_array($ecid, $courseids, true)) {
                    $courseids[] = $ecid;
                }
            }
        }

        return array_values(array_unique(array_filter(array_map('intval', $courseids))));
    }

    /**
     * Retrieve allocated and enrolled user IDs for a MuTMS program.
     *
     * @param string $key Composite key.
     * @param array $filters Optional filters.
     * @return array<int>
     */
    public function get_user_ids(string $key, array $filters = []): array {
        global $DB;

        if (!$this->is_available()) {
            return [];
        }

        $id = $this->parse_id($key);
        if ($id <= 0) {
            return [];
        }

        $userids = [];
        $allocusers = $DB->get_fieldset_select(
            'tool_muprog_allocation',
            'userid',
            'programid = ? AND archived = 0',
            [$id]
        );
        if (!empty($allocusers)) {
            $userids = array_merge($userids, $allocusers);
        }

        $sql = "SELECT DISTINCT ue.userid
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE e.enrol = 'muprog' AND e.customint1 = :id AND ue.status = 0 AND e.status = 0";
        $enrolusers = $DB->get_fieldset_sql($sql, ['id' => $id]);
        if (!empty($enrolusers)) {
            $userids = array_merge($userids, $enrolusers);
        }

        return array_values(array_unique(array_filter(array_map('intval', $userids))));
    }
}
