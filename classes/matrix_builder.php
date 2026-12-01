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
 * Matrix builder and batch calculation engine for report_programreport.
 *
 * Implements chunked batch SQL preloading, lazy page hydration, sorting, and filters.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport;

use core_text;
use moodle_url;
use stdClass;

/**
 * Matrix builder and reporting engine.
 */
class matrix_builder {
    /** @var array<int> Permitted page sizes (0 = all rows). */
    public const ALLOWED_PERPAGE = [25, 50, 100, 0];

    /** @var string Curriculum composite key. */
    protected string $programkey;

    /** @var stdClass|null Program or category details. */
    protected ?stdClass $programinfo = null;

    /** @var int Current page index (0-based). */
    protected int $page = 0;

    /** @var int Items per page (0 = all). */
    protected int $perpage = 50;

    /** @var string Search query. */
    protected string $search = '';

    /** @var string Status filter: all, completed, inprogress, notstarted. */
    protected string $statusfilter = 'all';

    /** @var int Optional cohort filter ID (0 = all). */
    protected int $cohortid = 0;

    /** @var string Optional course group name filter ('' = all). */
    protected string $groupname = '';

    /** @var string Active sort column: name, idnumber, completed, avg, or course_<id>. */
    protected string $sort = 'name';

    /** @var string Sort direction: asc or desc. */
    protected string $dir = 'asc';

    /** @var moodle_url|null Optional return URL passed to drill-down reports. */
    protected ?moodle_url $returnurl = null;

    /** @var array Array of integer course IDs. */
    protected array $courseids = [];

    /** @var array Array of course stdClass records in sequence. */
    protected array $courses = [];

    /** @var array Preloaded grade items indexed by courseid. */
    protected array $gradeitems = [];

    /** @var array Preloaded scale definitions indexed by scaleid. */
    protected array $scales = [];

    /** @var array Preloaded grades indexed by userid and courseid. */
    protected array $studentgrades = [];

    /** @var array Preloaded course completions indexed by userid and courseid. */
    protected array $completions = [];

    /** @var array Preloaded course enrolments indexed by userid and courseid. */
    protected array $enrolments = [];

    /** @var array Lightweight numeric matrix records for full cohort. */
    protected array $allnumericrows = [];

    /** @var array Lightweight numeric matrix records after filtering and sorting. */
    protected array $filterednumericrows = [];

    /** @var array Per-course aggregate statistics. */
    protected array $coursestats = [];

    /** @var array Top KPI card metrics. */
    protected array $kpimetrics = [];

    /** @var bool Whether data has been calculated. */
    protected bool $iscalculated = false;

    /**
     * Constructor.
     *
     * @param string $programkey Composite key (e.g. 'programs_1', 'muprog_2', 'cat_3').
     * @param int $page Page index (0-based).
     * @param int $perpage Students per page (25, 50, 100, or 0 for all).
     * @param string $search Search query for name, email or ID.
     * @param string $statusfilter Status filter (all, completed, inprogress, notstarted).
     * @param int $cohortid Optional cohort ID filter.
     * @param string $groupname Optional course group name filter.
     * @param string $sort Sort column (name, idnumber, completed, avg, course_<id>).
     * @param string $dir Sort direction (asc, desc).
     */
    public function __construct(
        string $programkey,
        int $page = 0,
        int $perpage = 50,
        string $search = '',
        string $statusfilter = 'all',
        int $cohortid = 0,
        string $groupname = '',
        string $sort = 'name',
        string $dir = 'asc'
    ) {
        $this->programkey = trim($programkey);
        $this->page = max(0, $page);
        $this->perpage = in_array($perpage, self::ALLOWED_PERPAGE, true) ? $perpage : 50;
        $this->search = trim($search);
        $this->statusfilter = in_array($statusfilter, ['all', 'completed', 'inprogress', 'notstarted'], true)
            ? $statusfilter
            : 'all';
        $this->cohortid = max(0, $cohortid);
        $this->groupname = trim($groupname);

        $sort = trim($sort);
        if (in_array($sort, ['name', 'idnumber', 'completed', 'avg'], true) || preg_match('/^course_\d+$/', $sort)) {
            $this->sort = $sort;
        } else {
            $this->sort = 'name';
        }

        $dir = strtolower(trim($dir));
        $this->dir = ($dir === 'desc') ? 'desc' : 'asc';
    }

    /**
     * Set the current report URL so drill-down links include a returnurl parameter.
     *
     * @param moodle_url|null $url
     * @return self
     */
    public function set_return_url(?moodle_url $url): self {
        $this->returnurl = $url;
        return $this;
    }

    /**
     * Return validated sort column identifier.
     *
     * @return string
     */
    public function get_sort(): string {
        return $this->sort;
    }

    /**
     * Return validated sort direction ('asc' or 'desc').
     *
     * @return string
     */
    public function get_dir(): string {
        return $this->dir;
    }

