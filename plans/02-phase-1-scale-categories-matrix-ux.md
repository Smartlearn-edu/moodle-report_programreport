# Phase 1: Scale-Safe Paging, Course Categories Mode & Matrix UX

| Attribute | Value |
| :--- | :--- |
| **Phase** | Phase 1 (Performance Scale, 10x TAM Expansion & Core UX) |
| **Target Release** | `v1.1.0-free` |
| **Version Pattern** | `YYYYMMDD01` (strictly 10-digit `INT(10)`) |
| **Edition** | **Free** (`main` branch — turns Free edition into the category leader on Moodle.org) |
| **Prerequisites** | Phase 0 complete (`v1.0.1-free`) |
| **Estimated Scope** | 2 engineering weeks |

---

## Goal & Business Impact

Phase 0 fixes correctness and compliance; Phase 1 unlocks massive adoption and large-site performance. Right now, `report_programreport` only works on sites running `enrol_programs` or `tool_muprog`, loads every student's cells/tooltips/URLs into PHP memory before slicing page 1, lacks vertical sticky headers and column sorting, exports percentages as un-computable Excel text strings, and crashes on 10,000+ user `IN (...)` parameter lists.

Phase 1 delivers true SQL-first pagination with chunked batch queries, **Course Categories mode** (letting every standard Moodle site use the matrix immediately), dual-sticky sortable tables, cohort/group filters, an AJAX searchable program selector, and true numeric Excel / resilient PDF exports.

---

## Workstream 1: SQL-First Pagination, Chunked Batches & Deduplicated Tree Parser

### 1.1 Split Aggregate Calculation From Page-Slice Cell Hydration (`classes/matrix_builder.php`)
* **Current Bottleneck:** `calculate()` executes Batch 2, 3, and 4 across *all* matching program users and constructs thousands of formatted `$cell` objects (`userdate()`, `format_float()`, `get_string('gradeitemdetails', ...)`, `new moodle_url()`) even when rendering only 25 rows on page 1.
* **Concrete Implementation:**
  1. **Chunked SQL Batch Helper:** Add `matrix_builder::fetch_chunked_records(string $sqltemplate, array $ids, string $idplaceholder, array $baseparams, int $chunksize = 500): array` iterating chunks of 500 IDs safely—eliminating PostgreSQL 65,535-parameter and Oracle 1,000-item `IN` limits.
  2. **Lightweight Numeric Pass for Cohort KPIs & Course Footer Stats:** Run numeric calculation over `(userid, courseid)` status/grade primitives (or SQL `GROUP BY` aggregates when no status filter is active) without building HTML/tooltip strings, `userdate()`, or `moodle_url` objects.
  3. **Lazy Row Hydration:** In web view, hydrate full `$cell` display objects (`tooltip`, `grader_url`, `student_url`, `completed_date`) **strictly for the current `$pageduserids` slice** (`25`/`50`/`100`). During full exports (`export_excel`, `export_csv`, `export_pdf`), stream row hydration per chunk cleanly to keep peak memory bounded.

### 1.2 Deduplicate Program Sequence Tree Traversal (`classes/program_helper.php`)
* **Current Defect:** `get_enrol_programs_course_ids_in_sequence()` (`#L143-L224`) and `get_muprog_course_ids_in_sequence()` (`#L232-L285`) copy-paste identical item-tree traversal logic.
* **Concrete Fix:** Extract one shared `parse_items_tree(string $table, int $programid): array` helper (attempting `\enrol_programs\local\content\top::load()` or `\tool_muprog\local\content\top::load()` safely when present, falling back cleanly to the unified DB tree parser).

---

## Workstream 2: Curriculum Source Abstraction — Course Categories Mode

### 2.1 Pluggable `curriculum_source` Architecture (`classes/source/`)
Only a fraction of Moodle sites install `enrol_programs` or `tool_muprog`, whereas **100% of Moodle sites organize curricula inside Course Categories**.

* **New Interface:** `classes/source/curriculum_source.php`:
  - `get_type(): string`
  - `get_accessible_items(int $viewerid): array`
  - `get_item_info(string $key): ?stdClass`
  - `get_course_ids(string $key): array`
  - `get_user_ids(string $key, array $filters = []): array`
