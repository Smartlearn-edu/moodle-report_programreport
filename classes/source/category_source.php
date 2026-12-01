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
 * Moodle Course Categories curriculum source adapter.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport\source;

use stdClass;

/**
 * Curriculum source allowing Moodle Course Categories to be reported as programs.
 */
class category_source implements curriculum_source {
    /**
     * Return composite key prefix.
     *
     * @return string
     */
    public function get_type(): string {
        return 'cat';
    }

    /**
     * Check whether Course Category mode is enabled in plugin settings.
     *
     * @return bool
     */
    public function is_available(): bool {
        $cfg = get_config('report_programreport', 'enable_categories');
        return ($cfg === false) ? true : !empty($cfg);
    }

    /**
     * Reset internal caches (stateless adapter).
     *
     * @return void
     */
    public function reset_cache(): void {
        // Stateless adapter.
    }

    /**
     * Parse positive category ID from composite key.
     *
     * @param string $key Composite key (e.g. 'cat_5').
     * @return int
     */
    private function parse_id(string $key): int {
        if (strpos($key, 'cat_') !== 0) {
            return 0;
        }
        $id = (int)substr($key, 4);
        return $id > 0 ? $id : 0;
    }

    /**
     * Whether recursive subcategory inclusion is enabled.
     *
     * @return bool
     */
    private function includes_subcategories(): bool {
        $cfg = get_config('report_programreport', 'include_subcategories');
        return ($cfg === false) ? true : !empty($cfg);
    }

    /**
     * Return max courses cap for category mode (0 = unlimited).
     *
     * @return int
     */
    private function get_max_courses(): int {
        $cfg = get_config('report_programreport', 'max_category_courses');
        if ($cfg === false) {
            return 30;
        }
        return max(0, (int)$cfg);
    }

    /**
     * List all non-empty visible Moodle Course Categories in hierarchical order.
     *
     * @param int $viewerid Viewer user ID.
     * @return array<string, stdClass>
     */
    public function get_accessible_items(int $viewerid = 0): array {
        global $DB;

        if (!$this->is_available()) {
            return [];
        }

        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        $sql = "SELECT cc.id, cc.name, cc.idnumber, cc.parent, cc.path, cc.sortorder, {$ctxfields}
                  FROM {course_categories} cc
             LEFT JOIN {context} ctx ON ctx.instanceid = cc.id AND ctx.contextlevel = :ctxlevel
                 WHERE cc.visible = 1
              ORDER BY cc.sortorder ASC";
        $cats = $DB->get_records_sql($sql, ['ctxlevel' => CONTEXT_COURSECAT]);
        if (empty($cats)) {
            return [];
        }

        $counts = $DB->get_records_sql(
            "SELECT category, COUNT(id) AS cnt
               FROM {course}
              WHERE id <> :siteid AND visible = 1
           GROUP BY category",
            ['siteid' => SITEID]
        );

        $syscontext = \context_system::instance();
        $shortnames = [];
        $directcounts = [];

        foreach ($cats as $cat) {
            if (!empty($cat->ctxid)) {
                \context_helper::preload_from_record($cat);
                $catctx = \context_coursecat::instance($cat->id, IGNORE_MISSING) ?: $syscontext;
            } else {
                $catctx = $syscontext;
            }
            $shortnames[(int)$cat->id] = format_string($cat->name, true, ['context' => $catctx, 'escape' => false]);
            $directcounts[(int)$cat->id] = isset($counts[$cat->id]) ? (int)$counts[$cat->id]->cnt : 0;
        }

        $includesubs = $this->includes_subcategories();
        $sourcelabel = get_string('source_category', 'report_programreport');
        $items = [];

        foreach ($cats as $cat) {
            $cid = (int)$cat->id;
            $hascourses = $directcounts[$cid] > 0;

            if (!$hascourses && $includesubs) {
                $prefix = $cat->path . '/';
                foreach ($cats as $desc) {
                    if ($directcounts[(int)$desc->id] > 0 && strpos($desc->path, $prefix) === 0) {
                        $hascourses = true;
                        break;
                    }
                }
            }

            if (!$hascourses) {
                continue;
            }

            $ancestorids = array_filter(array_map('intval', explode('/', trim((string)$cat->path, '/'))));
            $parts = [];
            foreach ($ancestorids as $aid) {
                if (isset($shortnames[$aid])) {
                    $parts[] = $shortnames[$aid];
                }
            }
            $fullname = !empty($parts) ? implode(' / ', $parts) : $shortnames[$cid];

            $key = 'cat_' . $cid;
            $items[$key] = (object)[
                'key' => $key,
                'source' => 'category',
                'sourcelabel' => $sourcelabel,
                'id' => $cid,
                'fullname' => $fullname,
                'idnumber' => $cat->idnumber ?? '',
            ];
        }

        return $items;
    }

