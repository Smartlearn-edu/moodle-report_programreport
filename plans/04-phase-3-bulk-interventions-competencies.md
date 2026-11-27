# Phase 3: Actionable Bulk Interventions, Inactivity Heatmaps & Competency Sources

| Attribute | Value |
| :--- | :--- |
| **Phase** | Phase 3 (Closed-Loop Retention & Academic Advising Workflows) |
| **Target Release** | `v2.1.0-pro` |
| **Version Pattern** | `YYYYMMDD90` (strictly 10-digit `INT(10)`) |
| **Edition** | **Pro** (`pro` branch) |
| **Prerequisites** | Phase 2 complete (`v2.0.0-pro`) |
| **Estimated Scope** | 2 engineering weeks |

---

## Goal & Business Impact

Even with accurate tree rules and scoped delegation, a reporting table remains a **read-only dead end** if advisors or L&D managers still have to copy 35 emails by hand to follow up on stalled students, cannot see which gateway course stalls an entire cohort, or manage Moodle Core Learning Plans rather than `tool_muprog`.

Phase 3 turns the `report_programreport` matrix into an **actionable retention console** via bulk Moodle nudges (`message_send`), an **Inactivity & Gateway Bottleneck Heatmap** view, Moodle Core **Competency Learning Plans** support, and tight per-row drill-downs into `report_studentgrades`—without duplicating `local_smartreport`'s SQL/AI/cron engines or `report_studentgrades`'s AI tutor.

---

## Workstream 1: Actionable Bulk Matrix Workflows (`message_send` & Intervention Sheets)

### 1.1 Row Selection, Quick Presets & Sticky Action Bar (`templates/matrix_table.mustache`, `amd/src/bulk_actions.js`)
* **New Capability (`db/access.php`):** `report/programreport:message` (`captype = 'write'`, `riskbitmask = RISK_SPAM`, default `manager`, `editingteacher`).
* **UI Controls (Visible only when `has_capability('report/programreport:message', ...)` or export allowed):**
  - Left-pinned selection checkbox column (`<input type="checkbox">` per row + Select All on page + *"Select all X matching across pages"* banner).
  - 1-Click Quick-Select Pills above matrix: **Select Failed** | **Select Overdue** | **Select Inactive (> 14d)** | **Clear Selection**.
  - Sticky bottom/top action bar displaying live count (`14 learners selected`) with two concrete actions:
    1. **"Send Nudge Message"** (opens Moodle `core_form/modalform`).
    2. **"Export Intervention Roster"** (downloads scoped `.csv` / `.xlsx` listing only selected students, their email/ID, overdue/failed courses, and days inactive).

### 1.2 Moodle `dynamic_form` + `message_send` Dispatch (`classes/form/bulk_message_form.php`, `db/messages.php`)
* **Message Provider (`db/messages.php`):** Register `program_nudge` message provider so learners control notification channels (Web / Email / Mobile Push) natively through Moodle preferences.
* **Form Class (`\core_form\dynamic_form`):**
  - Validates capability (`report/programreport:message`) and scoped access (`scope_resolver` confirming sender is allowed to message every selected `userid`—closing IDOR tampering!).
  - Fields: `Subject`, `Body` (textarea with merge-tag picker buttons), `Include course breakdown` toggle.
  - **Safe Merge Tags (Plaintext/Safe-HTML escaped before substitution):**
    - `{{firstname}}`, `{{fullname}}`
    - `{{programname}}`
    - `{{completedcount}}` / `{{totalcourses}}`
    - `{{duedate}}`
    - `{{failedcourses}}` / `{{pendingcourses}}`
* **Scalable Execution:**
  - If recipient count $\le 50$: dispatch immediately via `message_send()`.
  - If recipient count $> 50$: queue `\report_programreport\task\send_bulk_nudges` Adhoc Task (`\core\task\manager::queue_adhoc_task()`) with chunked processing and notify sender on completion.
* **Audit Trail (`classes/event/bulk_nudge_sent.php`):** Log every bulk nudge batch (`crud = 'c'`, `other = ['programkey', 'recipientcount']`) to Moodle standard logs.

---

## Workstream 2: Inactivity & Gateway Bottleneck Heatmap Mode

### 2.1 Zero-N+1 Last-Access Batch Preloader (`classes/matrix_builder.php`)
* **Batch 5 (1 SQL query per active chunk):** Query `{user_lastaccess}` (`SELECT id, userid, courseid, timeaccess FROM {user_lastaccess} WHERE userid $uinsql AND courseid $cinsql`)—zero per-cell DB queries!
* Also aggregate global/course inactive alerts (`days_inactive = floor((now - timeaccess) / 86400)` when enrolled & incomplete).

