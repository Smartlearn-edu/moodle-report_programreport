# Phase 2: Tree-Aware Program Engine, Compliance SLAs & Scoped RBAC Delegation

| Attribute | Value |
| :--- | :--- |
| **Phase** | Phase 2 (Commercial Pro Foundation & Real-World Program Semantics) |
| **Target Release** | `v2.0.0-pro` |
| **Version Pattern** | `YYYYMMDD90` (e.g., `2026122090`, strictly 10-digit `INT(10)`) |
| **Edition** | **Pro** (`pro` branch — In-Place Drop-In Upgrade from Free `...01`) |
| **Prerequisites** | Phase 1 complete (`v1.1.0-free`) |
| **Estimated Scope** | 2–3 engineering weeks |

---

## Goal & Business Impact

Phase 1 delivers an outstanding Free matrix plugin on Moodle.org, yet institutions evaluating commercial deployments hit two immediate ceilings in `v1.x`:
1. **Flat Sequence Blindness:** Real programs in `enrol_programs` and `tool_muprog` contain nested **sets** (`All in any order`, `All in order`, `At least N of M` electives, `Minimum training credits`), manual/prior-learning evidence, and explicit due dates (`timedue`). Treating every program as "complete 100% of listed courses" marks graduated elective learners as `In Progress`.
2. **Site-Admin-Only Lockout:** `report_programreport:view` currently lives exclusively at `CONTEXT_SYSTEM` for Managers/Admins. Faculty Deans (`CONTEXT_COURSECAT`), Course Teachers, and Corporate Team Leads/Supervisors cannot access scoped cohorts without exposing the entire Moodle site.

Phase 2 establishes the commercial **`pro` branch**, implements full tree-aware program & compliance SLA semantics, embeds certificate/credential verification columns, and unlocks multi-role scoped delegation across universities and corporate L&D teams.

---

## Workstream 1: Dual-Tier Branching (`main` / `pro`) & Idempotent Upgrade Mechanics

### 1.1 Repository & Upgrade Architecture
* **Branch Topology:**
  - `main` = Free Community edition (`YYYYMMDD01`–`YYYYMMDD49`, clean Moodle.org compliance, zero nagware).
  - `pro` = Commercial Pro edition (`YYYYMMDD50`–`YYYYMMDD99`, standard `90` suffix).
  - Bug fixes and Free enhancements commit to `main` and merge forward cleanly into `pro` (`git merge main`).
* **Database Upgrade Safety (`db/install.xml` & `db/upgrade.php`):**
  - Any Pro configuration/snapshot tables or indexes added on `pro` must exist in `db/install.xml` **and** be created conditionally inside `db/upgrade.php` guarded by `if ($dbman->table_exists($table))` checks so both **fresh Pro installs** and **Free `...01` → Pro `...90` upgrades** succeed cleanly.
* **Non-Nagware Free Settings Link (`main` branch only):**
  - In `settings.php` on `main`, include one tasteful admin info setting (`admin_setting_description`) documenting Pro capabilities (*Tree/Elective Tracking, Category & Supervisor Portals, Compliance Expiry, Bulk Nudges, Report Builder Datasources*)—never popups, fake blockers, or countdowns.

---

## Workstream 2: Tree-Aware Program Completion Engine (Sets, Electives & Credits)

### 2.1 Preserve Set Hierarchies (`classes/source/enrol_programs_source.php`, `muprog_source.php`)
* **Current Limitation:** `classes/program_helper.php` flattens all courses into a 1D array, losing parent set grouping and completion rules (`sequencetype`, `minprerequisites`, `minpoints`/`credits`).
* **Concrete Implementation:**
  1. Extend `program_helper::parse_program_tree(string $type, int $programid)` (and source `get_curriculum_tree()`) to return structured set nodes alongside flat ordered course IDs:
     - `setid`, `fullname`, `sequencetype` (`allinanyorder` | `allinorder` | `atleast` | `mincredits`), `requiredcount` (`minprerequisites` / `minpoints`), `courses[]` (each optionally carrying `points` / credit weight).
  2. **2-Row Grouped Matrix Header (`templates/matrix_table.mustache`):**
     - Row 1 renders parent **Program Set** group headers spanning their child course columns (`colspan`), displaying a compact rule pill (`All 3`, `Any 2 of 4`, `≥ 6 Credits`) and an optional collapse/expand toggle per set.
     - Row 2 renders the individual course headers in curriculum order.

