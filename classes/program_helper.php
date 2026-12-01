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
 * Program and curriculum source orchestration helper for report_programreport.
 *
 * Supports Open LMS Programs (enrol_programs), MuTMS Programs (tool_muprog),
 * and Moodle Course Categories via pluggable curriculum_source adapters.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport;

use core_text;
use report_programreport\source\category_source;
use report_programreport\source\curriculum_source;
use report_programreport\source\enrol_programs_source;
use report_programreport\source\muprog_source;
use stdClass;

/**
 * Helper class for retrieving curriculum programs/categories, sequences, and learners.
 */
class program_helper {
    /** @var array<string, array<int>> Cached course IDs keyed by composite key. */
    private static array $coursecache = [];

    /** @var array<string, array<int>> Cached user IDs keyed by composite key. */
    private static array $usercache = [];

    /** @var array<string, curriculum_source>|null Registered source adapters keyed by prefix. */
    private static ?array $sources = null;

    /**
     * Return registered curriculum source instances keyed by prefix.
     *
     * @return array<string, curriculum_source>
     */
    public static function get_sources(): array {
        if (self::$sources === null) {
            $adapters = [
                new enrol_programs_source(),
                new muprog_source(),
                new category_source(),
            ];
            self::$sources = [];
            foreach ($adapters as $adapter) {
                self::$sources[$adapter->get_type()] = $adapter;
            }
        }
        return self::$sources;
    }

    /**
     * Resolve the matching curriculum source adapter for a composite key.
     *
     * @param string $key Composite key (e.g. 'programs_1', 'muprog_2', 'cat_3').
     * @return curriculum_source|null
     */
    private static function get_source_for_key(string $key): ?curriculum_source {
        if ($key === '') {
            return null;
        }
        $parts = explode('_', $key, 2);
        if (count($parts) !== 2) {
            return null;
        }
        $sources = self::get_sources();
        return $sources[$parts[0]] ?? null;
    }

    /**
     * Reset all internal static caches (primarily for unit tests).
     *
     * @return void
     */
    public static function reset_caches(): void {
        self::$coursecache = [];
        self::$usercache = [];
        if (self::$sources !== null) {
            foreach (self::$sources as $source) {
                $source->reset_cache();
            }
        }
        self::$sources = null;
    }

    /**
     * Check if enrol_programs plugin tables are available.
     *
     * @return bool
     */
    public static function has_enrol_programs(): bool {
        $sources = self::get_sources();
        return $sources['programs']->is_available();
    }

    /**
     * Check if tool_muprog / enrol_muprog plugin tables are available.
     *
     * @return bool
     */
    public static function has_muprog(): bool {
        $sources = self::get_sources();
        return $sources['muprog']->is_available();
    }

