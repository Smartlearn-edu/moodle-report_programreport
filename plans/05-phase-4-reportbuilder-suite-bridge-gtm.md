# Phase 4: Native `core_reportbuilder`, Suite Bridge, CI Packaging & Commercial GTM

| Attribute | Value |
| :--- | :--- |
| **Phase** | Phase 4 (Moodle 5.x Platform Integration, Automation & Commercial Launch) |
| **Target Release** | `v2.2.0-pro` |
| **Version Pattern** | `YYYYMMDD90` (strictly 10-digit `INT(10)`) |
| **Edition** | **Pro / Enterprise** (`pro` branch) + Dual-Edition Release Pipeline |
| **Prerequisites** | Phases 2 & 3 complete (`v2.0.0-pro` / `v2.1.0-pro`) |
| **Estimated Scope** | 2 engineering weeks |

---

## Goal & Business Impact

Earlier ecosystem reviews highlighted two structural gaps in `tool_muprog` / `enrol_programs` reporting:
1. Program plugins do not expose native **Moodle 5.x Report Builder (`core_reportbuilder`)** entities or datasources, blocking scheduled Core Report Builder email deliveries and forcing admins to write raw SQL.
2. Without an automated Free/Pro packaging pipeline and clean cross-plugin integration into `local_smartreport`, each plugin sells separately instead of powering the **SmartLearn Analytics Suite** flywheel.

Phase 4 wires native `core_reportbuilder` datasources into Moodle 5.x, locks down the bidirectional `local_smartreport` bridge, automates dual-tier CI/ZIP packaging, and executes the commercial launch playbook across Schools, Universities, and Corporate L&D teams.

---

## Workstream 1: Native Moodle 5.x `core_reportbuilder` Entities & Datasources

By implementing Moodle 4.5+/5.x's native Report Builder API, administrators automatically get **Moodle Core Report Builder scheduling, audience rules, and custom columns**—while `local_smartreport` Phase 2's `reportbuilder_adapter` can wrap them into KPI dashboards, PoP checkpoints, and Teams/Slack alerts with zero extra code in `report_programreport`!

### 1.1 Entities (`classes/reportbuilder/local/entities/`)
1. `program.php`: Program key/source (`enrol_programs`, `tool_muprog`, `category`, `learningplan`), fullname (`format_string`), `idnumber`, category/context, curriculum course count.
2. `allocation.php`: Allocation status (`Completed`, `In Progress`, `Overdue`, `Not Started`), `timestart`, `timedue`, `timecompleted`, completed count, required count, completion %, computed program average.
3. `program_course_status.php`: Course name, sequence index, cell status (`Completed`, `Passed`, `Failed`, `In Progress`, `Not Enrolled`), numeric percentage, raw score, completion timestamp, days since last access.

### 1.2 Custom Report Datasources (`classes/reportbuilder/datasource/`)
1. `program_allocations.php` — *"Program Allocations & Compliance"*: joins `user`, `program`, `allocation`, `cohort` (ideal for HR/Registrar scheduled compliance digests).
2. `program_course_matrix_rows.php` — *"Program Course-by-Course Breakdown"*: normalized `(program × user × course)` rows for pivoting, bottleneck reporting, and `local_smartreport` chart ingestion.
3. Enforce `report/programreport:viewall` / `viewcategory` / `viewteam` capability & tenant/category isolation inside datasource `add_base_condition_sql()` so Report Builder outputs respect the exact same permissions as the web matrix.

---

## Workstream 2: Bidirectional `local_smartreport` & `report_studentgrades` Suite Bridge

1. **Stable URL Deep-Link Contract:**
   - Support direct entry via `/report/programreport/index.php?program=<key>&status=<status>&cohort=<id>&sort=<col>&dir=<asc|desc>` so `local_smartreport`'s *"Programs & Pathways"* templates can open any filtered cohort matrix in one click (*"Open Live Matrix View →"*).
2. **Soft PHP Bridge Class (`classes/api/suite_bridge.php`):**
   - Optional zero-dependency service class consumed by `local_smartreport` or `report_studentgrades` via `class_exists('\report_programreport\api\suite_bridge')`:
     - `get_program_summary_cards(string $programkey, int $viewerid): ?array`
     - `get_matrix_url(string $programkey, array $filters = []): moodle_url`
     - `get_learner_program_peers_summary(int $userid, string $programkey): ?array` (optional cohort benchmark percentile rendered cleanly in `report_studentgrades` when both are installed).

---

## Workstream 3: Automated Dual-Tier Release Pipeline & CI Matrix

### 3.1 CI Workflow (`.github/workflows/ci.yml`)
* Run official `moodlehq/moodle-plugin-ci` across matrix:
  - Moodle branches: `MOODLE_405_STABLE`, `MOODLE_500_STABLE`, `MOODLE_501_STABLE` (plus `main` as available)
  - PHP versions: `8.2`, `8.3`, `8.4`
  - Databases: `mariadb`, `pgsql`
* Enforce automated checks on every PR across both `main` (Free) and `pro` branches: `phplint`, `phpcs`, `phpdoc`, `validate`, `savepoints`, `mustache`, `grunt`, and `phpunit`.

### 3.2 Dual-Edition Packaging Script (`package.sh` — Excluded via `.gitattributes`)
* Reads `version.php` on `main` (verifies 10-digit suffix `01`–`49`, `requires >= 2024100700`, zero Pro-only files, clean `amd/build/*.min.js`) → builds `dist/report_programreport-free-vX.Y.Z.zip` via `git archive`.
* Checks out `pro` (verifies 10-digit suffix `50`–`99`, e.g., `...90`, verifies `db/upgrade.php` conditional table/field guards match `db/install.xml`) → builds `dist/report_programreport-pro-vX.Y.Z.zip`.
* Verifies zero `.git/`, `plans/`, `MASTER_PLAN.md`, `programreport_implementation_plan.md`, `node_modules/`, or scratch files inside either ZIP.

