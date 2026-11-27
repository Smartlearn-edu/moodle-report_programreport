# Master Plan: `report_programreport` (Cohort & Curriculum Matrix Engine)

> **Status:** Planning Document (`v1.0.0` baseline verified `2026-11-14`)  
> **Target Compatibility:** Moodle 4.5+ / 5.x (or dual BS4/BS5 support if keeping `requires = 2022112800` for 4.1 LTS) · PHP 8.1–8.4  
> **Suite Position:** **Meso Layer** (Cohort × Curriculum Matrix) between `local_smartreport` (Macro BI) and `report_studentgrades` (Micro Learner Transcript).

---

## 1. Suite Boundaries & Anti-Conflict Charter

To avoid duplicating engineering or cannibalizing `local_smartreport` and `report_studentgrades`:

| Responsibility | Owned By `report_programreport`? | Delegation / Cross-Link Strategy |
| :--- | :---: | :--- |
| Pivoted `Students × Sequenced Courses` matrix | **Yes (Core)** | Native specialty across `enrol_programs`, `tool_muprog`, and Course Categories |
| Program elective/set/credit tree logic & overdue SLAs | **Yes (Core)** | Read real program allocation & completion tables |
| Bulk cohort interventions (`message_send`) | **Yes** | Select struggling/stalled learners directly from matrix rows |
| `core_reportbuilder` program entities/sources | **Yes** | Register native datasources so Moodle core & `local_smartreport` can query programs without raw SQL |
| Custom SQL editor, Chart.js canvas, historical deltas, cron email scheduler | **No** | Owned by `local_smartreport`. Optional hook/summary export for `local_smartreport` dashboards |
| Single-student activity breakdown, GPA transcript, parent digests, AI feedback | **No** | Owned by `report_studentgrades`. Keep deep-link `?userid=...&program=...` (with core `/grade/report/overview/index.php` fallback) |
| Moodle Mobile App views (`db/mobile.php`) | **No** | Dense multi-course matrices stay web/export-focused; learner mobile views live in `report_studentgrades` |

---

## 2. Phase 0: Stabilization, Security & Moodle.org Blockers (`v1.0.1`)

Fix all existing defects before adding new features or submitting to Moodle.org:

