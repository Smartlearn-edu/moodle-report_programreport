# Phase 0: Stabilization, Security Hardening, Zero N+1 & Moodle.org Readiness

| Attribute | Value |
| :--- | :--- |
| **Phase** | Phase 0 (Immediate Stabilization & Compliance) |
| **Target Release** | `v1.0.1-free` |
| **Version Pattern** | `YYYYMMDD01` (e.g., `2026120101`, strictly 10-digit `INT(10)`) |
| **Edition** | **Free** (`main` branch — Moodle Plugins Directory candidate) |
| **Prerequisites** | Baseline `report_programreport` `v1.0.0` (`2026111004`, commit `adef717`) |
| **Estimated Scope** | 4–5 engineering days |

---

## Goal & Business Impact

`report_programreport` `v1.0.0` currently ships with a misleading pass-rate calculation, an N+1 context-loading loop, disconnected admin color pickers, an invisible KPI icon, unguarded enrolment time windows, an incomplete Privacy API (`null_provider` while writing a user preference), CSV/CSRF vulnerabilities, inline JS, and 73 PHPCS errors + 19 warnings. Phase 0 eliminates every verified accuracy, security, accessibility, N+1, and Moodle.org review blocker before expanding features.

---

## Workstream 1: Data Accuracy, Enrolment Windows & Zero N+1 DB Fixes

### 1.1 Fix Pass-Rate Footer Contradiction & Denominators
* **File:** `classes/matrix_builder.php` (`#L461-L549`, specifically `#L514-L520`)
* **Verified Defect:** `compute_aggregates()` evaluates `$c->status === 'passed' || $c->status === 'completed' || $c->percentage >= 50.0`. Any course with `gradepass = 70` marks a `60%` learner cell as `failed` (red badge) while counting that same learner as **passed** in the column footer. Dividing solely by `scores_count` also inflates pass rate when few enrolled students have grades.
* **Concrete Fix:**
  1. Remove `|| $c->percentage >= 50.0` completely. Count `passed_count` strictly when `$c->status === 'passed' || $c->status === 'completed'`.
  2. When `$passmark <= 0`, require explicit course completion (`$iscompleted`) rather than guessing `50%` so badges and footer percentages always match 1:1.
  3. Store both `scores_count` and `enrolled_count` in `$columntotals[$cid]` so tooltips/exports show exact graded denominator clarity.

### 1.2 Fix Dead Batch 1 Query & Non-Numeric Grade Types (`Scale` / `None`)
* **File:** `classes/matrix_builder.php` (`#L175-L203`, `#L301-L352`)
* **Verified Defect:** Batch 1 preloads `$this->gradeitems`, which is never accessed anywhere; ungraded cells (`#L301-L302`) hardcode `'100.00'` max and `'-'` pass mark. Neither Batch 1 nor Batch 2 selects `gradetype` or `scaleid`, causing `GRADE_TYPE_SCALE` and `GRADE_TYPE_NONE` courses to compute invalid percentages.
* **Concrete Fix:**
  1. Select `gradetype, scaleid` in Batch 1 and Batch 2 (`i.gradetype, i.scaleid`).
  2. When `$gradeobj === null` (ungraded course), look up `$gi = $this->gradeitems[$cid] ?? null` to populate real `raw_max` and `pass_mark` in cell tooltips.
  3. Preload referenced `{scale}` records in one batch query (`$DB->get_records_list('scale', 'id', $scaleids)`) before looping over students—zero N+1 queries! Map scale grades cleanly (scale item label in tooltip/cell, normalizing scale index percentage `(finalgrade - 1) / (count($scaleitems) - 1) * 100` when needed, and skipping percentage math on `GRADE_TYPE_NONE`).

### 1.3 Fix Enrolment Time-Window Filtering in Batch 4
* **File:** `classes/matrix_builder.php` (`#L223-L227`)
* **Verified Defect:** Batch 4 checks `ue.status = 0 AND e.status = 0` but omits `ue.timestart` and `ue.timeend`, showing expired or future-scheduled enrolments as active `in_progress`.
* **Concrete Fix:** Add `$now = time();` and filter:
  `AND (ue.timestart = 0 OR ue.timestart <= :nowstart) AND (ue.timeend = 0 OR ue.timeend > :nowend)`.

### 1.4 Enforce `archived = 0` on Single-Program Lookup
* **Files:** `classes/program_helper.php` (`#L529`, `#L540`), `index.php` (`#L48-L67`)
* **Verified Defect:** `get_program_info()` omits `'archived' => 0`, allowing bookmarked URLs or `report_programreport_lastprogram` preferences to open and export archived programs while hiding them from the dropdown.
* **Concrete Fix:**
  1. Add `'archived' => 0` to both `$DB->get_record(...)` calls in `get_program_info()`.
  2. In `index.php`, if `$programkey` is not in `$availableprograms` (archived/deleted), clear `$programkey = ''` and unset stale `report_programreport_lastprogram` user preference (`unset_user_preference('report_programreport_lastprogram')`).

