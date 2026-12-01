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
 * English language strings for report_programreport.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Program Report';
$string['programreport:view'] = 'View Program Report';
$string['programreport:viewall'] = 'View all programs in Program Report';
$string['privacy:metadata:preference:lastprogram'] = 'Stores the key of the last academic program viewed by the user for convenience on next visit.';

// General & Navigation.
$string['selectprogram'] = 'Select Program';
$string['selectprogram_help'] = 'Choose an academic program or course category from Open LMS Programs, MuTMS Programs, or Course Categories to display the complete student-by-course matrix report.';
$string['noprogramsfound'] = 'No active academic programs or accessible course categories found. Please ensure that Open LMS Programs (enrol_programs), MuTMS Programs (tool_muprog), or Course Category mode are enabled and configured.';
$string['noprogramselected'] = 'Please select an academic program from the dropdown above to view the matrix report.';
$string['nostudentsinprogram'] = 'No students match the current selection or are allocated to this program.';
$string['nocoursesinprogram'] = 'No courses have been configured in this program\'s curriculum sequence.';
$string['eventreportviewed'] = 'Program report viewed';
$string['eventreportexported'] = 'Program report exported';

// KPI Metrics.
$string['kpi_totalstudents'] = 'Total Students';
$string['kpi_totalcourses'] = 'Curriculum Courses';
$string['kpi_completionrate'] = 'Program Completion Rate';
$string['kpi_cohortaverage'] = 'Cohort Average';

// Filters & Controls.
$string['search_placeholder'] = 'Search by student name, ID or email...';
$string['filter_all'] = 'All Students';
$string['filter_completed'] = 'Completed Program';
$string['filter_inprogress'] = 'In Progress';
$string['filter_notstarted'] = 'Not Started';
$string['filter_status'] = 'Status';
$string['perpage'] = 'Per page';
$string['all'] = 'All';
$string['filter_button'] = 'Apply Filters';
$string['reset_filters'] = 'Reset filters';
$string['filter_cohort'] = 'Cohort';
$string['filter_cohort_all'] = 'All Cohorts';
$string['filter_group'] = 'Group';
$string['filter_group_all'] = 'All Groups';
$string['program_search_placeholder'] = 'Search programs or categories...';
$string['program_search_noresults'] = 'No matching programs or categories found';
$string['source_enrol_programs'] = 'Open LMS Programs';
$string['source_tool_muprog'] = 'MuTMS Programs';
$string['source_category'] = 'Course Categories';
$string['sortby'] = 'Sort by {$a}';
$string['sort_asc'] = 'Ascending';
$string['sort_desc'] = 'Descending';

// Table Columns & Data.
$string['student'] = 'Student';
$string['idnumber'] = 'ID Number';
$string['email'] = 'Email';
$string['completedcourses'] = 'Completed';
$string['progavg'] = 'Program Avg';
$string['progstatus'] = 'Program Status';
$string['courseaverages'] = 'Course Averages';
$string['passrate'] = 'Pass Rate';
$string['completedcount'] = 'Completed Count';
$string['showingstudents'] = 'Showing {$a->from}–{$a->to} of {$a->total} students';
$string['filteredcount'] = 'Filtered: {$a->filtered} of {$a->total} students';
$string['passrate_tooltip'] = '{$a->passed} passed out of {$a->graded} graded ({$a->enrolled} enrolled)';

// Pagination Accessibility.
$string['pagination_aria'] = 'Program matrix pagination';
$string['pagination_first'] = 'First page';
$string['pagination_previous'] = 'Previous page';
$string['pagination_next'] = 'Next page';
$string['pagination_last'] = 'Last page';

// Status labels & badges.
$string['status_completed'] = 'Completed';
$string['status_inprogress'] = 'In Progress';
$string['status_notstarted'] = 'Not Started';
$string['status_passed'] = 'Passed';
$string['status_failed'] = 'Failed';
$string['status_notenrolled'] = 'Not Enrolled';

// Exports.
$string['export'] = 'Export';
$string['export_excel'] = 'Export to Excel (.xlsx)';
$string['export_csv'] = 'Export to CSV';
$string['export_pdf'] = 'Export to PDF (Landscape)';
$string['exportmeta_generated'] = 'Generated: {$a}';

// Tooltips & Links.
$string['viewstudentreport'] = 'View student grade report';
$string['viewcourse'] = 'View course';
$string['gradeitemdetails'] = 'Score: {$a->rawgrade} / {$a->rawgrademax} (Pass: {$a->gradepass})';
$string['scalegradeitemdetails'] = 'Scale grade: {$a->scalevalue} (Pass: {$a->gradepass})';
$string['completedon'] = 'Completed on {$a}';
$string['sticky_columns_hint'] = 'Scroll horizontally to view all courses. The student column remains pinned.';

// Admin Settings.
$string['brandingsettings'] = 'Branding & Logo Settings';
$string['brandingsettingsdesc'] = 'Upload your organization logo and choose theme colors for report headers, badges, and export files.';
$string['inheritstudentgradesbranding'] = 'Inherit branding from Student Course Grades';
$string['inheritstudentgradesbrandingdesc'] = 'When enabled, use the logo and color settings configured in report_studentgrades when available before falling back to Program Report settings.';
$string['reportlogo'] = 'Report Header Logo';
$string['reportlogodesc'] = 'Upload a raster image logo (PNG, JPG, GIF) to appear in the web header and PDF exports.';
$string['colorsettings'] = 'Color Palette Settings';
$string['colorsettingsdesc'] = 'Customize brand and status badge colors across web views, Excel, and PDF exports.';
$string['headerprimarycolor'] = 'Header Primary Color';
$string['headerprimarycolordesc'] = 'Primary brand color for report headers, accents, and export tables.';
$string['headersecondarycolor'] = 'Header Secondary Color';
$string['headersecondarycolordesc'] = 'Secondary accent color used in branded exports and highlights.';
$string['gradeexcellentcolor'] = 'Completed Status Color';
$string['gradeexcellentcolordesc'] = 'Badge color for courses completed by the student.';
$string['gradegoodcolor'] = 'Passed Status Color';
$string['gradegoodcolordesc'] = 'Badge color for courses where the passing grade has been met.';
$string['gradepasscolor'] = 'In Progress Status Color';
$string['gradepasscolordesc'] = 'Badge color for active enrolled courses still in progress.';
$string['gradefailcolor'] = 'Failed Status Color';
$string['gradefailcolordesc'] = 'Badge color for courses below the configured passing grade.';

// Course Category Mode Settings.
$string['categorysettings'] = 'Course Category Mode Settings';
$string['categorysettingsdesc'] = 'Configure whether standard Moodle course categories appear alongside academic programs as selectable report scopes.';
$string['enablecategories'] = 'Enable Course Categories';
$string['enablecategoriesdesc'] = 'When enabled, visible Moodle course categories containing courses can be selected as a fallback curriculum scope.';
$string['includesubcategories'] = 'Include Subcategories';
$string['includesubcategoriesdesc'] = 'Include courses located inside nested child categories when a parent category is selected.';
$string['maxcategorycourses'] = 'Maximum Courses per Category';
$string['maxcategorycoursesdesc'] = 'Cap the maximum number of courses loaded for a single category matrix (0 = unlimited). Helps prevent huge matrix rendering.';
