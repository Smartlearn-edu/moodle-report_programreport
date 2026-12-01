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
 * Main controller for report_programreport.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use report_programreport\event\report_exported;
use report_programreport\event\report_viewed;
use report_programreport\exporter;
use report_programreport\matrix_builder;
use report_programreport\program_helper;

require_login();

$systemcontext = \context_system::instance();
require_capability('report/programreport:view', $systemcontext);

$PAGE->set_context($systemcontext);
$PAGE->set_url('/report/programreport/index.php');

$programkey = optional_param('program', '', PARAM_ALPHANUMEXT);
$page = optional_param('page', 0, PARAM_INT);
$rawperpage = optional_param('perpage', 50, PARAM_INT);
$perpage = in_array($rawperpage, matrix_builder::ALLOWED_PERPAGE, true) ? $rawperpage : 50;
$search = optional_param('search', '', PARAM_TEXT);
$statusfilter = optional_param('status', 'all', PARAM_ALPHA);
$cohortid = optional_param('cohort', 0, PARAM_INT);
$groupname = optional_param('group', '', PARAM_TEXT);
$sort = optional_param('sort', 'name', PARAM_ALPHANUMEXT);
$dir = optional_param('dir', 'asc', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHANUMEXT);

// Remember and restore last selected program preference.
if (empty($programkey)) {
    $lastprogram = get_user_preferences('report_programreport_lastprogram', '');
    if (!empty($lastprogram)) {
        $programkey = $lastprogram;
    }
}

// Fetch all available active programs and course categories.
$availableprograms = program_helper::get_all_accessible_programs();

// Reject stale or archived program keys and clear invalid preference.
if (!empty($programkey) && !isset($availableprograms[$programkey])) {
    $programkey = '';
    unset_user_preference('report_programreport_lastprogram');
}

// If still empty and only one item exists, automatically select it.
if (empty($programkey) && count($availableprograms) === 1) {
    $firstprog = reset($availableprograms);
    $programkey = $firstprog->key;
}

// Persist current curriculum choice if valid.
if (!empty($programkey) && isset($availableprograms[$programkey])) {
    set_user_preference('report_programreport_lastprogram', $programkey);
}

// Build matrix data.
$builder = new matrix_builder(
    $programkey,
    $page,
    $perpage,
    $search,
    $statusfilter,
    $cohortid,
    $groupname,
    $sort,
    $dir
);
$activesort = $builder->get_sort();
$activedir = $builder->get_dir();

// Standard base URL preserving active filters and sorting.
$baseurl = new moodle_url('/report/programreport/index.php', [
    'program' => $programkey,
    'perpage' => $perpage,
    'search' => $search,
    'status' => $statusfilter,
    'cohort' => $cohortid,
    'group' => $groupname,
    'sort' => $activesort,
    'dir' => $activedir,
]);
$builder->set_return_url($baseurl);

// Handle export actions immediately before rendering layout.
if (!empty($action) && !empty($programkey)) {
    $exportmap = [
        'export_excel' => 'excel',
        'exportexcel' => 'excel',
        'export_csv' => 'csv',
        'exportcsv' => 'csv',
        'export_pdf' => 'pdf',
        'exportpdf' => 'pdf',
    ];

    if (isset($exportmap[$action])) {
        require_sesskey();
        $exportformat = $exportmap[$action];
        $rows = $builder->get_filtered_student_rows();

        $event = report_exported::create([
            'context' => $systemcontext,
            'other' => [
                'programkey' => $programkey,
                'format' => $exportformat,
                'rowcount' => count($rows),
            ],
        ]);
        $event->trigger();

        if ($exportformat === 'excel') {
            exporter::export_excel($builder);
        } else if ($exportformat === 'csv') {
            exporter::export_csv($builder);
        } else if ($exportformat === 'pdf') {
            exporter::export_pdf($builder);
        }
    }
}

$baseurlbare = new moodle_url('/report/programreport/index.php');

$PAGE->set_url($baseurl);
$PAGE->set_context($systemcontext);
$PAGE->set_title(get_string('pluginname', 'report_programreport'));
$PAGE->set_heading(get_string('pluginname', 'report_programreport'));
$PAGE->set_pagelayout('report');
$PAGE->requires->js_call_amd('report_programreport/matrix', 'init', [['baseurl' => $baseurlbare->out(false)]]);

// Trigger view event.
$event = report_viewed::create([
    'context' => $systemcontext,
    'other' => ['programkey' => $programkey],
]);
$event->trigger();

// Group accessible items cleanly by source type for <optgroup>.
$grouped = [];
foreach ($availableprograms as $pkey => $pobj) {
    $groupkey = $pobj->source ?? 'other';
    if (!isset($grouped[$groupkey])) {
        $grouped[$groupkey] = [
            'label' => $pobj->sourcelabel ?? $groupkey,
            'items' => [],
        ];
    }
    $grouped[$groupkey]['items'][] = [
        'key' => $pkey,
        'fullname' => $pobj->fullname,
        'is_selected' => ($pkey === $programkey),
    ];
}
$programgroups = array_values($grouped);

// Cohort and group filter options for the selected curriculum item.
$cohortoptions = [];
$groupoptions = [];
if (!empty($programkey)) {
    foreach (program_helper::get_available_cohorts($programkey) as $cobj) {
        $cohortoptions[] = [
            'id' => $cobj->id,
            'name' => $cobj->name,
            'is_selected' => ((int)$cobj->id === $cohortid),
        ];
    }
    foreach (program_helper::get_available_groups($programkey) as $gname) {
        $groupoptions[] = [
            'name' => $gname,
            'is_selected' => ($gname === $groupname),
        ];
    }
}