### 1.5 Separate Full-Cohort KPIs From Active Filters & Harden `perpage`
* **Files:** `classes/matrix_builder.php` (`#L108`, `#L461-L525`), `index.php` (`#L42`)
* **Verified Defects:**
  - `compute_aggregates()` aggregates `$this->filteredstudentrows`, causing `Program Completion Rate` to report `100.0%` whenever a user filters by `status=completed`.
  - `max(0, $perpage)` converts negative values (e.g., `?perpage=-1`) into `0` ("All rows"), bypassing pagination.
* **Concrete Fix:**
  1. Compute top KPI cards (`total_students`, `total_courses`, `completion_rate_formatted`, `cohort_average_formatted`) across `$this->allstudentrows`, while adding `filtered_students` count for the table summary badge (`Showing X matching of Y total students`).
  2. In `index.php` and `matrix_builder::__construct()`, strictly validate `perpage` against `[25, 50, 100, 0]` (default `50` on invalid/negative input).

### 1.6 Eliminate N+1 Context Query in `get_courses_in_sequence()`
* **File:** `classes/program_helper.php` (`#L365-L388`)
* **Verified Defect:** `foreach ($courseids as $cid)` calls `\context_course::instance($cid, IGNORE_MISSING)` per iteration, issuing up to $M$ context SQL queries inside a loop.
* **Concrete Fix:** JOIN `{context}` in the single course fetch query using `\context_helper::get_preload_record_columns_sql('ctx')` (`LEFT JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :ctxlevel`) and invoke `\context_helper::preload_from_record($c)` before calling `\context_course::instance($cid)` / `format_string()`.

---

## Workstream 2: Branding, CSS Custom Properties, Accessibility & Icon Modernization

### 2.1 Fix Invisible Cohort Average KPI Icon
* **Files:** `templates/index.mustache#L166`, `styles.css#L44-L50`
* **Verified Defect:** `.report-programreport-kpis .bg-purple { background-color: #6f42c1 !important; }` overrides Bootstrap 5's `.bg-opacity-10` utility, rendering a solid `#6f42c1` icon inside a solid `#6f42c1` circle.
* **Concrete Fix:** Replace `.bg-purple` / `.text-purple` overrides with `.kpi-icon-purple { background-color: rgba(111, 66, 193, 0.12); color: #6f42c1; }` and use `kpi-icon-purple` in `templates/index.mustache`.

### 2.2 Unify Branding Settings Across Web, Excel & PDF
* **Files:** `settings.php#L51-L92`, `lang/en/report_programreport.php#L105-L112`, `index.php`, `templates/index.mustache`, `templates/matrix_table.mustache#L68-L80`, `classes/exporter.php#L383-L387`
* **Decision (Resolving `MASTER_PLAN.md` Ambiguity):** Keep `report_logo`, `header_primary_color`, `header_secondary_color`, and the 4 status colors (`grade_excellent_color` → Completed, `grade_good_color` → Passed, `grade_pass_color` → In Progress, `grade_fail_color` → Failed), add an `inherit_studentgrades_branding` checkbox (default `0`), and make one single source of truth drive all outputs:
  1. Update language string titles/descriptions in `lang/en/report_programreport.php#L105-L112` so they describe the 4 actual statuses instead of mismatched `≥ 85% / ≥ 70% / ≥ 50%` thresholds.
  2. Emit inline CSS custom properties on `.report-programreport-wrapper` (`style="--pr-primary: ...; --pr-secondary: ...; --pr-completed: ...; --pr-passed: ...; --pr-inprogress: ...; --pr-failed: ...;"`) and consume them in `styles.css` (header accent border, gradient badges, and `.grade-badge` statuses).
  3. Apply the same 4 colors in `exporter::export_pdf()` CSS (`#L383-L387`) and Excel status cell styles in `exporter::export_excel()`.
  4. Fix WCAG AA contrast on `.badge-passed` (`styles.css#L134-L136`): change default `#17a2b8` to `#0f766e` (or automatically pick `#111827` vs `#ffffff` text using relative luminance math on configured colors).

