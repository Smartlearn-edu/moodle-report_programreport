# Program Report (`report_programreport`) for Moodle

The **Program Report** plugin provides an executive, program-centric matrix view of student performance across academic programs in Moodle. While student-centric reports show a single student across all their courses, `report_programreport` aggregates an entire cohort within an academic program, mapping students against curriculum courses in their defined sequence.

---

## 🌟 Key Features

- **Triple Curriculum Source Support**: Automatically detects and integrates with:
  - **Open LMS Programs** (`enrol_programs`)
  - **MuTMS Programs** (`tool_muprog` / `enrol_muprog`)
  - **Moodle Course Categories** (built-in fallback mode with optional subcategories and course caps)
- **Live Program & Category Search**: Debounced AJAX selector (`report_programreport_search_programs`) with grouped sources (`<optgroup>`).
- **Scale-Safe Batch Preloading & Lazy Hydration**: Eliminates $N \times M$ query bottlenecks using 500-ID chunked SQL queries, preloaded contexts, and lazy page-slice hydration.
- **Cohort, Group & Server-Side Sorting**: Filter by Moodle Cohorts and Course Groups, and sort server-side by student name, ID number, completed count, program average, or individual course grades.
- **Top KPI Cards**: Displays cohort metrics: Total Enrolled Students, Total Curriculum Courses, Program Completion Rate (%), and Cohort Average Grade.
- **Dual-Sticky Matrix Table**: Pinned student column and sticky header row with light/dark mode support.
- **Multi-Format Matrix Exports**:
  - **Excel (.xlsx)**: Numeric percentage cells (`0.0%`), dynamic `=IFERROR(AVERAGE(...))` formulas, auto-fitted column widths, frozen panes (`D5`), and optional header logo.
  - **CSV**: Streamed UTF-8 with BOM and formula-injection sanitization.
  - **Landscape PDF**: Chunked A4/A3 TCPDF landscape document with organization logo and bottom summary rows.
- **Deep Navigation Integration**:
  - Click any student name to open their detailed course grade breakdown in `report_studentgrades` (or Moodle's `/grade/report/overview/index.php` when `report_studentgrades` is not installed).
  - Click any course column header to open the course homepage.
  - Click any grade badge to open that student's user grader report.
- **Site Administration Branding**: Configure custom header logos, color pickers, and Course Category mode settings in Site Administration.

---

## 📋 Requirements

- **Moodle**: 4.5 LTS – 5.1 (`2024100700`)
- **PHP**: 8.1, 8.2, 8.3, 8.4
- **Curriculum Sources**: Works standalone with Moodle Course Categories, or with `enrol_programs` / `tool_muprog` installed.

---

## 🚀 Installation

1. Copy or clone the plugin directory into your Moodle reports folder:
   ```bash
   git clone https://github.com/Smartlearn-edu/moodle-report_programreport.git report/programreport
   ```
2. Log into your Moodle site as an administrator and navigate to **Site administration > Notifications** to complete the database upgrade.
3. Access the report under **Site administration > Reports > Program Report** or via `/report/programreport/index.php`.

---

## 🔒 Permissions & Privacy

- **GDPR Compliant**: Implements `\core_privacy\local\metadata\provider` and `\core_privacy\local\request\user_preference_provider` in `classes/privacy/provider.php` to declare and export the `report_programreport_lastprogram` user preference. No additional personal data is stored in custom database tables.
- **Access Control**: Strictly restricted to Site Administrators and managers holding `report/programreport:view` or `report/programreport:viewall`.

---

## 📄 License

Licensed under the [GNU General Public License v3 or later](https://www.gnu.org/licenses/gpl-3.0.html).
Copyright &copy; 2026 Mohammad Nabil (<mohammad@smartlearn.education>).