    /**
     * Execute an SQL template in bounded ID chunks to avoid DB IN-parameter limits.
     *
     * @param string $sqltemplate SQL statement containing $placeholder where IN (...) belongs.
     * @param array<int> $ids Integer IDs to chunk.
     * @param string $placeholder Placeholder token in $sqltemplate (e.g. '__UIDS__').
     * @param array $baseparams Additional named parameters bound to the query.
     * @param int $chunksize Number of IDs per batch (default 500).
     * @return array<stdClass> Combined list of records from all chunks.
     */
    public static function fetch_chunked_records(
        string $sqltemplate,
        array $ids,
        string $placeholder,
        array $baseparams = [],
        int $chunksize = 500
    ): array {
        global $DB;

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return [];
        }

        $chunksize = max(1, $chunksize);
        $results = [];

        foreach (array_chunk($ids, $chunksize) as $idx => $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'chk' . $idx . '_');
            $sql = str_replace($placeholder, $insql, $sqltemplate);
            $params = array_merge($baseparams, $inparams);
            $rs = $DB->get_recordset_sql($sql, $params);
            foreach ($rs as $rec) {
                $results[] = $rec;
            }
            $rs->close();
        }

        return $results;
    }

    /**
     * Get sanitized theme and badge colors from plugin configuration.
     *
     * @return array<string, string>
     */
    public static function get_color_settings(): array {
        $inherit = (bool)get_config('report_programreport', 'inherit_studentgrades_branding');
        $map = [
            'header_primary' => ['key' => 'header_primary_color', 'default' => '#6f42c1'],
            'header_secondary' => ['key' => 'header_secondary_color', 'default' => '#8e44ad'],
            'grade_excellent' => ['key' => 'grade_excellent_color', 'default' => '#28a745'],
            'grade_good' => ['key' => 'grade_good_color', 'default' => '#0f766e'],
            'grade_pass' => ['key' => 'grade_pass_color', 'default' => '#ffc107'],
            'grade_fail' => ['key' => 'grade_fail_color', 'default' => '#dc3545'],
        ];

        $colors = [];
        foreach ($map as $name => $spec) {
            $chosen = '';
            if ($inherit) {
                $inherited = trim((string)get_config('report_studentgrades', $spec['key']));
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $inherited)) {
                    $chosen = $inherited;
                }
            }
            if ($chosen === '') {
                $own = trim((string)get_config('report_programreport', $spec['key']));
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $own)) {
                    $chosen = $own;
                }
            }
            $colors[$name] = $chosen !== '' ? $chosen : $spec['default'];
        }

        return $colors;
    }

    /**
     * Return a legible foreground text color (#111827 or #ffffff) for a given hex background.
     *
     * @param string $hex Background color in #RRGGBB format.
     * @return string
     */
    public static function get_contrast_text_color(string $hex): string {
        $clean = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $clean)) {
            return '#ffffff';
        }

        $r = hexdec(substr($clean, 0, 2));
        $g = hexdec(substr($clean, 2, 2));
        $b = hexdec(substr($clean, 4, 2));
        $luminance = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);

        return $luminance > 165.0 ? '#111827' : '#ffffff';
    }

    /**
     * Execute chunked batch preloading and lightweight numeric cohort evaluation.
     *
     * @return self
     */
    public function calculate(): self {
        global $DB;

        if ($this->iscalculated) {
            return $this;
        }

        $this->iscalculated = true;

        if (empty($this->programkey)) {
            $this->init_empty_state();
            return $this;
        }

        $this->programinfo = program_helper::get_program_info($this->programkey);
        if (!$this->programinfo) {
            $this->init_empty_state();
            return $this;
        }

        $this->courseids = program_helper::get_program_courses($this->programkey);
        if (empty($this->courseids)) {
            $this->init_empty_state();
            return $this;
        }

        $this->courses = program_helper::get_courses_in_sequence($this->courseids);
        $users = program_helper::get_program_users($this->programkey, '');

        if (empty($users)) {
            $this->init_empty_state();
            return $this;
        }

        $userids = array_map(fn($u) => (int)$u->id, array_values($users));

        // Batch 1: Preload course grade items and referenced scales in chunks.
        $itemsql = "SELECT id, courseid, gradetype, scaleid, grademin, grademax, gradepass
                      FROM {grade_items}
                     WHERE courseid __CIDS__ AND itemtype = 'course'";
        $gradeitemrecords = self::fetch_chunked_records($itemsql, $this->courseids, '__CIDS__');

        $this->gradeitems = [];
        $scaleids = [];
        foreach ($gradeitemrecords as $gi) {
            $this->gradeitems[(int)$gi->courseid] = $gi;
            if (!empty($gi->scaleid)) {
                $scaleids[(int)$gi->scaleid] = (int)$gi->scaleid;
            }
        }

        $this->scales = [];
        if (!empty($scaleids)) {
            $scalesql = "SELECT id, scale FROM {scale} WHERE id __SIDS__";
            $scalerecs = self::fetch_chunked_records($scalesql, array_values($scaleids), '__SIDS__');
            foreach ($scalerecs as $sr) {
                $items = array_values(array_filter(array_map('trim', explode(',', (string)$sr->scale)), fn($s) => $s !== ''));
                $this->scales[(int)$sr->id] = $items;
            }
        }

        // Batch 2, 3, 4: Chunk across course batches and 500-user batches.
        $this->studentgrades = [];
        $this->completions = [];
        $this->enrolments = [];
        $now = time();
        $concat = $DB->sql_concat('ue.userid', "'-'", 'e.courseid');

        foreach (array_chunk($this->courseids, 500) as $cidx => $cchunk) {
            [$cinsql, $cinparams] = $DB->get_in_or_equal($cchunk, SQL_PARAMS_NAMED, 'bc' . $cidx . '_');

            $gradesql = "SELECT g.id, g.itemid, g.userid, g.finalgrade, g.rawgrademin, g.rawgrademax,
                                i.courseid, i.gradetype, i.scaleid, i.gradepass, i.grademin, i.grademax
                           FROM {grade_grades} g
                           JOIN {grade_items} i ON i.id = g.itemid
                          WHERE g.userid __UIDS__ AND i.courseid {$cinsql} AND i.itemtype = 'course'";
            $graderecords = self::fetch_chunked_records($gradesql, $userids, '__UIDS__', $cinparams);
            foreach ($graderecords as $gr) {
                $this->studentgrades[(int)$gr->userid][(int)$gr->courseid] = $gr;
            }
            unset($graderecords);

            $compsql = "SELECT id, userid, course, timecompleted
                          FROM {course_completions}
                         WHERE userid __UIDS__ AND course {$cinsql}
                           AND timecompleted IS NOT NULL AND timecompleted > 0";
            $comprecords = self::fetch_chunked_records($compsql, $userids, '__UIDS__', $cinparams);
            foreach ($comprecords as $cr) {
                $this->completions[(int)$cr->userid][(int)$cr->course] = (int)$cr->timecompleted;
            }
            unset($comprecords);

            $enrolsql = "SELECT DISTINCT {$concat} AS ukey, ue.userid, e.courseid
                           FROM {user_enrolments} ue
                           JOIN {enrol} e ON e.id = ue.enrolid
                          WHERE ue.userid __UIDS__ AND e.courseid {$cinsql}
                            AND ue.status = 0 AND e.status = 0
                            AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
                            AND (ue.timeend = 0 OR ue.timeend > :nowend)";
            $enrolparams = array_merge($cinparams, ['nowstart' => $now, 'nowend' => $now]);
            $enrolrecords = self::fetch_chunked_records($enrolsql, $userids, '__UIDS__', $enrolparams);
            foreach ($enrolrecords as $er) {
                $this->enrolments[(int)$er->userid][(int)$er->courseid] = true;
            }
            unset($enrolrecords);
        }

        // Resolve optional cohort / group filter intersection cleanly before row evaluation.
        $allowedusermap = null;
        if ($this->cohortid > 0 || $this->groupname !== '') {
            $matchedids = program_helper::filter_user_ids_by_cohort_and_group(
                $userids,
                $this->courseids,
                $this->cohortid,
                $this->groupname
            );
            $allowedusermap = array_flip($matchedids);
        }

        // Stage 1: Evaluate lightweight numeric rows, filter, sort, and compute KPIs/stats.
        $this->build_numeric_rows($users, $allowedusermap);
        $this->filterednumericrows = self::sort_rows($this->filterednumericrows, $this->sort, $this->dir);
        $this->compute_aggregates();

        return $this;
    }

    /**
     * Evaluate lightweight numeric matrix rows across all cohort users without display formatting.
     *
     * @param array<int, stdClass> $users User records.
     * @param array<int, int>|null $allowedusermap Optional map of allowed user IDs after cohort/group filter.
     * @return void
     */
    protected function build_numeric_rows(array $users, ?array $allowedusermap = null): void {
        global $CFG;

        require_once($CFG->libdir . '/gradelib.php');

        $totalcourserequired = count($this->courseids);
        $searchneedle = core_text::strtolower($this->search);

        $allrows = [];
        $filteredrows = [];

        foreach ($users as $user) {
            $uid = (int)$user->id;
            $userfullname = fullname($user);
            $idnum = $user->idnumber ?? '';
            $email = $user->email ?? '';

            $cells = [];
            $completedcount = 0;
            $percentagesum = 0.0;
            $gradedcoursescount = 0;
            $hasanyenrolment = false;

            foreach ($this->courses as $course) {
                $cid = (int)$course->id;
                $completedtime = $this->completions[$uid][$cid] ?? 0;
                $iscompleted = ($completedtime > 0);
                $isenrolled = isset($this->enrolments[$uid][$cid]);
                $gradeobj = $this->studentgrades[$uid][$cid] ?? null;
                $coursegi = $this->gradeitems[$cid] ?? null;

                if ($isenrolled) {
                    $hasanyenrolment = true;
                }
                if ($iscompleted) {
                    $completedcount++;
                }

                $status = 'notenrolled';
                $percentage = null;
                $rawgrade = null;
                $rawmax = $coursegi ? (float)$coursegi->grademax : 100.0;
                $passmark = $coursegi ? (float)$coursegi->gradepass : 0.0;
                $hasgrade = false;
                $isscale = false;
                $scalegradelabel = '';
                $scalepasslabel = '-';

                $gradetype = (int)($gradeobj->gradetype ?? ($coursegi->gradetype ?? GRADE_TYPE_VALUE));
                $scaleid = (int)($gradeobj->scaleid ?? ($coursegi->scaleid ?? 0));

                if (
                    $gradeobj !== null
                    && $gradeobj->finalgrade !== null
                    && $gradetype !== GRADE_TYPE_NONE
                    && $gradetype !== GRADE_TYPE_TEXT
                ) {
                    $finalgrade = (float)$gradeobj->finalgrade;
                    $passmark = (float)($gradeobj->gradepass ?? $passmark);

                    if ($gradetype === GRADE_TYPE_SCALE && $scaleid > 0 && !empty($this->scales[$scaleid])) {
                        $isscale = true;
                        $hasgrade = true;
                        $scaleitems = $this->scales[$scaleid];
                        $scalecount = count($scaleitems);
                        $idx = max(1, min($scalecount, (int)round($finalgrade)));
                        $scalegradelabel = $scaleitems[$idx - 1];
                        $pct = $scalecount > 1 ? (($idx - 1) / ($scalecount - 1)) * 100.0 : 100.0;
                        $percentage = round($pct, 1);
                        $percentagesum += $percentage;
                        $gradedcoursescount++;

                        if ($passmark > 0) {
                            $passidx = max(1, min($scalecount, (int)round($passmark)));
                            $scalepasslabel = $scaleitems[$passidx - 1];
                        }
                    } else {
                        $hasgrade = true;
                        $gmin = (float)($gradeobj->grademin ?? $gradeobj->rawgrademin ?? 0.0);
                        $gmax = (float)($gradeobj->grademax ?? $gradeobj->rawgrademax ?? $rawmax);
                        $range = $gmax - $gmin;

                        $pct = ($range > 0) ? ((($finalgrade - $gmin) / $range) * 100.0) : $finalgrade;
                        $pct = max(0.0, min(100.0, $pct));
                        $percentage = round($pct, 1);
                        $percentagesum += $percentage;
                        $gradedcoursescount++;

                        $rawgrade = $finalgrade;
                        $rawmax = $gmax;
                    }

                    if ($iscompleted) {
                        $status = 'completed';
                    } else if ($passmark > 0 && $finalgrade >= $passmark) {
                        $status = 'passed';
                    } else if ($passmark > 0 && $finalgrade < $passmark) {
                        $status = 'failed';
                    } else {
                        $status = 'inprogress';
                    }
                } else if ($iscompleted) {
                    $status = 'completed';
                } else if ($isenrolled) {
                    $status = 'inprogress';
                }

                $cells[$cid] = (object)[
                    'courseid' => $cid,
                    'coursename' => $course->fullname,
                    'status' => $status,
                    'percentage' => $percentage,
                    'rawgrade' => $rawgrade,
                    'rawmax' => $rawmax,
                    'passmark' => $passmark,
                    'has_grade' => $hasgrade,
                    'is_enrolled' => $isenrolled,
                    'is_completed' => $iscompleted,
                    'completedtime' => $completedtime,
                    'is_scale' => $isscale,
                    'scalegradelabel' => $scalegradelabel,
                    'scalepasslabel' => $scalepasslabel,
                ];
            }

            $progavg = $gradedcoursescount > 0 ? round($percentagesum / $gradedcoursescount, 1) : null;

            if ($totalcourserequired > 0 && $completedcount === $totalcourserequired) {
                $progstatus = 'completed';
            } else if ($completedcount > 0 || $gradedcoursescount > 0 || $hasanyenrolment) {
                $progstatus = 'inprogress';
            } else {
                $progstatus = 'notstarted';
            }

            $row = (object)[
                'userid' => $uid,
                'fullname' => $userfullname,
                'idnumber' => $idnum,
                'email' => $email,
                'courses' => $cells,
                'completed_count' => $completedcount,
                'total_courses_count' => $totalcourserequired,
                'prog_avg' => $progavg,
                'prog_status' => $progstatus,
            ];

            $allrows[] = $row;

            // Apply cohort/group, search, and status filters.
            if ($allowedusermap !== null && !isset($allowedusermap[$uid])) {
                continue;
            }
            if ($searchneedle !== '') {
                $haystack = core_text::strtolower($userfullname . ' ' . $email . ' ' . $idnum);
                if (strpos($haystack, $searchneedle) === false) {
                    continue;
                }
            }
            if ($this->statusfilter !== 'all' && $this->statusfilter !== $progstatus) {
                continue;
            }

            $filteredrows[] = $row;
        }

        $this->allnumericrows = $allrows;
        $this->filterednumericrows = $filteredrows;
    }

    /**
     * Stage 2: Hydrate formatted display cells, localized tooltips, and URLs for a row slice.
     *
     * @param array<stdClass> $numericrows Lightweight rows from build_numeric_rows().
     * @return array<stdClass> Display-ready rows for templates and exporters.
     */
    protected function hydrate_student_rows(array $numericrows): array {
        if (empty($numericrows)) {
            return [];
        }

        $hasstudentgradesplugin = (\core_component::get_plugin_directory('report', 'studentgrades') !== null);
        $canviewoverview = has_capability('moodle/grade:viewall', \context_system::instance());
        $colors = self::get_color_settings();
        $dateformat = get_string('strftimedatetimeshort', 'langconfig');
        $inprogstr = get_string('status_inprogress', 'report_programreport');

        $statuslabels = [
            'completed' => get_string('status_completed', 'report_programreport'),
            'passed' => get_string('status_passed', 'report_programreport'),
            'failed' => get_string('status_failed', 'report_programreport'),
            'inprogress' => $inprogstr,
            'notenrolled' => get_string('status_notenrolled', 'report_programreport'),
            'notstarted' => get_string('status_notstarted', 'report_programreport'),
        ];

        $badgeclasses = [
            'completed' => 'badge-completed',
            'passed' => 'badge-passed',
            'failed' => 'badge-failed',
            'inprogress' => 'badge-inprogress',
            'notenrolled' => 'badge-notenrolled',
        ];

        $badgecolors = [
            'completed' => $colors['grade_excellent'],
            'passed' => $colors['grade_good'],
            'failed' => $colors['grade_fail'],
            'inprogress' => $colors['grade_pass'],
            'notenrolled' => '#e9ecef',
        ];

        $hydrated = [];
        foreach ($numericrows as $row) {
            $uid = (int)$row->userid;

            if ($hasstudentgradesplugin) {
                $urlparams = [
                    'userid' => $uid,
                    'program' => $this->programkey,
                ];
                if ($this->returnurl !== null) {
                    $urlparams['returnurl'] = $this->returnurl->out(false);
                }
                $studenturl = new moodle_url('/report/studentgrades/index.php', $urlparams);
            } else if ($canviewoverview) {
                $studenturl = new moodle_url('/grade/report/overview/index.php', ['userid' => $uid]);
            } else {
                $studenturl = new moodle_url('/user/profile.php', ['id' => $uid]);
            }

            $cells = [];
            foreach ($row->courses as $nc) {
                $cid = (int)$nc->courseid;
                $completeddate = $nc->completedtime > 0 ? userdate($nc->completedtime, $dateformat) : '';
                $rawmaxformatted = format_float($nc->rawmax, 2);
                $passmarkformatted = $nc->passmark > 0 ? format_float($nc->passmark, 2) : '-';
                $rawgradeformatted = $nc->rawgrade !== null ? format_float($nc->rawgrade, 2) : '-';

                if ($nc->is_scale) {
                    $percentageformatted = $nc->scalegradelabel;
                    $tooltip = get_string('scalegradeitemdetails', 'report_programreport', (object)[
                        'scalevalue' => $nc->scalegradelabel,
                        'gradepass' => $nc->scalepasslabel,
                    ]);
                } else {
                    if ($nc->percentage !== null) {
                        $percentageformatted = number_format($nc->percentage, 1) . '%';
                    } else if ($nc->is_completed) {
                        $percentageformatted = '100%';
                    } else if ($nc->is_enrolled) {
                        $percentageformatted = $inprogstr;
                    } else {
                        $percentageformatted = '-';
                    }
                    $tooltip = get_string('gradeitemdetails', 'report_programreport', (object)[
                        'rawgrade' => $rawgradeformatted,
                        'rawgrademax' => $rawmaxformatted,
                        'gradepass' => $passmarkformatted,
                    ]);
                }

                if ($completeddate !== '') {
                    $tooltip .= ' | ' . get_string('completedon', 'report_programreport', $completeddate);
                }

                $graderurl = new moodle_url('/grade/report/user/index.php', [
                    'id' => $cid,
                    'userid' => $uid,
                ]);

                $cells[] = (object)[
                    'courseid' => $cid,
                    'coursename' => $nc->coursename,
                    'status' => $nc->status,
                    'status_label' => $statuslabels[$nc->status] ?? $nc->status,
                    'badge_class' => $badgeclasses[$nc->status] ?? 'badge-notenrolled',
                    'badge_color' => $badgecolors[$nc->status] ?? '#e9ecef',
                    'percentage' => $nc->percentage,
                    'percentage_formatted' => $percentageformatted,
                    'raw_grade' => $rawgradeformatted,
                    'raw_max' => $rawmaxformatted,
                    'pass_mark' => $passmarkformatted,
                    'has_grade' => $nc->has_grade,
                    'is_scale' => $nc->is_scale,
                    'is_enrolled' => $nc->is_enrolled,
                    'is_completed' => $nc->is_completed,
                    'completed_date' => $completeddate,
                    'tooltip' => $tooltip,
                    'grader_url' => $graderurl->out(false),
                ];
            }

            $progavgformatted = $row->prog_avg !== null ? number_format($row->prog_avg, 1) . '%' : '-';
            if ($row->prog_status === 'completed') {
                $progbadge = 'badge-completed';
                $progcolor = $colors['grade_excellent'];
            } else if ($row->prog_status === 'inprogress') {
                $progbadge = 'badge-inprogress';
                $progcolor = $colors['grade_pass'];
            } else {
                $progbadge = 'badge-notstarted';
                $progcolor = '#6c757d';
            }

            $hydrated[] = (object)[
                'userid' => $uid,
                'fullname' => $row->fullname,
                'idnumber' => $row->idnumber,
                'email' => $row->email,
                'student_url' => $studenturl->out(false),
                'courses' => $cells,
                'completed_count' => $row->completed_count,
                'total_courses_count' => $row->total_courses_count,
                'completed_ratio' => "{$row->completed_count} / {$row->total_courses_count}",
                'prog_avg' => $row->prog_avg,
                'prog_avg_formatted' => $progavgformatted,
                'prog_status' => $row->prog_status,
                'prog_status_label' => $statuslabels[$row->prog_status] ?? $row->prog_status,
                'prog_status_badge' => $progbadge,
                'prog_status_color' => $progcolor,
            ];
        }

        return $hydrated;
    }

    /**
     * Sort lightweight or hydrated student rows server-side with null values placed last.
     *
     * @param array<stdClass> $rows Student matrix rows.
     * @param string $sort Sort column ('name', 'idnumber', 'completed', 'avg', or 'course_<id>').
     * @param string $dir Sort direction ('asc' or 'desc').
     * @return array<stdClass> Sorted rows.
     */
    public static function sort_rows(array $rows, string $sort = 'name', string $dir = 'asc'): array {
        if (count($rows) <= 1) {
            return $rows;
        }

        $desc = (strtolower($dir) === 'desc');
        $courseid = 0;
        if (preg_match('/^course_(\d+)$/', $sort, $matches)) {
            $courseid = (int)$matches[1];
        }

        $sorted = array_values($rows);
        usort($sorted, function ($a, $b) use ($sort, $desc, $courseid) {
            $cmp = 0;

            if ($courseid > 0) {
                $cella = $a->courses[$courseid] ?? null;
                $cellb = $b->courses[$courseid] ?? null;
                if ($cella === null) {
                    foreach ($a->courses as $c) {
                        if ((int)$c->courseid === $courseid) {
                            $cella = $c;
                            break;
                        }
                    }
                }
                if ($cellb === null) {
                    foreach ($b->courses as $c) {
                        if ((int)$c->courseid === $courseid) {
                            $cellb = $c;
                            break;
                        }
                    }
                }

                $vala = $cella ? $cella->percentage : null;
                $valb = $cellb ? $cellb->percentage : null;
                if ($vala === null && $valb !== null) {
                    return 1;
                }
                if ($valb === null && $vala !== null) {
                    return -1;
                }
                if ($vala !== null && $valb !== null) {
                    $cmp = $vala <=> $valb;
                    if ($desc) {
                        $cmp = -$cmp;
                    }
                }
            } else if ($sort === 'avg') {
                $vala = $a->prog_avg;
                $valb = $b->prog_avg;
                if ($vala === null && $valb !== null) {
                    return 1;
                }
                if ($valb === null && $vala !== null) {
                    return -1;
                }
                if ($vala !== null && $valb !== null) {
                    $cmp = $vala <=> $valb;
                    if ($desc) {
                        $cmp = -$cmp;
                    }
                }
            } else if ($sort === 'completed') {
                $cmp = (int)$a->completed_count <=> (int)$b->completed_count;
                if ($desc) {
                    $cmp = -$cmp;
                }
            } else if ($sort === 'idnumber') {
                $cmp = strnatcasecmp((string)($a->idnumber ?? ''), (string)($b->idnumber ?? ''));
                if ($desc) {
                    $cmp = -$cmp;
                }
            } else {
                $cmp = strcasecmp((string)$a->fullname, (string)$b->fullname);
                if ($desc) {
                    $cmp = -$cmp;
                }
            }

            if ($cmp !== 0) {
                return $cmp;
            }

            $namecmp = strcasecmp((string)$a->fullname, (string)$b->fullname);
            if ($namecmp !== 0) {
                return $namecmp;
            }
            return (int)$a->userid <=> (int)$b->userid;
        });

        return $sorted;
    }

    /**
     * Compute cohort KPIs from the full cohort and course column stats from filtered rows.
     */
    protected function compute_aggregates(): void {
        $isfiltered = ($this->search !== '' || $this->statusfilter !== 'all' ||
            $this->cohortid > 0 || $this->groupname !== '');
        $summary = self::calculate_aggregates_from_rows(
            $this->allnumericrows,
            $this->filterednumericrows,
            $this->courses,
            $isfiltered
        );
        $this->kpimetrics = $summary['kpis'];
        $this->coursestats = $summary['coursestats'];
    }

    /**
     * Pure aggregate computation helper shared by runtime reporting and unit tests.
     *
     * @param array $allrows All students in the program (used for top cohort KPIs).
     * @param array $filteredrows Active filtered student subset (used for column footer stats).
     * @param array $courses Program course records.
     * @param bool $isfiltered Whether search or filters are currently active.
     * @return array{kpis: array, coursestats: array}
     */
    public static function calculate_aggregates_from_rows(
        array $allrows,
        array $filteredrows,
        array $courses,
        bool $isfiltered = false
    ): array {
        $totalall = count($allrows);
        $totalfiltered = count($filteredrows);
        $totalcourses = count($courses);

        if ($totalall === 0 || $totalcourses === 0) {
            return [
                'kpis' => [
                    'total_students' => 0,
                    'filtered_students' => 0,
                    'total_courses' => $totalcourses,
                    'completion_rate_formatted' => '0.0%',
                    'cohort_average_formatted' => '-',
                    'is_filtered' => $isfiltered,
                    'filtered_text' => '',
                ],
                'coursestats' => [],
            ];
        }

        // Top KPI cards always reflect the full cohort.
        $completedstudents = 0;
        $totalgradesum = 0.0;
        $totalgradecount = 0;

        foreach ($allrows as $row) {
            if ($row->prog_status === 'completed') {
                $completedstudents++;
            }
            if ($row->prog_avg !== null) {
                $totalgradesum += $row->prog_avg;
                $totalgradecount++;
            }
        }

        $completionrate = round(($completedstudents / $totalall) * 100.0, 1);
        $cohortavg = $totalgradecount > 0 ? round($totalgradesum / $totalgradecount, 1) : null;

        $filteredtext = $isfiltered
            ? get_string('filteredcount', 'report_programreport', (object)[
                'filtered' => $totalfiltered,
                'total' => $totalall,
            ])
            : '';

        $kpis = [
            'total_students' => $totalall,
            'filtered_students' => $totalfiltered,
            'total_courses' => $totalcourses,
            'completion_rate_formatted' => number_format($completionrate, 1) . '%',
            'cohort_average_formatted' => $cohortavg !== null ? number_format($cohortavg, 1) . '%' : '-',
            'is_filtered' => $isfiltered,
            'filtered_text' => $filteredtext,
        ];

        // Course column footer stats reflect the currently displayed (filtered) student subset.
        $columntotals = [];
        foreach ($courses as $course) {
            $cid = (int)$course->id;
            $columntotals[$cid] = [
                'courseid' => $cid,
                'coursename' => $course->fullname,
                'scores_sum' => 0.0,
                'scores_count' => 0,
                'enrolled_count' => 0,
                'passed_count' => 0,
                'completed_count' => 0,
            ];
        }

        foreach ($filteredrows as $row) {
            foreach ($row->courses as $c) {
                $cid = (int)$c->courseid;
                if (!isset($columntotals[$cid])) {
                    continue;
                }

                if (!empty($c->is_enrolled) || !empty($c->is_completed) || !empty($c->has_grade)) {
                    $columntotals[$cid]['enrolled_count']++;
                }

                if (!empty($c->is_completed)) {
                    $columntotals[$cid]['completed_count']++;
                }

                if ($c->percentage !== null) {
                    $columntotals[$cid]['scores_sum'] += $c->percentage;
                    $columntotals[$cid]['scores_count']++;
                    if ($c->status === 'passed' || $c->status === 'completed') {
                        $columntotals[$cid]['passed_count']++;
                    }
                }
            }
        }

        $coursestats = [];
        foreach ($columntotals as $cid => $stat) {
            $scount = $stat['scores_count'];
            $cavg = $scount > 0 ? round($stat['scores_sum'] / $scount, 1) : null;
            $passrate = $scount > 0 ? round(($stat['passed_count'] / $scount) * 100.0, 1) : null;
            $tooltip = get_string('passrate_tooltip', 'report_programreport', (object)[
                'passed' => $stat['passed_count'],
                'graded' => $scount,
                'enrolled' => $stat['enrolled_count'],
            ]);

            $coursestats[] = (object)[
                'courseid' => $cid,
                'coursename' => $stat['coursename'],
                'average' => $cavg,
                'average_formatted' => $cavg !== null ? number_format($cavg, 1) . '%' : '-',
                'pass_rate' => $passrate,
                'pass_rate_formatted' => $passrate !== null ? number_format($passrate, 1) . '%' : '-',
                'pass_rate_tooltip' => $tooltip,
                'passed_count' => $stat['passed_count'],
                'graded_count' => $scount,
                'enrolled_count' => $stat['enrolled_count'],
                'completed_count' => $stat['completed_count'],
            ];
        }

        return [
            'kpis' => $kpis,
            'coursestats' => $coursestats,
        ];
    }

    /**
     * Initialize empty state when no program or courses are selected.
     */
    protected function init_empty_state(): void {
        $this->courses = [];
        $this->allnumericrows = [];
        $this->filterednumericrows = [];
        $this->coursestats = [];
        $this->kpimetrics = [
            'total_students' => 0,
            'filtered_students' => 0,
            'total_courses' => 0,
            'completion_rate_formatted' => '0.0%',
            'cohort_average_formatted' => '-',
            'is_filtered' => false,
            'filtered_text' => '',
        ];
    }

    /**
     * Get program info object.
     *
     * @return stdClass|null
     */
    public function get_program_info(): ?stdClass {
        $this->calculate();
        return $this->programinfo;
    }

    /**
     * Get curriculum courses in sequence.
     *
     * @return array
     */
    public function get_courses(): array {
        $this->calculate();
        return $this->courses;
    }

    /**
     * Get all filtered student rows hydrated for exports.
     *
     * @return array
     */
    public function get_filtered_student_rows(): array {
        $this->calculate();
        return $this->hydrate_student_rows($this->filterednumericrows);
    }

    /**
     * Get paged slice of student rows lazily hydrated strictly for web display.
     *
     * @return array
     */
    public function get_paged_student_rows(): array {
        $this->calculate();
        if ($this->perpage <= 0) {
            return $this->hydrate_student_rows($this->filterednumericrows);
        }
        $offset = $this->page * $this->perpage;
        $slice = array_slice($this->filterednumericrows, $offset, $this->perpage);
        return $this->hydrate_student_rows($slice);
    }

    /**
     * Get KPI cards data.
     *
     * @return array
     */
    public function get_kpi_metrics(): array {
        $this->calculate();
        return $this->kpimetrics;
    }

    /**
     * Get course column footer statistics.
     *
     * @return array
     */
    public function get_course_stats(): array {
        $this->calculate();
        return $this->coursestats;
    }

    /**
     * Get pagination metadata and page link objects.
     *
     * @param moodle_url $baseurl
     * @return stdClass
     */
    public function get_pagination(moodle_url $baseurl): stdClass {
        $this->calculate();
        $total = count($this->filterednumericrows);
        $perpage = $this->perpage;
        $currentpage = $this->page;

        if ($perpage <= 0 || $total <= $perpage) {
            return (object)[
                'has_pages' => false,
                'total_records' => $total,
                'page' => 0,
                'total_pages' => 1,
                'pages' => [],
            ];
        }

        $totalpages = (int)ceil($total / $perpage);
        $pages = [];

        // Build window of visible page numbers.
        $start = max(0, $currentpage - 3);
        $end = min($totalpages - 1, $currentpage + 3);

        for ($p = $start; $p <= $end; $p++) {
            $url = new moodle_url($baseurl, ['page' => $p]);
            $pages[] = [
                'number' => $p + 1,
                'page' => $p,
                'url' => $url->out(false),
                'is_active' => ($p === $currentpage),
            ];
        }

        $prevurl = null;
        if ($currentpage > 0) {
            $u = new moodle_url($baseurl, ['page' => $currentpage - 1]);
            $prevurl = $u->out(false);
        }

        $nexturl = null;
        if ($currentpage < $totalpages - 1) {
            $u = new moodle_url($baseurl, ['page' => $currentpage + 1]);
            $nexturl = $u->out(false);
        }

        $firsturl = null;
        if ($currentpage > 0) {
            $u = new moodle_url($baseurl, ['page' => 0]);
            $firsturl = $u->out(false);
        }

        $lasturl = null;
        if ($currentpage < $totalpages - 1) {
            $u = new moodle_url($baseurl, ['page' => $totalpages - 1]);
            $lasturl = $u->out(false);
        }

        $from = ($currentpage * $perpage) + 1;
        $to = min($total, ($currentpage + 1) * $perpage);

        return (object)[
            'has_pages' => true,
            'total_records' => $total,
            'page' => $currentpage,
            'total_pages' => $totalpages,
            'showing_text' => get_string('showingstudents', 'report_programreport', (object)[
                'from' => $from,
                'to' => $to,
                'total' => $total,
            ]),
            'first_url' => $firsturl,
            'prev_url' => $prevurl,
            'next_url' => $nexturl,
            'last_url' => $lasturl,
            'pages' => $pages,
        ];
    }
}