### 2.2 Real Allocation & Evidence Evaluation (`classes/matrix_builder.php`)
* **Batch Preloading (Zero N+1):**
  1. Preload allocation rows (`enrol_programs_allocations` / `tool_muprog_allocation`) in 1 chunked SQL query for active page users + KPI pass: `userid`, `timeallocated`, `timestart`, `timedue`, `timeend`, `timecompleted`, `archived`, `suspended`.
  2. Preload program item completions (`enrol_programs_completions` / `tool_muprog_completion`) and prior-learning/manual evidence records (`enrol_programs_evidences` / `tool_muprog_evidence` when tables exist).
* **True Program Status Resolution:**
  - If `allocation.timecompleted > 0` → student status is definitively **Completed** (displaying exact program completion date in tooltip and summary column, even on `At least 2 of 5` elective programs!).
  - Render explicit `Prior Learning / Evidence` badge indicator on course/set cells fulfilled via `evidences` rather than gradebook scores.
  - Otherwise evaluate set rules + due dates accurately (`In Progress`, `Overdue`, `Not Started`, `Suspended`).

---

## Workstream 3: Compliance SLA, Overdue Tracking & Credential Columns

### 3.1 Compliance SLA Badges & Expiry Filters (`matrix_builder.php`, `index.php`, `exporter.php`)
* Compute SLA state from `allocation.timecompleted`, `allocation.timedue`, and `allocation.timeend`:
  - **Completed On Time** (`timecompleted <= timedue` or no due date)
  - **Completed Late** (`timecompleted > timedue`)
  - **Overdue** (`timecompleted == 0 && timedue > 0 && timedue < now` — displays `+N days overdue`)
  - **Due Soon** (`timedue` within configurable `due_warning_days`, e.g., `14` or `30` days)
* Add `status` filter options and an optional **Compliance Window** filter (`All` | `Overdue` | `Due in 14d` | `Due in 30d` | `Expiring in 60d/90d`) + new SLA columns in CSV/Excel/PDF exports.

### 3.2 Batch-Preloaded Certificate & Open Badge Column
* Detect installed credential tables once per request (`$DB->get_manager()->table_exists(...)`):
  1. `tool_certificate` (`{tool_certificate_issues}` — `code`, `timecreated`, `expires`)
  2. `mod_customcert` (`{customcert_issues}` — `code`, `timecreated`)
  3. Core Moodle Open Badges (`{badge_issued}` — `uniquehash`, `dateissued`, `dateexpire`)
* Preload issued credentials for the program's courses/context in **1 batch SQL query per active provider** (zero N+1!), exposing an optional **"Credentials / Expiry"** summary column in web UI and Excel/CSV audit exports.

---

## Workstream 4: Scoped Role Delegation & Corporate Line-Manager Portal

### 4.1 Context-Aware Capabilities (`db/access.php`, `classes/access/scope_resolver.php`)
Replace single-role Site Admin isolation with four clean, strictly enforced access scopes:

1. **Site-Wide Admin/Manager (`report/programreport:viewall` at `CONTEXT_SYSTEM`):**
   - Full access across all programs, categories, and learners (respecting `tool_mutenancy` tenant isolation when enabled).
2. **Department Chair / Faculty Dean (`report/programreport:viewcategory` at `CONTEXT_COURSECAT`):**
   - Inspects `enrol_programs_programs.contextid` / `tool_muprog_program.contextid` / `course_categories.path`.
   - User sees **only** programs/categories inside categories (and child subcategories) where `has_capability('report/programreport:viewcategory', $catcontext)` is true.