### 2.2 Matrix Mode Switcher (`Grades` | `Inactivity Heatmap`)
* Add clean segmented view toggle in `templates/index.mustache`:
  - **Grades Mode** (default): shows percentage & pass/fail badges.
  - **Inactivity / Risk Heatmap Mode:** shows `Active (2d ago)`, `Silent (18d)`, `Stalled (45d)`, `Never Visited` color-scaled intensity cells for incomplete courses—letting advisors spot silent dropouts weeks before final exams!
* **Gateway Bottleneck Indicator & Lightweight Summary Ribbon:**
  - Flag bottom footer columns where `fail_rate >= bottleneck_threshold` OR `median_stall_days` spikes relative to the rest of the curriculum with a *"Bottleneck"* warning badge.
  - Render a single compact, toggleable **`core/chartjs`** horizontal progress ribbon above the matrix (showing Completed / On Track / Overdue / Failed % per course in sequence)—strictly scoped to curriculum progression without competing with `local_smartreport`'s multi-chart custom BI canvas.

---

## Workstream 3: Core Competency Frameworks & Learning Plans Source

### 3.1 `classes/source/learningplan_source.php` (`plan_<templateid>`)
* Extend `curriculum_source` registry with Moodle's built-in Competency Learning Plans:
  - Lists active Learning Plan Templates (`{competency_template}` where `visible = 1`) and courses mapped to template competencies (`{competency_templatecomp}` → `{competency_coursecomp}` ordered deterministically).
  - Pulls allocated learners from `{competency_plan}` (`templateid = :id`, `status != CANCELLED`).
* **Competency Proficiency Tooltip Overlay:**
  - Batch-preload `{competency_usercompcourse}` counts (`proficient_count / required_competencies_count`) per `(userid, courseid)` so accredited programs can inspect both **numeric course grades** and **competency mastery ratio (`4/5 Proficient`)** inside the same matrix.

---

## Workstream 4: Cross-Suite Polishing (`report_studentgrades` & `local_smartreport`)

* **Row Action Menu in Matrix (`templates/matrix_table.mustache`):**
  - Preserve primary student link into `report_studentgrades` when installed (`?userid=...&program=...&returnurl=...`).
  - Add a compact row action menu (when `report_studentgrades` is installed) offering **"Open Transcript"** and **"Run AI Evaluation"** (jumping straight to `report_studentgrades` AI tab for that student—reinforcing the suite boundary instead of duplicating an LLM client inside `report_programreport`).

---

## Verification & Testing Checklist

1. **Automated Tests (`tests/`):**
   - `tests/bulk_nudge_test.php`: verifies `scope_resolver` rejects sending nudges to out-of-scope students (IDOR guard), validates merge-tag substitution & escaping, verifies `message_send` delivery via `$this->redirectMessages()`, and checks Adhoc Task queuing above 50 recipients.
   - `tests/inactivity_heatmap_test.php`: verifies `{user_lastaccess}` batch preloading runs in 1 query regardless of course/student count and flags `Never Visited` vs `Stalled > 30d`.
   - `tests/learningplan_source_test.php`: creates a Competency Framework + Template + 3 linked courses + 5 learner plans, verifying accurate matrix courses, users, and proficiency ratios.
2. **Behat End-to-End Scenario (`tests/behat/bulk_nudge.feature`):**
   - Manager filters `Overdue`, clicks `Select Overdue`, opens `modalform`, sends nudge with `{{firstname}}` tag → confirms success banner and `bulk_nudge_sent` log entry.
3. **Standards Gate:** `phplint`, `phpcs`, `mustache`, `grunt amd`, and EN/AR lang parity pass with `0` errors.

---

## Risks & Mitigations

| Risk | Likelihood | Impact | Mitigation |
| :--- | :---: | :---: | :--- |
| Bulk messaging triggers spam complaints or duplicates if advisor clicks twice | Medium | Medium | Enforce `report/programreport:message` capability (`RISK_SPAM`), render explicit confirmation summary showing recipient count before dispatch, and debounce submit button in `modalform`. |
| `{user_lastaccess}` rows are absent for students who accessed course only via Moodle Mobile / external LTI before lastaccess sync | Low | Low | Cross-check `{course_completions}.timestarted` / active `{grade_grades}.timemodified` before labeling `"Never Visited"` (`No logged visit` when graded work exists). |
| Competency Learning Plans map 1 course to multiple templates or many competencies (wide counts) | Low | Medium | Aggregate `{competency_usercompcourse}` cleanly via SQL `GROUP BY courseid, userid` (`SUM(proficiency)` / `COUNT(*)`) in 1 batch query rather than fetching individual competency rows into PHP. |
