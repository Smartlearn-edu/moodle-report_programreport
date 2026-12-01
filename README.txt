Program Report Plugin (report_programreport)
============================================

Version: v1.1.0-free
Release Date: November 2026
Compatibility: Moodle 4.5 LTS - 5.1 (PHP 8.1+)

DESCRIPTION
-----------
Program Report (report_programreport) provides an executive, program-centric
matrix view of student performance across academic programs and course
categories in Moodle. It aggregates an entire cohort within a curriculum scope,
mapping students against courses in sequence with KPI summaries, filtering,
sorting, and formatted exports.

FEATURES
--------
* Triple curriculum source support: Open LMS Programs (enrol_programs),
  MuTMS Programs (tool_muprog / enrol_muprog), and Moodle Course Categories
* Live debounced AJAX curriculum search (report_programreport_search_programs)
* Scale-safe 500-ID chunked SQL queries and lazy page-slice hydration
* Cohort and Course Group filtering plus server-side multi-column sorting
* Top KPI cards: Total Students, Curriculum Courses, Program Completion Rate,
  and Cohort Average
* Dual-sticky matrix table with RTL and light/dark theme support
* Excel (.xlsx), UTF-8 BOM CSV (with formula sanitization), and Landscape PDF
  exports
* Drill-down integration with report_studentgrades or Moodle's Overview grade
  report (/grade/report/overview/index.php)
* Site Administration branding, colors, and Course Category mode settings

PERMISSIONS
-----------
* report/programreport:view - View Program Report (RISK_PERSONAL)
* report/programreport:viewall - View all programs in Program Report (RISK_PERSONAL)

INSTALLATION
------------
1. Extract into /path/to/moodle/report/programreport/
2. Visit Site Administration > Notifications to complete installation/upgrade
3. Run `npx grunt amd` if modifying AMD source files in amd/src/
4. Access via Site Administration > Reports > Program Report

PRIVACY
-------
This plugin implements \core_privacy\local\metadata\provider and
\core_privacy\local\request\user_preference_provider in
classes/privacy/provider.php to declare and export the
report_programreport_lastprogram user preference. It does not store
additional personal data in custom database tables.

LICENSE
-------
GNU GPL v3 or later - https://www.gnu.org/copyleft/gpl.html