3. **Course Teacher / Cohort Mentor (`report/programreport:viewcohorts` at `CONTEXT_SYSTEM`):**
   - Sees only programs/categories containing at least one course where the teacher holds `moodle/grade:viewall`, **AND** matrix rows are strictly filtered to learners enrolled in those taught courses or belonging to managed cohorts (`cohort_members`). Prevents a teacher in Course 1 from reading grades in another teacher's course or unrelated students.
4. **Corporate Supervisor / Line Manager (`report/programreport:viewteam` at `CONTEXT_SYSTEM`):**
   - **Auto-filters rows to direct reports only**, resolving team hierarchy via:
     - `tool_musupervisor` tables (when MuTMS Supervisors plugin is installed), **OR**
     - Admin-configured User Custom Profile Field matching (`supervisor_field`, e.g., target learner's `manager_email === $USER->email` or `department === $USER_department`).
   - Optionally restrict program visibility to programs actually containing >= 1 of their direct reports.

### 4.2 Navigation Entry Points (`lib.php`)
* Add `report_programreport_extend_navigation_category_settings()` and `report_programreport_extend_navigation_course()` so Category Heads and Teachers discover their scoped **Program Matrix** directly inside Category Admin or Course Reports menus without needing Site Administration access.

---

## Verification & Testing Checklist

1. **In-Place Upgrade & Fresh Install QA:**
   - Install `v1.1.0-free` (`YYYYMMDD01`), verify saved `report_programreport_lastprogram` and branding settings (`settings.php`).
   - Upload `v2.0.0-pro` (`YYYYMMDD90`) → confirm `db/upgrade.php` runs cleanly without collisions; also test fresh install on clean Moodle 5.x DB.
2. **PHPUnit Coverage (`tests/`):**
   - `tests/tree_completion_test.php`: verifies `atleast` (2 of 4 electives) marks student `Completed`, `mincredits` rules, and prior-learning evidence display.
   - `tests/compliance_sla_test.php`: verifies `Overdue`, `Due in 14d`, and certificate expiry calculations (`tool_certificate` / `badge_issued` mocks) with zero N+1 queries (`$DB->perf_get_queries()` invariant).
   - `tests/scope_resolver_test.php`: strict isolation tests verifying:
     - Category Dean in Category A cannot view or export programs in Category B (`moodle_exception`).
     - Teacher in Course 1 cannot see Course 2 students outside Course 1.
     - Corporate Manager (`department = 'Sales'`) only sees `'Sales'` learners and gets denied if passing another department's user search.
3. **Cross-DB & Standards Gate:**
   - Pass PHPUnit on both MySQL/MariaDB and PostgreSQL; pass `phplint`, `phpcs`, `mustache`, and `grunt amd` with `0` errors.

---

## Risks & Mitigations

| Risk | Likelihood | Impact | Mitigation |
| :--- | :---: | :---: | :--- |
| Open LMS `enrol_programs` vs MuTMS `tool_muprog` diverge on future schema columns (e.g., `evidences`, `timecompleted`, `minpoints`) | High | Medium | Inspect table/column presence dynamically (`$DB->get_columns()` cached in MUC/static array) inside dedicated source adapters so missing optional columns degrade gracefully to core defaults. |
| Teachers holding `viewcohorts` expect to see *all* courses in a program matrix even when they only teach 1 of 5 courses | Medium | High | Add explicit admin policy toggle (`teacher_course_scope`: `shared_learners_all_courses` vs `taught_courses_only`, defaulting strictly to least-privilege `taught_courses_only` for GDPR privacy). |
| Multi-tenancy (`tool_mutenancy`) isolates system contexts differently across Moodle setups | Low | Medium | Query tenant ID cleanly via `\tool_mutenancy\local\tenancy::get_current_tenantid()` when class exists, filtering both program records and user allocations by `tenantid`. |