### 2.3 HTTP-Cached Logo Serving & SVG/TCPDF Fix
* **Files:** `lib.php#L39-L68`, `classes/exporter.php#L484-L546`, `settings.php#L41`
* **Concrete Fix:**
  1. Enforce `require_login()` inside `report_programreport_pluginfile()`.
  2. Render web UI logos via `moodle_url::make_pluginfile_url(...)` so browsers cache the asset instead of embedding base64 strings in HTML.
  3. Keep base64 data URI / TCPDF image helpers strictly for exports; restrict `settings.php#L41` `accepted_types` to raster formats `['.png', '.jpg', '.jpeg', '.gif']` (or add `$pdf->ImageSVG()` handling for SVG so TCPDF never fails on `data:image/svg+xml;base64`).

### 2.4 Moodle 4.5 / 5.x Baseline, Icons & Accessibility
* **Files:** `version.php#L29`, `templates/index.mustache`, `templates/matrix_table.mustache`
* **Concrete Fix:**
  1. Set `$plugin->requires = 2024100700;` (Moodle 4.5 LTS / 5.x) and add `$plugin->supported = [405, 502];`.
  2. Retain dual dropdown attributes (`data-toggle="dropdown" data-bs-toggle="dropdown"`) where Moodle 4.5/5.x themes expect them, and replace FontAwesome 4 class names (`fa-file-excel-o`, `fa-file-text-o`, `fa-file-pdf-o`, `fa-line-chart`, `fa-refresh`, `fa-exclamation-triangle`) with Moodle `{{#pix}}` core icons or FA6 equivalents.
  3. Add `<label class="visually-hidden">` elements for `program`, `search`, `status`, and `perpage` controls, plus `aria-label` attributes on the reset button (`#L216`) and pagination links (`#L251-L267`).

---

## Workstream 3: Security, CSRF, CSV Sanitization & Privacy API

### 3.1 Replace `null_provider` With Complete Privacy API
* **Files:** `classes/privacy/provider.php#L37`, `lang/en/report_programreport.php`
* **Verified Defect:** `index.php#L66` persists `report_programreport_lastprogram` via `set_user_preference()`, contradicting `null_provider`.
* **Concrete Fix:** Implement `\core_privacy\local\metadata\provider` and `\core_privacy\local\request\user_preference_provider`, registering `report_programreport_lastprogram` in `get_metadata()` and exporting it in `export_user_preferences(int $userid)`.

### 3.2 CSRF Token on Exports & Audit Event Hardening
* **Files:** `index.php#L73-L94`, `#L135-L137`, `classes/event/report_viewed.php`, **new** `classes/event/report_exported.php`
* **Concrete Fix:**
  1. Pass `'sesskey' => sesskey()` on `export_excel_url`, `export_csv_url`, and `export_pdf_url` and enforce `require_sesskey();` before running any export handler.
  2. Override `validate_data()` in `classes/event/report_viewed.php`.
  3. Create `classes/event/report_exported.php` (`crud = 'r'`, `edulevel = LEVEL_OTHER`, `other = ['programkey', 'format', 'rowcount']`) and trigger it exclusively on exports instead of reusing `report_viewed`.

### 3.3 Neutralize CSV Formula Injection
* **File:** `classes/exporter.php#L283-L296`
* **Concrete Fix:** Add `public static function sanitize_csv_cell(string $value): string`: if `$value !== '-'` and the trimmed/raw value starts with `=`, `+`, `-`, `@`, `\t`, or `\r`, prefix with a single quote `'`. Apply to all dynamic metadata and row fields inside `export_csv()`.

---

## Workstream 4: Remove Inline JS, Localize Strings & Add Arabic (`lang/ar`)

1. **Remove Inline JS (`templates/index.mustache#L46`):**
   - Replace `onchange="this.form.submit()"` with `data-action="program-select"` and a clean AMD ES6 module `amd/src/matrix.js` (`init()` called from `index.php`, compiled via `grunt amd`).
2. **Localize All Hardcoded Strings:**
   - Replace hardcoded `Go` (`templates/index.mustache#L53`), `aria-label="Program matrix pagination"` (`#L248`), `"Showing {$from}–{$to} of {$total} students"` (`classes/matrix_builder.php#L702`), and hardcoded Excel/CSV metadata strings (`Generated:`, `Students:`, `Courses:`, `Completion Rate:`, `Cohort Average:` in `classes/exporter.php#L134-L138`, `#L260-L264`) with `get_string()` / `{{#str}}`.
   - Deduplicate redundant status keys in `lang/en/report_programreport.php#L72-L79` (`status_inprogress` vs `status_in_progress`, etc.) so one canonical naming pattern is used everywhere.