### 2.1 Correctness & Calculation Fixes
1. **Fix pass-rate footer contradiction** (`classes/matrix_builder.php#L517`):
   - Remove `|| $c->percentage >= 50.0`. Count a student as passed strictly from `$c->status === 'passed' || $c->status === 'completed'` (respecting the course's `gradepass`, or handle `gradepass == 0` explicitly via course completion).
   - Separate denominator clarity: display pass rate over graded attempts and/or enrolled students clearly rather than misleading `100%` when 2 of 100 took an early quiz.
2. **Respect archived programs on direct load** (`classes/program_helper.php#L529-L541`):
   - Filter `archived = 0` in `get_program_info()` so bookmarked URLs or `report_programreport_lastprogram` preferences never load archived programs while hiding them from the dropdown.
3. **Separate full-cohort KPIs from active filters** (`classes/matrix_builder.php#L461-L525`):
   - Compute top cohort KPIs (`Total Students`, `Program Completion Rate`, `Cohort Average`) across `allstudentrows` (or show distinct *"Filtered"* vs *"Program Total"* values) so filtering by `Completed Program` stops showing `100.0%` completion.
4. **Harden `perpage` parameter** (`index.php#L42` & `classes/matrix_builder.php#L108`):
   - Whitelist `perpage` (`[25, 50, 100, 0]`) instead of letting negative values clamp to `0` (all rows) and risking memory exhaustion on large sites.

### 2.2 Branding, CSS & UI Fixes
1. **Fix invisible Cohort Average KPI icon** (`templates/index.mustache#L166` & `styles.css#L44-L50`):
   - Remove `.bg-purple { background-color: #6f42c1 !important; }` overriding Bootstrap 5's `.bg-opacity-10` (currently renders a solid `#6f42c1` icon on a solid `#6f42c1` circle). Use `rgba(111, 66, 193, 0.12)` explicitly.
2. **Wire or consolidate color settings** (`settings.php#L51-L92`, `templates/matrix_table.mustache#L68-L80`, `classes/exporter.php#L383-L387`):
   - Either apply `header_primary_color`, `grade_excellent_color`, `grade_good_color`, `grade_pass_color`, and `grade_fail_color` consistently across web badges, Excel fills, and PDF CSS (and align threshold labels vs status mapping), **or** remove `header_secondary_color` and dead pickers in favor of Boost theme colors + optional *"Inherit logo/accent from `report_studentgrades`"* setting.
3. **Fix SVG logo handling & enable HTTP caching** (`classes/exporter.php#L484-L545` & `lib.php#L39-L68`):
   - Enforce `require_login()` inside `report_programreport_pluginfile()` and serve web UI logos via `moodle_url::make_pluginfile_url(...)` instead of base64-inlining on every HTML load.
   - Handle SVG logos properly in TCPDF (`ImageSVG`) or restrict `report_logo` to PNG/JPG/GIF in `settings.php` if TCPDF compatibility cannot be guaranteed.

### 2.3 Security, Privacy API & Localization
1. **Fix GDPR Privacy API contradiction** (`classes/privacy/provider.php#L37` vs `index.php#L66`):
   - Replace `null_provider` with `\core_privacy\local\request\user_preference_provider` (`export_user_preferences()`) documenting `report_programreport_lastprogram`.
2. **Add CSRF protection & CSV injection neutralization**:
   - Add `sesskey` parameter + `require_sesskey()` on export actions (`index.php#L73-L94`).
   - Escape cells starting with `=`, `+`, `-`, `@`, `\t`, `\r` in `exporter::export_csv()` (`classes/exporter.php#L283-L296`).
3. **Eliminate inline JS & hardcoded English strings**:
   - Move `onchange="this.form.submit()"` (`templates/index.mustache#L46`) into an AMD ES module (`amd/src/matrix.js` compiled via `grunt amd`).
   - Replace hardcoded strings (`Go`, `Program matrix pagination`, `Showing X–Y of Z students` in `matrix_builder.php#L702`, and `Generated / Students / Courses / Completion Rate / Cohort Average` in `exporter.php#L134-L138`, `#L260-L264`) with `get_string()` / `{{#str}}`.
   - Add accessibility attributes (`<label class="visually-hidden">`, `aria-label` on refresh button & pagination icons) and verify WCAG AA badge contrast.
4. **Moodle CodeSniffer, PHPUnit & Repo Hygiene**:
   - Resolve all **73 PHPCS errors and 19 warnings** (`OpeningBraceSpace`, camelCase variables `$cInSql`/`$fmt*`, closure spacing, empty `catch` blocks, long lines, unnecessary `MOODLE_INTERNAL` in pure class files, missing `validate_data()` in `classes/event/report_viewed.php`).
   - Add `lang/ar/report_programreport.php` for full RTL parity with `local_smartreport` and `report_studentgrades`.
   - Add `tests/` PHPUnit suite covering `program_helper`, `matrix_builder` calculations, and `exporter` CSV sanitization.
   - Add `.gitattributes` (`export-ignore`) so `programreport_implementation_plan.md` and `MASTER_PLAN.md` are excluded from release ZIPs.

---

## 3. Phase 1: Scale, Category Mode & Matrix UX (`v1.1` Free Baseline)

1. **SQL-First Pagination & Batch Chunking (`matrix_builder.php`)**:
   - Paginate/filter user IDs before hydrating formatted cell objects, `userdate()`, `get_string()`, and `moodle_url`s; chunk `$DB->get_in_or_equal()` batches (e.g. 500 IDs per batch) for 10,000+ learner sites.
   - De-duplicate `get_enrol_programs_course_ids_in_sequence()` and `get_muprog_course_ids_in_sequence()` in `classes/program_helper.php` into one shared tree parser.
2. **True Numeric Excel & Resilient PDF (`classes/exporter.php`)**:
   - Write percentages as numeric floats (`write_number()`) with `0.0%` Excel formatting and native `=AVERAGE()` summary rows + frozen header/student panes + auto column widths.
   - Add the missing `completedcount` footer row to `export_pdf()`, chunk large TCPDF tables, and support Boost/FA6 icon rendering cleanly (`{{#pix}}` helpers).
3. **Course Categories & Competency Sources**:
   - Allow sites without `enrol_programs` or `tool_muprog` to select any **Moodle Course Category** (and subcategories) as a matrix curriculum source, multiplying installable Moodle sites.
4. **Matrix UX Enhancements**:
   - Add sticky `<thead>` headers (dual sticky top + left), column sorting (Student Name, Completed Count, Program Avg, or specific Course column), Cohort/Group filters, and AJAX searchable program selector (implementing the planned `classes/external/search_programs.php`) for sites with 100+ programs.
   - Keep `report_studentgrades` drill-down when installed (`?userid=...&program=...`) and fall back to `/grade/report/overview/index.php` when absent.

---

## 4. Phase 2: Tree Intelligence, Scoped Delegation & Pro Edition (`v2.0 Pro`)

Package using the **In-Place Upgrade Model** (`report_programreport`, Free `YYYYMMDD01` on Moodle.org → Pro `YYYYMMDD90` drop-in ZIP):

1. **Scoped Delegation & RBAC (`db/access.php`, `program_helper.php`)**:
   - Actually enforce `report/programreport:viewall` (system) vs `report/programreport:viewcategory` (`CONTEXT_COURSECAT`), cohort membership, and **Supervisor / Line-Manager profile-field scoping** (`tool_musupervisor`, `department`, or `manager_email`) so Teachers, Deans, and Corporate Team Leads only see their authorized cohorts.
2. **Tree-Aware Program Completion & Compliance SLA Engine**:
   - Render parent program sets as collapsible column group headers (`All courses`, `At least N of M` electives, `Minimum credits`).
   - Read real program allocation status (`timecompleted`, `timedue`, `timestart`, `timeend`) and prior-learning evidence tables (`enrol_programs_evidences` / `tool_muprog_evidence`).
   - Add `Overdue`, `Due Soon (14d)`, and certificate expiry/serial status (`tool_certificate` / `mod_customcert` / Open Badges) badges.
3. **Actionable Bulk Matrix Workflows**:
   - Add row selection checkboxes + BS5 action bar powered by `core_form/modalform` to send targeted Moodle notifications (`message_send` with merge fields) to stalled/failing learners or export filtered intervention rosters.
4. **`core_reportbuilder` Program Entities & `local_smartreport` Bridge**:
   - Expose native `\core_reportbuilder\local\entities` for `enrol_programs` / `tool_muprog` allocations and course completions so Moodle Core Report Builder and `local_smartreport` can schedule recurring program summaries without custom SQL.

---

## 5. Commercial Positioning (No Conflict with Siblings)

- **Free Edition (`YYYYMMDD01`):** `enrol_programs` + `tool_muprog` + Course Category matrix, dual-sticky table, sorting, cohort filter, numeric Excel & CSV exports, strict Privacy API & RBAC.
- **Pro Edition (`YYYYMMDD90`, ~\$199/yr School · ~\$399/yr University/Corporate):** Category & Supervisor delegation, tree/elective/credit rules, overdue & certificate compliance tracking, bulk `message_send` nudges, and native `core_reportbuilder` entities.
- **Bundle Synergy:** Cross-sell inside the **SmartLearn Analytics Suite** (\$599/yr School · \$999/yr Enterprise) alongside `local_smartreport Pro` and `report_studentgrades Pro`.