---

## Workstream 4: Go-To-Market Playbook & Unified Suite Pricing

### 4.1 Core Market Positioning
> **"Cohort & Curriculum Intelligence Inside Standard Moodle — Track Every Program, Elective Set, Due Date & Compliance Risk Without SQL, Per-Seat SaaS Fees, or Moodle Workplace."**

* **Against Moodle Workplace / SaaS BI (IntelliBoard, LearnerScript):** Gives standard open-source Moodle 4.5–5.x + `tool_muprog` / `enrol_programs` / Course Category sites Workplace-grade program oversight, category/supervisor delegation, and scheduled compliance exports at a **flat annual site fee** with 100% on-premise data residency.
* **Against `block_configurable_reports` / Core Gradebook:** Zero SQL required, true dynamic $N$-course horizontal matrix pivoting (impossible in plain SQL grids), and one-click intervention workflows.

### 4.2 Vertical Positioning & Winning Demos

| Target Segment | Primary Buyer | Hero Demo Flow (2 Minutes) |
| :--- | :--- | :--- |
| **Universities & Colleges** | Academic Dean, Registrar, QA / Accreditation Lead | Select Degree Program (`atleast` elective set) → filter `Department / Category` → toggle **Inactivity Heatmap** → spotlight **Gateway Bottleneck** course → bulk nudge stalled students or drill into `report_studentgrades` transcript. |
| **Corporate Training / L&D** | L&D Director, HR Compliance Officer, Team Leads | Log in as **Line Manager** (sees only direct reports via profile field / `tool_musupervisor`) → filter `Expiring in 30 days / Overdue` → check Certificate verification column → export audit-ready numeric Excel + PDF pack. |
| **K-12 & Academies** | Principal, Academic Coordinator, Grade-Level Leads | Select **Grade-Level Course Category** (`cat_12`, no extra program plugin needed!) → review cohort pass rates across 8 subjects → select failing students → trigger `message_send` nudges + open `report_studentgrades` parent card. |

### 4.3 Harmonized SmartLearn Suite Pricing Ladder

| Product / Bundle | Free Edition (Moodle.org `...01`) | Pro Edition (Annual Site License `...90`) |
| :--- | :--- | :--- |
| **`report_programreport`** *(Standalone)* | `enrol_programs` + `tool_muprog` + Course Category matrix, dual-sticky sortable table, cohort filter, numeric Excel (`=AVERAGE()`) & CSV/PDF exports, Privacy API, EN/AR RTL | **\$199/yr** (School / Academy) · **\$399/yr** (University / Corporate) — Tree/elective/credit engine, overdue & certificate SLA tracking, Category/Teacher/Supervisor delegation, bulk `message_send` nudges, inactivity heatmaps, Competency Learning Plans, native `core_reportbuilder` datasources |
| **`report_studentgrades`** *(Micro Sibling)* | Multi-course transcript, weighted charts, What-If simulator, 1-click PDF/Excel, single Core AI summary | **\$149/yr** (School) · **\$299/yr** (Campus) |
| **`local_smartreport`** *(Macro Sibling)* | Section hub, 15+ cross-DB templates, AST SQL editor, pagination/sorting, CSV/XLSX, basic charts | **\$299–\$899/yr** (tiered by site size) |
| **SmartLearn Analytics Suite** *(All 3 Pro Plugins)* | Cross-linked across Moodle.org Free listings | **\$599/yr** (School / SME) · **\$999/yr** (University / Enterprise) — complete Macro → Meso → Micro BI + Program Matrix + AI Transcript suite |

---

## Verification & Testing Checklist

1. **Report Builder PHPUnit Tests (`tests/reportbuilder_test.php`):**
   - Extends `\core_reportbuilder\tests\core_reportbuilder_testcase`.
   - Verifies both datasources (`program_allocations`, `program_course_matrix_rows`) return expected columns, filters, and enforce Category/Supervisor/Admin scope boundaries.
2. **Release Artifact Audit:**
   - Run `./package.sh` and inspect `unzip -l dist/*.zip`: confirm **zero** dev/planning docs, valid 10-digit `version.php` (`...01` vs `...90`), and clean `amd/build/*.min.js`.
   - Test `Free v1.1.0 -> Pro v2.2.0` drop-in upgrade inside clean CI/staging Moodle container and verify zero DB errors.
3. **Full CI Green:**
   - GitHub Actions matrix passes across Moodle `4.5`, `5.0`, `5.1` × PHP `8.2`, `8.3`, `8.4` × `mariadb` & `pgsql`.

---

## Risks & Mitigations

| Risk | Likelihood | Impact | Mitigation |
| :--- | :---: | :---: | :--- |
| `core_reportbuilder` datasource API minor method signatures evolve between Moodle 4.5 and 5.2 | Medium | Medium | Pin `Moodle >= 4.5 (2024100700)` baseline and guard new 5.x-specific column/filter methods with CI tests across `405`, `500`, and `501` branches. |
| Large `program_course_matrix_rows` Report Builder datasets return $N \times M$ rows slowing core UI | Medium | Medium | Require mandatory program/category filter condition or enforce default active program condition on the datasource, and leverage `enrol_programs`/`tool_muprog` indexed allocation tables cleanly. |
| Free vs. Pro branch drift makes `git merge main` conflict-prone | Low | High | Keep Pro features cleanly separated in dedicated classes (`classes/source/learningplan_source.php`, `classes/reportbuilder/`, `classes/form/bulk_message_form.php`) with small feature hooks in shared files. |