    /**
     * Retrieve metadata for a single visible Moodle Course Category.
     *
     * @param string $key Composite key (e.g. 'cat_5').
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

        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        $sql = "SELECT cc.id, cc.name, cc.idnumber, cc.path, {$ctxfields}
                  FROM {course_categories} cc
             LEFT JOIN {context} ctx ON ctx.instanceid = cc.id AND ctx.contextlevel = :ctxlevel
                 WHERE cc.id = :id AND cc.visible = 1";
        $cat = $DB->get_record_sql($sql, ['ctxlevel' => CONTEXT_COURSECAT, 'id' => $id]);
        if (!$cat) {
            return null;
        }

        $syscontext = \context_system::instance();
        if (!empty($cat->ctxid)) {
            \context_helper::preload_from_record($cat);
            $catctx = \context_coursecat::instance($id, IGNORE_MISSING) ?: $syscontext;
        } else {
            $catctx = $syscontext;
        }

        return (object)[
            'key' => $key,
            'source' => 'category',
            'sourcelabel' => get_string('source_category', 'report_programreport'),
            'id' => $id,
            'fullname' => format_string($cat->name, true, ['context' => $catctx, 'escape' => false]),
            'idnumber' => $cat->idnumber ?? '',
        ];
    }

    /**
     * Retrieve ordered visible course IDs in the category (and optionally subcategories).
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

        $cat = $DB->get_record('course_categories', ['id' => $id, 'visible' => 1], 'id, path');
        if (!$cat) {
            return [];
        }

        $catids = [$id];
        if ($this->includes_subcategories()) {
            $sublike = $DB->sql_like('path', ':subpath');
            $subids = $DB->get_fieldset_select(
                'course_categories',
                'id',
                "visible = 1 AND {$sublike}",
                ['subpath' => $DB->sql_like_escape($cat->path) . '/%']
            );
            if (!empty($subids)) {
                $catids = array_values(array_unique(array_merge($catids, array_map('intval', $subids))));
            }
        }

        [$catinsql, $catparams] = $DB->get_in_or_equal($catids, SQL_PARAMS_NAMED, 'catid');
        $catparams['siteid'] = SITEID;
        $courseids = $DB->get_fieldset_select(
            'course',
            'id',
            "id <> :siteid AND visible = 1 AND category {$catinsql}",
            $catparams,
            'sortorder ASC'
        );

        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids))));
        $maxcourses = $this->get_max_courses();
        if ($maxcourses > 0 && count($courseids) > $maxcourses) {
            $courseids = array_slice($courseids, 0, $maxcourses);
        }

        return $courseids;
    }

    /**
     * Retrieve distinct active enrolled learner IDs across category courses.
     *
     * @param string $key Composite key.
     * @param array $filters Optional filters.
     * @return array<int>
     */
    public function get_user_ids(string $key, array $filters = []): array {
        global $CFG, $DB;

        if (!$this->is_available()) {
            return [];
        }

        $courseids = $this->get_course_ids($key);
        if (empty($courseids)) {
            return [];
        }

        $gradebookroles = array_values(array_filter(array_map(
            'intval',
            explode(',', (string)($CFG->gradebookroles ?? ''))
        )));

        $now = time();
        $userids = [];

        foreach (array_chunk($courseids, 500) as $chunk) {
            [$cinsql, $cparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'ccid');
            $params = array_merge($cparams, ['nowstart' => $now, 'nowend' => $now]);

            if (!empty($gradebookroles)) {
                [$rinsql, $rparams] = $DB->get_in_or_equal($gradebookroles, SQL_PARAMS_NAMED, 'rid');
                $params = array_merge($params, $rparams, ['ctxcourse' => CONTEXT_COURSE]);
                $sql = "SELECT DISTINCT ue.userid
                          FROM {user_enrolments} ue
                          JOIN {enrol} e ON e.id = ue.enrolid
                          JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = :ctxcourse
                          JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = ue.userid
                         WHERE e.courseid {$cinsql}
                           AND ue.status = 0 AND e.status = 0
                           AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
                           AND (ue.timeend = 0 OR ue.timeend > :nowend)
                           AND ra.roleid {$rinsql}";
            } else {
                $sql = "SELECT DISTINCT ue.userid
                          FROM {user_enrolments} ue
                          JOIN {enrol} e ON e.id = ue.enrolid
                         WHERE e.courseid {$cinsql}
                           AND ue.status = 0 AND e.status = 0
                           AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
                           AND (ue.timeend = 0 OR ue.timeend > :nowend)";
            }

            $chunkusers = $DB->get_fieldset_sql($sql, $params);
            if (!empty($chunkusers)) {
                foreach ($chunkusers as $uid) {
                    $userids[(int)$uid] = (int)$uid;
                }
            }
        }

        return array_values($userids);
    }
}