* **Phase 1 Implementations:**
  1. `classes/source/enrol_programs_source.php` (`programs_<id>`)
  2. `classes/source/muprog_source.php` (`muprog_<id>`)
  3. `classes/source/category_source.php` (`cat_<id>`):
     - Lists non-empty visible Moodle Course Categories (`{course_categories}` ordered by `sortorder ASC`).
     - Admin setting toggle `include_subcategories` (or per-view checkbox) to pull courses recursively via category `path LIKE '/1/5/%'` ordered by `c.sortorder ASC`.
     - Derives allocated learners from distinct active student/participant enrolments (`ue.status = 0 AND e.status = 0` within `timestart`/`timeend` bounds, excluding pure non-graded teacher roles via configurable graded role filter `{grade_grades}` / `CFG->gradebookroles`).
* **Zero-Dependency Payoff:** Update `lang/en` (`noprogramsfound`) and `program_helper::is_available()` so any Moodle site gets immediate Course Category matrix reports out of the box.

---

## Workstream 3: True Numeric Excel, Logo Banner & Chunked Resilient PDF

### 3.1 Upgrade `exporter::export_excel()` (`classes/exporter.php#L45-L221`)
* **Numeric Score Cells:** Write numeric course percentages and `prog_avg` via `$worksheet->write_number($rowidx, $colidx, $c->percentage / 100, $fmtpct)` with `'num_format' => '0.0%'` (writing `'-'` via `write_string()` only when ungraded), enabling Excel sorting, conditional formatting, and downstream PivotTables.
* **Live Excel Summary Formulas:** Emit dynamic `=AVERAGE(...)` for Course Averages and `=COUNTIF(...)` / numeric counts in footer rows instead of frozen strings.
* **Formatting & Logo Banner:**
  - Compute and apply column widths (`set_column()`) based on header/content lengths (capped reasonably at 32 chars).
  - Freeze headers and student identifier columns (`$worksheet->freeze_panes(4, 3)`).
  - Apply status background fills matching configured palette colors (`settings.php`) via MoodleExcelWorkbook formats.
  - Embed the raster institution logo (`insert_bitmap()` when PNG/JPG/GIF exists) matching `README.md` and `settings.php` promises.

### 3.2 Harden `exporter::export_pdf()` (`classes/exporter.php#L336-L475`)
* **Parity Footer Row:** Add the missing `completedcount` summary row (`get_string('completedcount', 'report_programreport')`) matching Web, Excel, and CSV outputs.
* **Chunked Row Rendering & Wide-Curriculum Handling:**
  - Chunk table body output in batches of 25–30 student rows per `$pdf->writeHTML(...)` call (repeating `<thead>`) so large matrices do not exhaust PHP memory or TCPDF regex limits.
  - Auto-switch to **A3 Landscape** (or band course columns into clean page groups with repeating Student columns) when `$numcourses > 14`, eliminating crushed unreadable columns.

---

## Workstream 4: Matrix UX — Dual-Sticky Grid, Sorting, Cohort/Group Filters & AJAX Selector

### 4.1 Dual-Sticky Table & Column Sorting
* **Files:** `styles.css`, `templates/matrix_table.mustache`, `classes/matrix_builder.php`, `index.php`
* **Concrete Enhancements:**
  1. **Dual-Sticky Headers:** Wrap `.table-responsive` in a bounded vertical viewport (`max-height: 72vh; overflow: auto;`), pin `thead th` to `position: sticky; top: 0; z-index: 4;`, and raise the top-left corner `thead th.col-sticky-student` to `z-index: 6` (with RTL mirror).
  2. **Server-Side Column Sorting:** Add `sort` (`name` | `idnumber` | `completed` | `avg` | `course_<cid>`) and `dir` (`asc` | `desc`) parameters to `index.php` / `matrix_builder`, rendering clickable sortable headers in `matrix_table.mustache` with sort chevron icons.

### 4.2 Cohort & Course-Group Filters (`index.php`, `templates/index.mustache`, `classes/matrix_builder.php`)
* **Cohort Filter:** Populate dropdown of active Moodle cohorts (`{cohort}`) represented in the selected program/category, filtering via `{cohort_members}`.
* **Group Filter (Category/Program Courses):** When learners belong to named course groups matching a shared grouping or group name, optionally filter by group name.

