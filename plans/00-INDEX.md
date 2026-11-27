# `report_programreport` Master Development & Commercialization Plans

> **Repository Baseline:** `report_programreport` `v1.0.0` (`$plugin->version = 2026111004`, commit `adef717`)  
> **Target Stack:** Moodle 4.5+ / 5.x (`2024100700+`) · PHP 8.2–8.4 · MySQL 8.4+ / MariaDB 10.11+ / PostgreSQL 14+  
> **Distribution Strategy:** **In-Place Drop-In Upgrade Model** (Same Frankenstyle component `report_programreport`, 10-digit version offset `YYYYMMDD01` Free → `YYYYMMDD90` Pro/Enterprise)

---

## Executive Strategy Summary

`report_programreport` serves a clean structural niche inside Moodle: a **program-centric `Students × Sequenced Courses` matrix** supporting both Open LMS Programs (`enrol_programs`) and MuTMS Programs (`tool_muprog`), batch-preloading grade items, grades, completions, and enrolments across cohorts.

However, a line-by-line review of `v1.0.0` (`adef717`) and `MASTER_PLAN.md` shows immediate blockers before Moodle.org publication or scale deployment: an N+1 context-loading loop in `get_courses_in_sequence()`, a pass-rate footer contradiction (`>= 50.0` counting failed students as passed), dead color pickers alongside an invisible KPI icon (`.bg-purple`), missing `archived = 0` and enrolment time-window guards, full-cohort PHP object hydration before paging, a contradicting `null_provider` Privacy API, missing CSRF/CSV sanitization, inline JS, and 73 PHPCS errors across 6 files.

Resolving `MASTER_PLAN.md`'s open ambiguities:
1. **Standardized Platform Floor:** Raise `$plugin->requires` from Moodle 4.1 (`2022112800`, security EOL Dec 2025) to **Moodle 4.5 LTS / 5.x (`2024100700`)**, while preserving Bootstrap 4/5 dropdown attributes (`data-toggle` + `data-bs-toggle`) and migrating FontAwesome 4 classes to Moodle `{{#pix}}` / FA6 equivalents.
2. **Resolved Branding Strategy:** Keep `report_logo`, `header_primary_color`, `header_secondary_color`, and the 4 status/grade colors (`settings.php#L51-L92`), align setting labels strictly with status semantics, add `inherit_studentgrades_branding` (default `0`), and emit scoped CSS custom properties on `.report-programreport-wrapper` so Web UI, Excel, and TCPDF consume one source of truth.
3. **5-Phase Execution Split:** Split the overloaded Phase 2 from `MASTER_PLAN.md` into **Phases 0–4**, matching the sibling `local_smartreport/plans/` structure so every phase is independently buildable and verifiable.

### Core Differentiators Across the Roadmap
1. **True Curriculum Tree Semantics:** Group courses by program sets (`All`, `At least N of M` electives, `Minimum credits`) and read real allocation completion/due dates rather than assuming flat linear lists.
2. **10x Market Expansion via Course Categories & Learning Plans:** Unlock the matrix for every Moodle site—even without `enrol_programs` or `tool_muprog` installed.
3. **Scoped Role Delegation:** Safely serve Faculty Deans (`CONTEXT_COURSECAT`), Teachers (`CONTEXT_COURSE` / Cohorts), and Corporate Line Managers (`tool_musupervisor` / profile fields) without Site Admin escalation.
4. **Closed-Loop Interventions:** Turn failed/stalled/overdue cells directly into bulk Moodle messages (`message_send`), inactivity heatmaps, and intervention rosters.
5. **Native Moodle 5.x `core_reportbuilder` + SmartLearn Suite Flywheel:** Expose normalized program entities to Moodle Report Builder and `local_smartreport`, while drilling student dossiers straight into `report_studentgrades`.

---

## Phase Dependency Flow

```mermaid
flowchart LR
    P0["Phase 0 (v1.0.1-free)<br/>Bugs, N+1, GDPR & Moodle.org"] --> P1["Phase 1 (v1.1.0-free)<br/>SQL Paging, Categories & Matrix UX"]
    P1 --> P2["Phase 2 (v2.0.0-pro)<br/>Tree Rules, Compliance & RBAC Delegation"]
    P2 --> P3["Phase 3 (v2.1.0-pro)<br/>Bulk Nudges, Heatmaps & Competencies"]
    P2 --> P4["Phase 4 (v2.2.0-pro)<br/>Core Report Builder, Suite Bridge & GTM"]
    P3 --> P4
```

---

## Master Phase Index