$programinfo = $builder->get_program_info();
$kpis = $builder->get_kpi_metrics();
$courses = $builder->get_courses();
$pagedstudents = $builder->get_paged_student_rows();
$coursestats = $builder->get_course_stats();
$pagination = $builder->get_pagination($baseurl);

// Build sort helper for header links.
$buildsortmeta = function (string $col, string $defaultdir = 'asc') use ($baseurl, $activesort, $activedir): array {
    $isactive = ($activesort === $col);
    $nextdir = $isactive ? (($activedir === 'asc') ? 'desc' : 'asc') : $defaultdir;
    $icon = $isactive ? (($activedir === 'asc') ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
    $url = new moodle_url($baseurl, ['sort' => $col, 'dir' => $nextdir, 'page' => 0]);
    return [
        'url' => $url->out(false),
        'icon' => $icon,
        'is_active' => $isactive,
    ];
};

$coursesdata = [];
foreach ($courses as $c) {
    $sortmeta = $buildsortmeta('course_' . $c->id, 'desc');
    $coursesdata[] = (object)[
        'id' => $c->id,
        'fullname' => $c->fullname,
        'shortname' => $c->shortname,
        'idnumber' => $c->idnumber ?? '',
        'sort_url' => $sortmeta['url'],
        'sort_icon' => $sortmeta['icon'],
        'sort_active' => $sortmeta['is_active'],
    ];
}

$sortstudent = $buildsortmeta('name', 'asc');
$sortcompleted = $buildsortmeta('completed', 'desc');
$sortavg = $buildsortmeta('avg', 'desc');

// Build scoped CSS custom properties from configured branding colors.
$colors = matrix_builder::get_color_settings();
$brandingparts = [
    '--pr-primary: ' . $colors['header_primary'],
    '--pr-secondary: ' . $colors['header_secondary'],
    '--pr-completed: ' . $colors['grade_excellent'],
    '--pr-completed-text: ' . matrix_builder::get_contrast_text_color($colors['grade_excellent']),
    '--pr-passed: ' . $colors['grade_good'],
    '--pr-passed-text: ' . matrix_builder::get_contrast_text_color($colors['grade_good']),
    '--pr-inprogress: ' . $colors['grade_pass'],
    '--pr-inprogress-text: ' . matrix_builder::get_contrast_text_color($colors['grade_pass']),
    '--pr-failed: ' . $colors['grade_fail'],
    '--pr-failed-text: ' . matrix_builder::get_contrast_text_color($colors['grade_fail']),
];
$brandingstyle = implode('; ', $brandingparts) . ';';

// URLs for export buttons protected by sesskey.
$exportexcelurl = new moodle_url($baseurl, ['action' => 'export_excel', 'sesskey' => sesskey()]);
$exportcsvurl = new moodle_url($baseurl, ['action' => 'export_csv', 'sesskey' => sesskey()]);
$exportpdfurl = new moodle_url($baseurl, ['action' => 'export_pdf', 'sesskey' => sesskey()]);
$reseturl = new moodle_url('/report/programreport/index.php', ['program' => $programkey]);

$templatedata = [
    'pluginname' => get_string('pluginname', 'report_programreport'),
    'sitename' => format_string($SITE->fullname, true, ['context' => $systemcontext]),
    'branding_style' => $brandingstyle,
    'logo_url' => exporter::get_report_logo_url(50),
    'has_programs' => !empty($availableprograms),
    'show_program_search' => (count($availableprograms) > 5),
    'program_groups' => $programgroups,
    'has_selected_program' => !empty($programkey) && ($programinfo !== null),
    'selected_program_key' => $programkey,
    'selected_program_name' => $programinfo ? $programinfo->fullname : '',
    'search_query' => $search,
    'status_filter' => $statusfilter,
    'status_all_selected' => ($statusfilter === 'all'),
    'status_completed_selected' => ($statusfilter === 'completed'),
    'status_inprogress_selected' => ($statusfilter === 'inprogress'),
    'status_notstarted_selected' => ($statusfilter === 'notstarted'),
    'has_cohorts' => !empty($cohortoptions),
    'cohort_options' => $cohortoptions,
    'has_groups' => !empty($groupoptions),
    'group_options' => $groupoptions,
    'active_sort' => $activesort,
    'active_dir' => $activedir,
    'sort_student_url' => $sortstudent['url'],
    'sort_student_icon' => $sortstudent['icon'],
    'sort_student_active' => $sortstudent['is_active'],
    'sort_completed_url' => $sortcompleted['url'],
    'sort_completed_icon' => $sortcompleted['icon'],
    'sort_completed_active' => $sortcompleted['is_active'],
    'sort_avg_url' => $sortavg['url'],
    'sort_avg_icon' => $sortavg['icon'],
    'sort_avg_active' => $sortavg['is_active'],
    'perpage_25_selected' => ($perpage === 25),
    'perpage_50_selected' => ($perpage === 50),
    'perpage_100_selected' => ($perpage === 100),
    'perpage_all_selected' => ($perpage === 0),
    'reset_url' => $reseturl->out(false),
    'export_excel_url' => $exportexcelurl->out(false),
    'export_csv_url' => $exportcsvurl->out(false),
    'export_pdf_url' => $exportpdfurl->out(false),
    'kpis' => $kpis,
    'courses' => $coursesdata,
    'has_courses' => !empty($coursesdata),
    'students' => $pagedstudents,
    'has_students' => !empty($pagedstudents),
    'course_stats' => $coursestats,
    'pagination' => $pagination,
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('report_programreport/index', $templatedata);
echo $OUTPUT->footer();