3. **Bilingual Arabic Pack & RTL CSS (`lang/ar/report_programreport.php`, `styles.css`):**
   - Add complete `lang/ar/report_programreport.php` matching 100% of `lang/en` keys.
   - Add `[dir="rtl"]` sticky column rules in `styles.css`: pin `.col-sticky-student` to `right: 0; left: auto;` with mirrored `box-shadow: -3px 0 6px -2px rgba(0, 0, 0, 0.08);`.

---

## Workstream 5: PHPCS Cleanup, PHPUnit Baseline & Packaging Hygiene

1. **Clear All 73 PHPCS Errors & 19 Warnings:**
   - Remove unnecessary `MOODLE_INTERNAL` checks from pure namespaced classes (`report_viewed.php`, `matrix_builder.php`, `program_helper.php`, `exporter.php`, `provider.php`) and `lib.php` if purely function declarations.
   - Remove blank lines right after class opening braces (`PSR12.Classes.OpeningBraceSpace.Found`).
   - Rename camelCase local variables (`$cInSql`, `$cInParams`, `$uInSql`, `$uInParams`, `$fmtTitle`, `$fmtSub`, `$fmtHeader`, `$fmtHeaderLeft`, `$fmtCellLeft`, `$fmtCellCenter`, `$fmtCellBoldCenter`, `$fmtSummaryLabel`, `$fmtSummaryCenter`) to all-lowercase (`$cinsql`, `$fmttitle`, etc.).
   - Add space after `function` in closures (`function ($item)`), log or handle `catch (\Throwable $e)` via `debugging()` instead of empty `catch` blocks, end inline comments with periods, and wrap lines $\le 132$ chars.
2. **Baseline PHPUnit Suite (`tests/`):**
   - `tests/program_helper_test.php`: verifies `archived = 0` enforcement, curriculum sequence order, and asserts `$DB->perf_get_queries()` does not scale linearly with course count in `get_courses_in_sequence()`.
   - `tests/matrix_builder_test.php`: verifies `gradepass = 70` vs `60%` fail badge + footer pass rate alignment, `GRADE_TYPE_SCALE`/`NONE` handling, expired enrolment exclusion, full-cohort KPIs under filters, and invalid `perpage` clamping.
   - `tests/exporter_test.php`: verifies CSV formula injection escaping on `=cmd`, `+1`, `-2`, `@SUM`.
   - `tests/privacy_provider_test.php`: extends `\core_privacy\tests\provider_testcase` verifying `report_programreport_lastprogram` metadata & preference export.
3. **Clean Release Packaging (`.gitattributes`):**
   - Add `.gitattributes` marking `plans/ export-ignore`, `MASTER_PLAN.md export-ignore`, and `programreport_implementation_plan.md export-ignore` so `git archive` produces clean Moodle.org ZIPs.

---

## Verification & Testing Checklist

1. **Automated Checks:**
   - Run `phplint`, `phpcs`, `mustache`, `validate` (via CI or safe validator), and `npx grunt amd` → expect `0` errors, `0` warnings.
   - Run `vendor/bin/phpunit --testsuite report_programreport_testsuite` → all unit tests pass across MySQL/MariaDB and PostgreSQL.
2. **Functional & Security QA:**
   - Open an archived program URL manually (`?program=programs_99`) → verify it is rejected cleanly and cleared from `report_programreport_lastprogram`.
   - Filter by `Completed Program` → verify top KPIs retain full-program numbers and Cohort Average icon renders clearly in purple tint.
   - Verify a course with `gradepass = 70` and a student scoring `60%` shows red `Failed` cell AND `0.0%` pass rate in footer.
   - Inspect export links for `sesskey`, test CSV with student name `=HYPERLINK("http://x","y")` → outputs `'=HYPERLINK(...)`.
   - Toggle site language to Arabic (`ar`) → verify zero missing strings and sticky student column pins to the **right** edge cleanly.

---

## Risks & Mitigations

| Risk | Likelihood | Impact | Mitigation |
| :--- | :---: | :---: | :--- |
| Raising `$plugin->requires` to `2024100700` blocks older Moodle 4.1–4.4 sites | Low | Medium | Moodle 4.1–4.4 are past/near EOL; document Moodle 4.5+ requirement clearly in `README.md` (and keep `adef717` tag for legacy 4.1 users if needed). |
| `GRADE_TYPE_SCALE` normalization misrepresents non-linear rubric scales | Medium | Low | Display exact scale text label inside cell tooltip and provide clear `scale` status badge (`Passed` / `In Progress`) without fabricating misleading numeric averages when `gradetype = GRADE_TYPE_NONE`. |
| Dual CSS custom properties clash with custom third-party Boost child themes | Low | Medium | Prefix all custom properties strictly with `--pr-*` scoped inside `.report-programreport-wrapper`. |