### 4.3 AJAX Searchable Program/Category Selector (`classes/external/search_programs.php`)
* Fulfill the missing external endpoint referenced in `programreport_implementation_plan.md`:
  - `classes/external/search_programs.php` (`\core_external\external_api` with `validate_parameters()`, `validate_context()`, `require_capability('report/programreport:view', $context)`).
  - Register in `db/services.php`.
  - Upgrade the selector in `templates/index.mustache` + `amd/src/program_selector.js` (using Moodle core `core/form-autocomplete` or progressive enhancement when > 20 items exist) so universities with 500+ programs/categories can type to jump immediately.

---

## Workstream 5: Graceful Drill-Down & Cross-Suite Fallback

1. **Course & Student Links (`classes/matrix_builder.php#L258-L277`):**
   - Check `\core_component::get_plugin_directory('report', 'studentgrades') !== null` instead of raw `file_exists()` paths.
   - When `report_studentgrades` is installed, pass `'userid' => $uid, 'program' => $this->programkey, 'returnurl' => $baseurl->out(false)`.
   - When `report_studentgrades` is **not** installed, link student names to `/grade/report/overview/index.php?userid=<uid>` (cross-course core Moodle grade overview) with fallback to `/user/profile.php?id=<uid>` when lacking grade overview capability.
2. **Preserve Clean Standalone Value:** Ensure zero broken links, hidden references, or upsell popups appear if neither `local_smartreport` nor `report_studentgrades` is present.

---

## Verification & Testing Checklist

1. **Automated Tests (`tests/`):**
   - `tests/category_source_test.php`: verifies `cat_<id>` course ordering (`sortorder`), recursive subcategory inclusion toggle, active student derivation (`gradebookroles`), and exclusion of hidden/deleted users.
   - `tests/matrix_scale_test.php`: generates 1,500 synthetic enrolled users × 12 courses; verifies chunked preloading runs without exceeding `IN` parameter boundaries and computes matching KPIs for page 0 vs page 10.
   - `tests/search_programs_test.php`: tests `external_api` capability denial for unauthenticated/student users and accurate filtering across `programs_*`, `muprog_*`, and `cat_*`.
   - `tests/sorting_cohort_test.php`: verifies `sort=avg&dir=desc`, `sort=course_<id>`, and cohort filter isolation.
2. **Frontend Build & Validation:**
   ```bash
   npx grunt amd
   vendor/bin/phpunit --testsuite report_programreport_testsuite
   ```
   Verify `phplint`, `phpcs`, `mustache`, and Moodle validator pass with `0` errors.
3. **Manual Export & UI QA:**
   - Open exported `.xlsx` in LibreOffice / Excel → verify percentages are true numeric values (`0.0%`), `=AVERAGE()` calculates properly, and row 4 / column C stay frozen on scroll.
   - Export a 300-student × 18-course curriculum to PDF → verify A3/banded output renders cleanly without memory timeouts or missing `completedcount` footer row.
   - Test dual-sticky scrolling vertically and horizontally in both EN (LTR) and AR (RTL).

---

## Risks & Mitigations

| Risk | Likelihood | Impact | Mitigation |
| :--- | :---: | :---: | :--- |
| Course Categories with 50+ courses produce an unwieldy matrix width | Medium | Medium | Cap or paginate category course columns cleanly (e.g., show optional *"Max courses / compact shortname"* toggle + A3/banded PDF splits) and exclude hidden courses unless capability allows viewing hidden courses. |
| SQL-first KPI calculation diverges slightly from PHP row assembly on edge cases (e.g. mixed scale + value courses) | Medium | High | Keep one canonical numeric row evaluator running in lightweight chunked loops of 500 IDs (avoiding duplicate SQL vs PHP math formulas) while deferring `userdate()`, `moodle_url`, and tooltip string formatting strictly to the rendered page slice. |
| `insert_bitmap()` in `MoodleExcelWorkbook` fails on certain Moodle PHP/PhpSpreadsheet image formats | Low | Medium | Decode/write to a temporary `make_request_directory()` PNG path (converting JPEG/GIF via GD if installed) and clean up safely without breaking XLSX download on failure. |
