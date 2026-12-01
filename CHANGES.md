# Changelog

All notable changes to `report_programreport` are documented in this file.

## [v1.1.0-free] - 2026-11-28

### Added
- Pluggable `curriculum_source` architecture with `enrol_programs`, `tool_muprog`, and built-in Moodle Course Categories (`cat_<id>`) support.
- Course Category mode settings in Site Administration (`enable_categories`, `include_subcategories`, `max_category_courses`).
- External AJAX search service `report_programreport_search_programs` and debounced live search in the program/category selector.
- Cohort and Course Group filtering, plus server-side sorting across student and course columns (with null grades placed last).
- Numeric Excel exports with `0.0%` formatting, `=IFERROR(AVERAGE(...))` formulas, auto-fitted column widths, `D5` freeze panes, and logo embedding.
- Chunked A4/A3 PDF exports with `completedcount` summary row.
- PHPUnit tests for category source, scale/chunked fetching, AJAX search, sorting/cohort filtering, and Excel column letters.

- Added `RISK_PERSONAL` bitmask to `report/programreport:view` and `report/programreport:viewall` capabilities in `db/access.php`.
- Added `LICENSE` (GPL v3), `README.txt`, `.gitignore`, and GitHub Actions CI workflow (`.github/workflows/ci.yml`) for Moodle Plugins Directory publishing.

### Changed
- Scale-safe 500-ID chunked SQL fetching and lazy page-slice hydration in `matrix_builder`.
- Drill-down student links automatically fall back to `/grade/report/overview/index.php` if `report_studentgrades` is not installed.
- Updated `version.php` to `2026112801` (`requires` Moodle 4.5 LTS / `supported` 4.5–5.1).

## [v1.0.0] - 2026-11-10

### Added
- Initial release supporting `enrol_programs` and `tool_muprog` matrix reporting, KPI cards, sticky columns, branding settings, and Excel/CSV/PDF exports.