    /**
     * Check if any curriculum source (programs or course categories) is enabled and available.
     *
     * @return bool
     */
    public static function is_available(): bool {
        foreach (self::get_sources() as $source) {
            if ($source->is_available()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Shared sequence tree parser for Open LMS Programs and MuTMS Programs item tables.
     *
     * @param string $table Database table name ('enrol_programs_items' or 'tool_muprog_item').
     * @param int $programid Program ID.
     * @param string|null $topclass Optional core content\top FQCN to try when a topitem exists.
     * @return array<int> Ordered unique course IDs.
     */
    public static function parse_items_tree(string $table, int $programid, ?string $topclass = null): array {
        global $DB;

        $records = $DB->get_records($table, ['programid' => $programid], 'id ASC');
        if (empty($records)) {
            return [];
        }

        $topitem = null;
        foreach ($records as $r) {
            if (!empty($r->topitem)) {
                $topitem = $r;
                break;
            }
        }

        // Attempt native content tree loader only when a topitem exists.
        if ($topitem !== null && $topclass !== null && class_exists($topclass)) {
            try {
                $top = $topclass::load($programid);
                $courseids = [];
                $collect = function ($item) use (&$collect, &$courseids) {
                    if (method_exists($item, 'get_courseid')) {
                        $cid = (int)$item->get_courseid();
                        if ($cid > 0) {
                            $courseids[] = $cid;
                        }
                    }
                    if (method_exists($item, 'get_children')) {
                        foreach ($item->get_children() as $child) {
                            $collect($child);
                        }
                    }
                };
                $collect($top);
                if (!empty($courseids)) {
                    return array_values(array_unique(array_filter($courseids)));
                }
            } catch (\Throwable $e) {
                // Fall back cleanly to direct DB sequence traversal below.
                $courseids = [];
            }
        }

        $courseids = [];
        $visited = [];

        $traverse = function ($item) use (&$traverse, &$records, &$courseids, &$visited) {
            if (isset($visited[$item->id])) {
                return;
            }
            $visited[$item->id] = true;

            if (!empty($item->courseid) && (int)$item->courseid > 0) {
                $courseids[] = (int)$item->courseid;
                return;
            }

            if (!empty($item->sequencejson)) {
                $seq = json_decode($item->sequencejson);
                if ($seq && !empty($seq->children) && is_array($seq->children)) {
                    foreach ($seq->children as $childid) {
                        if (isset($records[$childid])) {
                            $traverse($records[$childid]);
                        }
                    }
                }
            }
        };

        if ($topitem !== null) {
            $traverse($topitem);
        }

        foreach ($records as $r) {
            if (!empty($r->courseid) && (int)$r->courseid > 0 && !in_array((int)$r->courseid, $courseids, true)) {
                $courseids[] = (int)$r->courseid;
            }
        }

        return array_values(array_unique(array_filter($courseids)));
    }

    /**
     * Retrieve all programs and categories accessible to the current viewer.
     *
     * @param int $viewerid Viewer user ID (defaults to current logged-in user).
     * @return array<string, stdClass> Array of curriculum items keyed by composite key.
     */
    public static function get_all_accessible_programs(int $viewerid = 0): array {
        global $USER;

        if ($viewerid <= 0) {
            $viewerid = (int)$USER->id;
        }

        $items = [];
        foreach (self::get_sources() as $source) {
            if (!$source->is_available()) {
                continue;
            }
            $sourceitems = $source->get_accessible_items($viewerid);
            foreach ($sourceitems as $key => $item) {
                $items[$key] = $item;
            }
        }

        return $items;
    }

    /**
     * Search accessible curriculum items across all enabled sources.
     *
     * @param string $query Case-insensitive search query matching name, idnumber, or source label.
     * @param int $viewerid Viewer user ID (defaults to current logged-in user).
     * @param int $limit Max items to return (0 = unlimited).
     * @return array<stdClass>
     */
    public static function search_accessible_programs(string $query = '', int $viewerid = 0, int $limit = 50): array {
        $all = self::get_all_accessible_programs($viewerid);
        $needle = core_text::strtolower(trim($query));
        $results = [];

        foreach ($all as $item) {
            if ($needle !== '') {
                $haystack = core_text::strtolower(
                    $item->fullname . ' ' . ($item->idnumber ?? '') . ' ' . ($item->sourcelabel ?? '')
                );
                if (strpos($haystack, $needle) === false) {
                    continue;
                }
            }
            $results[] = $item;
            if ($limit > 0 && count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    /**
     * Retrieve all course IDs belonging to a curriculum item in defined sequence order.
     *
     * @param string $programkey The composite key (e.g. 'programs_1', 'muprog_2', 'cat_3').
     * @return array<int> Array of integer course IDs in sequence.
     */
    public static function get_program_courses(string $programkey): array {
        if (isset(self::$coursecache[$programkey])) {
            return self::$coursecache[$programkey];
        }

        $source = self::get_source_for_key($programkey);
        if ($source === null || !$source->is_available()) {
            return [];
        }

        $result = $source->get_course_ids($programkey);
        self::$coursecache[$programkey] = $result;
        return $result;
    }

    /**
     * Retrieve course records in the given sequence order with preloaded contexts.
     *
     * @param array<int> $courseids Array of integer course IDs.
     * @return array<stdClass> Array of course stdClass records ordered exactly as $courseids.
     */
    public static function get_courses_in_sequence(array $courseids): array {
        global $DB;

        if (empty($courseids)) {
            return [];
        }

        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        $records = [];

        foreach (array_chunk($courseids, 500) as $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'cid');
            $sql = "SELECT c.id, c.fullname, c.shortname, c.idnumber, {$ctxfields}
                      FROM {course} c
                 LEFT JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :ctxlevel
                     WHERE c.id {$insql}";
            $inparams['ctxlevel'] = CONTEXT_COURSE;
            $chunkrecords = $DB->get_records_sql($sql, $inparams);
            foreach ($chunkrecords as $rec) {
                $records[(int)$rec->id] = $rec;
            }
        }

        $ordered = [];
        $syscontext = \context_system::instance();
        foreach ($courseids as $cid) {
            $cid = (int)$cid;
            if (isset($records[$cid])) {
                $c = $records[$cid];
                if (!empty($c->ctxid)) {
                    \context_helper::preload_from_record($c);
                    $ccontext = \context_course::instance($cid, IGNORE_MISSING) ?: $syscontext;
                } else {
                    $ccontext = $syscontext;
                }
                $c->fullname = format_string($c->fullname, true, ['context' => $ccontext, 'escape' => false]);
                $c->shortname = format_string($c->shortname, true, ['context' => $ccontext, 'escape' => false]);
                $ordered[] = $c;
            }
        }

        return $ordered;
    }

    /**
     * Retrieve all user IDs enrolled in or allocated to a curriculum item.
     *
     * @param string $programkey The composite key.
     * @return array<int> Array of integer user IDs.
     */
    public static function get_program_user_ids(string $programkey): array {
        if (isset(self::$usercache[$programkey])) {
            return self::$usercache[$programkey];
        }

        $source = self::get_source_for_key($programkey);
        if ($source === null || !$source->is_available()) {
            return [];
        }

        $result = $source->get_user_ids($programkey);
        self::$usercache[$programkey] = $result;
        return $result;
    }

    /**
     * Retrieve full user records for curriculum students in 500-ID chunks.
     *
     * @param string $programkey The composite key.
     * @param string $search Optional search query for name, email or ID number.
     * @return array<int, stdClass> Array of user stdClass records keyed by user ID.
     */
    public static function get_program_users(string $programkey, string $search = ''): array {
        global $DB;

        $userids = self::get_program_user_ids($programkey);
        if (empty($userids)) {
            return [];
        }

        $namefields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $fields = "id, email, idnumber, {$namefields}";
        $search = trim($search);
        $users = [];

        foreach (array_chunk($userids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'uid');
            $where = "id {$insql} AND deleted = 0 AND suspended = 0";

            if ($search !== '') {
                $fullnameconcat = $DB->sql_concat('firstname', "' '", 'lastname');
                $searchlike = '%' . $DB->sql_like_escape($search) . '%';
                $where .= " AND (" . $DB->sql_like($fullnameconcat, ':search1', false, false) . "
                              OR " . $DB->sql_like('email', ':search2', false, false) . "
                              OR " . $DB->sql_like('idnumber', ':search3', false, false) . ")";
                $params['search1'] = $searchlike;
                $params['search2'] = $searchlike;
                $params['search3'] = $searchlike;
            }

            $chunkrecords = $DB->get_records_select('user', $where, $params, '', $fields);
            foreach ($chunkrecords as $rec) {
                $users[(int)$rec->id] = $rec;
            }
        }

        uasort($users, function ($a, $b) {
            $cmp = strcasecmp((string)$a->lastname, (string)$b->lastname);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string)$a->firstname, (string)$b->firstname);
            if ($cmp !== 0) {
                return $cmp;
            }
            return (int)$a->id <=> (int)$b->id;
        });

        return $users;
    }

    /**
     * Retrieve visible cohorts containing at least one learner in the curriculum item.
     *
     * @param string $programkey The composite key.
     * @return array<int, stdClass> Cohorts keyed by cohort ID.
     */
    public static function get_available_cohorts(string $programkey): array {
        global $DB;

        $userids = self::get_program_user_ids($programkey);
        if (empty($userids)) {
            return [];
        }

        $syscontext = \context_system::instance();
        $cohorts = [];

        foreach (array_chunk($userids, 500) as $chunk) {
            [$uinsql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'chuid');
            $sql = "SELECT DISTINCT c.id, c.name, c.idnumber
                      FROM {cohort} c
                      JOIN {cohort_members} cm ON cm.cohortid = c.id
                     WHERE cm.userid {$uinsql} AND c.visible = 1
                  ORDER BY c.name ASC";
            $records = $DB->get_records_sql($sql, $uparams);
            foreach ($records as $rec) {
                $cid = (int)$rec->id;
                if (!isset($cohorts[$cid])) {
                    $cohorts[$cid] = (object)[
                        'id' => $cid,
                        'name' => format_string($rec->name, true, ['context' => $syscontext, 'escape' => false]),
                        'idnumber' => $rec->idnumber ?? '',
                    ];
                }
            }
        }

        uasort($cohorts, fn($a, $b) => strcasecmp($a->name, $b->name));
        return $cohorts;
    }

    /**
     * Retrieve distinct course group names across courses in the curriculum item.
     *
     * @param string $programkey The composite key.
     * @return array<string> Sorted distinct group names.
     */
    public static function get_available_groups(string $programkey): array {
        global $DB;

        $courseids = self::get_program_courses($programkey);
        if (empty($courseids)) {
            return [];
        }

        $names = [];
        foreach (array_chunk($courseids, 500) as $chunk) {
            [$cinsql, $cparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'gcid');
            $records = $DB->get_fieldset_select(
                'groups',
                'DISTINCT name',
                "courseid {$cinsql}",
                $cparams
            );
            foreach ($records as $name) {
                $trimmed = trim((string)$name);
                if ($trimmed !== '') {
                    $names[$trimmed] = $trimmed;
                }
            }
        }

        $list = array_values($names);
        natcasesort($list);
        return array_values($list);
    }

    /**
     * Intersect program user IDs with optional cohort ID and shared course group name filters.
     *
     * @param array<int> $userids Candidate user IDs.
     * @param array<int> $courseids Curriculum course IDs.
     * @param int $cohortid Optional cohort ID (0 = no filter).
     * @param string $groupname Optional group name ('' = no filter).
     * @return array<int> Filtered user IDs.
     */
    public static function filter_user_ids_by_cohort_and_group(
        array $userids,
        array $courseids,
        int $cohortid = 0,
        string $groupname = ''
    ): array {
        global $DB;

        $allowed = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (empty($allowed)) {
            return [];
        }

        if ($cohortid > 0) {
            $cohortmatched = [];
            foreach (array_chunk($allowed, 500) as $chunk) {
                [$uinsql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'fchuid');
                $params['cohortid'] = $cohortid;
                $found = $DB->get_fieldset_select(
                    'cohort_members',
                    'userid',
                    "cohortid = :cohortid AND userid {$uinsql}",
                    $params
                );
                foreach ($found as $uid) {
                    $cohortmatched[(int)$uid] = (int)$uid;
                }
            }
            $allowed = array_values($cohortmatched);
            if (empty($allowed)) {
                return [];
            }
        }

        $groupname = trim($groupname);
        if ($groupname !== '') {
            if (empty($courseids)) {
                return [];
            }
            $groupmatched = [];
            foreach (array_chunk($allowed, 500) as $uchunk) {
                [$uinsql, $uparams] = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'fguid');
                foreach (array_chunk($courseids, 500) as $cchunk) {
                    [$cinsql, $cparams] = $DB->get_in_or_equal($cchunk, SQL_PARAMS_NAMED, 'fgcid');
                    $params = array_merge($uparams, $cparams, ['groupname' => $groupname]);
                    $sql = "SELECT DISTINCT gm.userid
                              FROM {groups_members} gm
                              JOIN {groups} g ON g.id = gm.groupid
                             WHERE g.name = :groupname
                               AND g.courseid {$cinsql}
                               AND gm.userid {$uinsql}";
                    $found = $DB->get_fieldset_sql($sql, $params);
                    foreach ($found as $uid) {
                        $groupmatched[(int)$uid] = (int)$uid;
                    }
                }
            }
            $allowed = array_values($groupmatched);
        }

        return $allowed;
    }

    /**
     * Get details of a single active item by its composite key.
     *
     * @param string $programkey
     * @return stdClass|null
     */
    public static function get_program_info(string $programkey): ?stdClass {
        $source = self::get_source_for_key($programkey);
        if ($source === null || !$source->is_available()) {
            return null;
        }
        return $source->get_item_info($programkey);
    }
}