| Phase | Plan Document | Target Release / Version | Edition | Core Goal | Dependencies | Est. Scope |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Phase 0** | [01-phase-0-stabilization-security-moodleorg.md](./01-phase-0-stabilization-security-moodleorg.md) | `v1.0.1-free` (`YYYYMMDD01`) | **Free** | Fix N+1 context query, pass-rate bug, grade types/time windows, invisible KPI icon, branding CSS vars, `user_preference_provider`, CSV/CSRF, inline JS, `lang/ar`, PHPCS & PHPUnit | Baseline `v1.0.0` (`2026111004`) | ~4–5 days |
| **Phase 1** | [02-phase-1-scale-categories-matrix-ux.md](./02-phase-1-scale-categories-matrix-ux.md) | `v1.1.0-free` (`YYYYMMDD01`) | **Free** | SQL-first pagination, chunked batches, deduplicated tree parser, Course Categories source, numeric Excel + chunked PDF, dual-sticky headers, sorting, cohorts, AJAX selector | Phase 0 | ~2 weeks |
| **Phase 2** | [03-phase-2-tree-compliance-delegation-pro.md](./03-phase-2-tree-compliance-delegation-pro.md) | `v2.0.0-pro` (`YYYYMMDD90`) | **Pro** | Dual-branch `main`/`pro` setup, set/elective/credit tree matrix, allocation & evidence completion, overdue/expiry compliance + certificates, Category/Cohort/Supervisor RBAC | Phase 1 | ~2–3 weeks |
| **Phase 3** | [04-phase-3-bulk-interventions-competencies.md](./04-phase-3-bulk-interventions-competencies.md) | `v2.1.0-pro` (`YYYYMMDD90`) | **Pro** | Bulk matrix checkboxes + `modalform` `message_send` nudges, inactivity/bottleneck heatmap mode, Competency Learning Plans source, `report_studentgrades` row actions | Phase 2 | ~2 weeks |
| **Phase 4** | [05-phase-4-reportbuilder-suite-bridge-gtm.md](./05-phase-4-reportbuilder-suite-bridge-gtm.md) | `v2.2.0-pro` (`YYYYMMDD90`) | **Pro / GTM** | Native `core_reportbuilder` entities & datasources, `local_smartreport` bidirectional bridge, `package.sh` + CI matrix, Moodle.org submission & GTM pricing launch | Phases 2 & 3 | ~2 weeks |

---

## Suite Boundary Charter (SmartLearn Analytics Ecosystem)

Aligned with `MASTER_PLAN.md` and `local_smartreport/plans/00-INDEX.md`, `report_programreport` operates strictly as the **Meso Cohort × Curriculum Layer**:

| Domain / Responsibility | Owner | Integration Strategy in `report_programreport` |
| :--- | :--- | :--- |
| Pivoted `Students × Sequenced Courses` cohort/category matrix, tree/elective completion, compliance SLAs, inactivity heatmaps, bulk nudges & `core_reportbuilder` program entities | **`report_programreport`** (Core) | Primary implementation across Phases 0–4 |
| Site/category SQL & No-SQL BI hub, Chart.js dashboards, 3:00 AM snapshots, PoP deltas, scheduled Email/Teams/Slack operational alerts & RAG AI SQL copilot | **`local_smartreport`** (Macro Layer) | **Do NOT build** custom SQL, multi-chart BI, or cron email scheduler here; expose `core_reportbuilder` datasources & `/report/programreport/index.php?program=<key>` URL contract |
| Official single-student GPA transcripts, Parent Portal (`local_parentportal`), weekly parent digests, Zero-PII pedagogical AI evaluation & learner Mobile App | **`report_studentgrades`** (Micro Layer) | **Do NOT build** duplicate student AI stack, parent portal, or `db/mobile.php`; link row actions to `?userid=...&program=...` (falling back to core `/grade/report/overview/index.php`) |

---

## Dual-Tier Versioning & Branching Rules

Following Moodle's **In-Place Drop-In Upgrade Model**:
1. **Identical Component Name:** Both editions share `$plugin->component = 'report_programreport';`.
2. **Strict 10-Digit `INT(10)` Version Numbers** (must remain $\le 2,147,483,647$):
   - **Free (`main` branch):** `YYYYMMDD01`–`YYYYMMDD49` (e.g., `2026120101`, `$plugin->release = 'v1.0.1-free'`).
   - **Pro (`pro` branch):** `YYYYMMDD50`–`YYYYMMDD99`, standard `90` suffix (e.g., `2026122090`, `$plugin->release = 'v2.0.0-pro'`).
   - Ensures Free $\rightarrow$ Pro ZIP upload triggers `db/upgrade.php` automatically and prevents Moodle.org from prompting downgrades over Pro installs.
3. **100% Unobfuscated GPL v3 Source:** Zero ionCube/eval/nagware; idempotent `$dbman->table_exists()` / `$dbman->field_exists()` checks in `db/upgrade.php`.

---

## Global Quality Gates (Every Phase Must Pass Before Merge)

| Gate | Requirement | Verification Tool / Command |
| :--- | :--- | :--- |
| **Platform Compatibility** | Moodle 4.5, 5.0, 5.1, 5.2+ · PHP 8.2, 8.3, 8.4 · MySQL 8.4+ / MariaDB 10.11+ / PostgreSQL 14+ | PHPUnit + DB matrix runs |
| **Moodle Code Standards** | 0 PHPCS errors, 0 PHPCS warnings, 0 `phplint` errors, valid Mustache & clean `grunt amd` | `moodle-plugin-ci` / `validator.py` |
| **Zero N+1 Queries** | Zero `$DB` queries or uncached `context_*::instance()` / `format_string()` calls inside loops | Code audit + `$DB->perf_get_queries()` assertions in PHPUnit |
| **Automated Test Suite** | PHPUnit tests for sources, matrix math, RBAC isolation, exports, privacy API, `core_reportbuilder` | `vendor/bin/phpunit --testsuite report_programreport_testsuite` |
| **Bilingual & RTL Parity** | 100% key parity between `lang/en/report_programreport.php` and `lang/ar/report_programreport.php`; verified RTL sticky table | Automated lang diff + visual RTL QA |
| **Workspace Safety Redline** | Never touch `/var/www/`; exclude planning docs (`plans/`, `MASTER_PLAN.md`, `programreport_implementation_plan.md`) via `.gitattributes` `export-ignore` | `git status` + `git archive` check |
