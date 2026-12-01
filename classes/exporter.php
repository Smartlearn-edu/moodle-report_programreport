<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Exporter engine for report_programreport.
 *
 * Supports numeric Excel (.xlsx), formula-safe CSV, and chunked A4/A3 Landscape PDF exports.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport;

use core_text;
use moodle_url;

/**
 * Exporter class for matrix report data.
 */
class exporter {
    /**
     * Convert a 0-based column index into an Excel column letter (e.g. 0 => A, 26 => AA).
     *
     * @param int $colindex Zero-based column index.
     * @return string
     */
    public static function excel_col_letter(int $colindex): string {
        if ($colindex < 0) {
            return 'A';
        }
        $letter = '';
        $n = $colindex;
        while ($n >= 0) {
            $letter = chr(($n % 26) + 65) . $letter;
            $n = intdiv($n, 26) - 1;
        }
        return $letter;
    }

    /**
     * Neutralize spreadsheet formula prefixes to prevent CSV formula injection.
     *
     * @param string $value Raw cell text.
     * @return string
     */
    public static function sanitize_csv_cell(string $value): string {
        if ($value === '' || $value === '-') {
            return $value;
        }

        $first = substr($value, 0, 1);
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Build formatted export metadata summary line.
     *
     * @param array $kpis KPI metric array.
     * @return string
     */
    private static function build_metadata_summary(array $kpis): string {
        $generated = get_string(
            'exportmeta_generated',
            'report_programreport',
            userdate(time(), get_string('strftimedatetime', 'langconfig'))
        );
        return implode(' | ', [
            $generated,
            get_string('kpi_totalstudents', 'report_programreport') . ': ' . ($kpis['total_students'] ?? 0),
            get_string('kpi_totalcourses', 'report_programreport') . ': ' . ($kpis['total_courses'] ?? 0),
            get_string('kpi_completionrate', 'report_programreport') . ': ' .
                ($kpis['completion_rate_formatted'] ?? '0.0%'),
            get_string('kpi_cohortaverage', 'report_programreport') . ': ' .
                ($kpis['cohort_average_formatted'] ?? '-'),
        ]);
    }

    /**
     * Export matrix report to numeric Excel (.xlsx) workbook.
     *
     * @param matrix_builder $builder
     * @return void
     */
    public static function export_excel(matrix_builder $builder): void {
        global $CFG, $SITE;

        require_once($CFG->libdir . '/excellib.class.php');

        $proginfo = $builder->get_program_info();
        $progname = $proginfo ? $proginfo->fullname : get_string('pluginname', 'report_programreport');
        $safeprogname = clean_filename(str_replace(' ', '_', $progname)) ?: 'program';
        $filename = 'program_report_' . $safeprogname . '_' . date('Ymd_His') . '.xlsx';

        $workbook = new \MoodleExcelWorkbook('-');
        $workbook->send($filename);

        $sheetname = get_string('pluginname', 'report_programreport');
        $sheetname = strtr(trim($sheetname, "'"), '[]*/\?:', '       ');
        $sheetname = core_text::substr($sheetname, 0, 31) ?: 'Program Report';
        $worksheet = $workbook->add_worksheet($sheetname);

        $colors = matrix_builder::get_color_settings();
        $primary = $colors['header_primary'];
        $headertext = matrix_builder::get_contrast_text_color($primary);

        // Excel cell formatting styles.
        $fmttitle = $workbook->add_format([
            'bold' => 1,
            'size' => 14,
            'color' => $primary,
        ]);
        $fmtsub = $workbook->add_format([
            'size' => 9,
            'color' => '#64748b',
            'italic' => 1,
        ]);
        $fmtheader = $workbook->add_format([
            'bold' => 1,
            'size' => 10,
            'color' => $headertext,
            'bg_color' => $primary,
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'center',
            'text_wrap' => 1,
        ]);
        $fmtheaderleft = $workbook->add_format([
            'bold' => 1,
            'size' => 10,
            'color' => $headertext,
            'bg_color' => $primary,
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'left',
        ]);
        $fmtcellleft = $workbook->add_format([
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'left',
        ]);
        $fmtcellcenter = $workbook->add_format([
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'center',
        ]);
        $fmtnumboldcenter = $workbook->add_format([
            'bold' => 1,
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'center',
            'num_format' => '0.0%',
        ]);
        $fmtcellboldcenter = $workbook->add_format([
            'bold' => 1,
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'center',
        ]);
        $fmtsummarylabel = $workbook->add_format([
            'bold' => 1,
            'bg_color' => '#e2e8f0',
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'left',
        ]);
        $fmtsummarycenter = $workbook->add_format([
            'bold' => 1,
            'bg_color' => '#e2e8f0',
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'center',
        ]);
        $fmtsummarypct = $workbook->add_format([
            'bold' => 1,
            'bg_color' => '#e2e8f0',
            'border' => 1,
            'v_align' => 'center',
            'h_align' => 'center',
            'num_format' => '0.0%',
        ]);

        // Status cell formats (string and numeric percentage variants).
        $statusstrformats = [];
        $statusnumformats = [];
        $statuscolorkeys = [
            'completed' => 'grade_excellent',
            'passed' => 'grade_good',
            'inprogress' => 'grade_pass',
            'failed' => 'grade_fail',
        ];
        foreach ($statuscolorkeys as $status => $ckey) {
            $bg = $colors[$ckey];
            $fg = matrix_builder::get_contrast_text_color($bg);
            $statusstrformats[$status] = $workbook->add_format([
                'bold' => 1,
                'border' => 1,
                'v_align' => 'center',
                'h_align' => 'center',
                'bg_color' => $bg,
                'color' => $fg,
            ]);
            $statusnumformats[$status] = $workbook->add_format([
                'bold' => 1,
                'border' => 1,
                'v_align' => 'center',
                'h_align' => 'center',
                'bg_color' => $bg,
                'color' => $fg,
                'num_format' => '0.0%',
            ]);
        }
        $statusstrformats['notenrolled'] = $fmtcellcenter;

        $kpis = $builder->get_kpi_metrics();
        $courses = $builder->get_courses();
        $rows = $builder->get_filtered_student_rows();
        $stats = $builder->get_course_stats();
        $colwidths = [];

        $trackwidth = function (int $col, string $text) use (&$colwidths): void {
            $len = core_text::strlen($text) + 3;
            if (!isset($colwidths[$col]) || $len > $colwidths[$col]) {
                $colwidths[$col] = $len;
            }
        };

        // 1. Report title and metadata banner.
        $sitename = format_string($SITE->fullname, true, ['context' => \context_system::instance()]);
        $titletext = $sitename . ' - ' . get_string('pluginname', 'report_programreport') . ': ' . $progname;
        $worksheet->write_string(0, 0, $titletext, $fmttitle);
        $worksheet->write_string(1, 0, self::build_metadata_summary($kpis), $fmtsub);

        // 2. Table column headers.
        $rowidx = 3;
        $colidx = 0;

        $headers = [
            [get_string('student', 'report_programreport'), $fmtheaderleft],
            [get_string('idnumber', 'report_programreport'), $fmtheader],
            [get_string('email'), $fmtheaderleft],
        ];
        foreach ($headers as [$label, $fmt]) {
            $worksheet->write_string($rowidx, $colidx, $label, $fmt);
            $trackwidth($colidx, $label);
            $colidx++;
        }

        $firstcoursecol = $colidx;
        foreach ($courses as $c) {
            $worksheet->write_string($rowidx, $colidx, $c->fullname, $fmtheader);
            $trackwidth($colidx, $c->fullname);
            $colidx++;
        }

        $trailingheaders = [
            get_string('completedcourses', 'report_programreport'),
            get_string('progavg', 'report_programreport'),
            get_string('progstatus', 'report_programreport'),
        ];
        $progavgcol = $colidx + 1;
        foreach ($trailingheaders as $label) {
            $worksheet->write_string($rowidx, $colidx, $label, $fmtheader);
            $trackwidth($colidx, $label);
            $colidx++;
        }
        $lastcolidx = $colidx - 1;

        // 3. Student data rows (1-based Excel row range starts at 5).
        $rowidx++;
        $firstexcelrow = $rowidx + 1;
        foreach ($rows as $r) {
            $colidx = 0;
            $idval = $r->idnumber ?: '-';
            $emailval = $r->email ?: '-';

            $worksheet->write_string($rowidx, $colidx, $r->fullname, $fmtcellleft);
            $trackwidth($colidx++, $r->fullname);
            $worksheet->write_string($rowidx, $colidx, $idval, $fmtcellcenter);
            $trackwidth($colidx++, $idval);
            $worksheet->write_string($rowidx, $colidx, $emailval, $fmtcellleft);
            $trackwidth($colidx++, $emailval);

            foreach ($r->courses as $c) {
                if ($c->percentage !== null && empty($c->is_scale)) {
                    $fmt = $statusnumformats[$c->status] ?? $fmtnumboldcenter;
                    $worksheet->write_number($rowidx, $colidx, $c->percentage / 100.0, $fmt);
                    $trackwidth($colidx, '100.0%');
                } else {
                    $fmt = $statusstrformats[$c->status] ?? $fmtcellcenter;
                    $worksheet->write_string($rowidx, $colidx, $c->percentage_formatted, $fmt);
                    $trackwidth($colidx, $c->percentage_formatted);
                }
                $colidx++;
            }

            $worksheet->write_string($rowidx, $colidx, $r->completed_ratio, $fmtcellcenter);
            $trackwidth($colidx++, $r->completed_ratio);

            if ($r->prog_avg !== null) {
                $worksheet->write_number($rowidx, $colidx, $r->prog_avg / 100.0, $fmtnumboldcenter);
                $trackwidth($colidx, '100.0%');
            } else {
                $worksheet->write_string($rowidx, $colidx, '-', $fmtcellboldcenter);
            }
            $colidx++;

            $worksheet->write_string($rowidx, $colidx, $r->prog_status_label, $fmtcellcenter);
            $trackwidth($colidx, $r->prog_status_label);
            $rowidx++;
        }
        $lastexcelrow = $rowidx;
        $hasdatarows = (count($rows) > 0);

        // 4. Bottom summary rows.
        // Row A: Course Averages using live Excel =AVERAGE() formulas.
        $colidx = 0;
        $worksheet->write_string($rowidx, $colidx++, get_string('courseaverages', 'report_programreport'), $fmtsummarylabel);
        $worksheet->write_string($rowidx, $colidx++, '', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '', $fmtsummarycenter);
        foreach ($stats as $st) {
            if ($hasdatarows) {
                $letter = self::excel_col_letter($colidx);
                $formula = "=IFERROR(AVERAGE({$letter}{$firstexcelrow}:{$letter}{$lastexcelrow}),\"-\")";
                $worksheet->write_formula($rowidx, $colidx, $formula, $fmtsummarypct);
            } else {
                $worksheet->write_string($rowidx, $colidx, '-', $fmtsummarycenter);
            }
            $colidx++;
        }
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        if ($hasdatarows) {
            $avgletter = self::excel_col_letter($progavgcol);
            $avgformula = "=IFERROR(AVERAGE({$avgletter}{$firstexcelrow}:{$avgletter}{$lastexcelrow}),\"-\")";
            $worksheet->write_formula($rowidx, $colidx++, $avgformula, $fmtsummarypct);
        } else {
            $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        }
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        $rowidx++;

        // Row B: Pass Rate (numeric percentages).
        $colidx = 0;
        $worksheet->write_string($rowidx, $colidx++, get_string('passrate', 'report_programreport'), $fmtsummarylabel);
        $worksheet->write_string($rowidx, $colidx++, '', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '', $fmtsummarycenter);
        foreach ($stats as $st) {
            if (isset($st->pass_rate) && $st->pass_rate !== null) {
                $worksheet->write_number($rowidx, $colidx, $st->pass_rate / 100.0, $fmtsummarypct);
            } else {
                $worksheet->write_string($rowidx, $colidx, '-', $fmtsummarycenter);
            }
            $colidx++;
        }
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        $rowidx++;

        // Row C: Completed Count (numeric integers).
        $colidx = 0;
        $worksheet->write_string($rowidx, $colidx++, get_string('completedcount', 'report_programreport'), $fmtsummarylabel);
        $worksheet->write_string($rowidx, $colidx++, '', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '', $fmtsummarycenter);
        foreach ($stats as $st) {
            $worksheet->write_number($rowidx, $colidx, (int)$st->completed_count, $fmtsummarycenter);
            $colidx++;
        }
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);
        $worksheet->write_string($rowidx, $colidx++, '-', $fmtsummarycenter);

        // Apply auto-calculated column widths.
        foreach ($colwidths as $c => $width) {
            $clamped = max(12, min(32, $width));
            $worksheet->set_column($c, $c, $clamped);
        }

        // Freeze header rows (1-4) and student columns (A-C) plus embed logo when PhpSpreadsheet exposes worksheet.
        if (isset($worksheet->worksheet) && is_object($worksheet->worksheet)) {
            if (method_exists($worksheet->worksheet, 'freezePane')) {
                $worksheet->worksheet->freezePane('D5');
            }
            self::attach_excel_logo($worksheet->worksheet, max($firstcoursecol, $lastcolidx));
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        $workbook->close();
        exit;
    }

    /**
     * Attach stored raster institution logo into the top-right banner of a PhpSpreadsheet worksheet.
     *
     * @param object $sheet Underlying PhpSpreadsheet Worksheet.
     * @param int $targetcol Zero-based column index for anchoring the logo.
     * @return void
     */
    private static function attach_excel_logo(object $sheet, int $targetcol): void {
        if (!class_exists('\PhpOffice\PhpSpreadsheet\Worksheet\Drawing')) {
            return;
        }

        try {
            $found = self::find_stored_logo();
            if ($found === null) {
                return;
            }
            $file = $found['file'];
            $mime = $file->get_mimetype();
            $extmap = [
                'image/png' => 'png',
                'image/jpeg' => 'jpg',
                'image/gif' => 'gif',
            ];
            if (!isset($extmap[$mime])) {
                return;
            }

            $tmpdir = make_request_directory();
            $logopath = $tmpdir . '/report_logo.' . $extmap[$mime];
            file_put_contents($logopath, $file->get_content());

            $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $drawing->setName('Logo');
            $drawing->setPath($logopath);
            $drawing->setHeight(36);
            $drawing->setCoordinates(self::excel_col_letter($targetcol) . '1');
            $drawing->setWorksheet($sheet);

            if (method_exists($sheet, 'getRowDimension')) {
                $sheet->getRowDimension(1)->setRowHeight(32);
            }
        } catch (\Throwable $e) {
            debugging('report_programreport: Failed attaching Excel logo: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Export matrix report to CSV stream.
     *
     * @param matrix_builder $builder
     * @return void
     */
    public static function export_csv(matrix_builder $builder): void {
        global $SITE;

        $proginfo = $builder->get_program_info();
        $progname = $proginfo ? $proginfo->fullname : get_string('pluginname', 'report_programreport');
        $safeprogname = clean_filename(str_replace(' ', '_', $progname)) ?: 'program';
        $filename = 'program_report_' . $safeprogname . '_' . date('Ymd_His') . '.csv';

        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        // Output UTF-8 Byte Order Mark (BOM) for correct Unicode rendering in Excel.
        echo "\xEF\xBB\xBF";

        $fp = fopen('php://output', 'w');

        $kpis = $builder->get_kpi_metrics();
        $courses = $builder->get_courses();
        $rows = $builder->get_filtered_student_rows();
        $stats = $builder->get_course_stats();
        $sitename = format_string($SITE->fullname, true, ['context' => \context_system::instance()]);

        // 1. Title and metadata.
        fputcsv($fp, [self::sanitize_csv_cell(
            $sitename . ' - ' . get_string('pluginname', 'report_programreport') . ': ' . $progname
        )]);
        fputcsv($fp, [
            self::sanitize_csv_cell(get_string(
                'exportmeta_generated',
                'report_programreport',
                userdate(time(), get_string('strftimedatetime', 'langconfig'))
            )),
            self::sanitize_csv_cell(
                get_string('kpi_totalstudents', 'report_programreport') . ': ' . ($kpis['total_students'] ?? 0)
            ),
            self::sanitize_csv_cell(
                get_string('kpi_totalcourses', 'report_programreport') . ': ' . ($kpis['total_courses'] ?? 0)
            ),
            self::sanitize_csv_cell(
                get_string('kpi_completionrate', 'report_programreport') . ': ' .
                ($kpis['completion_rate_formatted'] ?? '0.0%')
            ),
            self::sanitize_csv_cell(
                get_string('kpi_cohortaverage', 'report_programreport') . ': ' .
                ($kpis['cohort_average_formatted'] ?? '-')
            ),
        ]);
        fputcsv($fp, []);

        // 2. Header row.
        $header = [
            self::sanitize_csv_cell(get_string('student', 'report_programreport')),
            self::sanitize_csv_cell(get_string('idnumber', 'report_programreport')),
            self::sanitize_csv_cell(get_string('email')),
        ];
        foreach ($courses as $c) {
            $header[] = self::sanitize_csv_cell($c->fullname);
        }
        $header[] = self::sanitize_csv_cell(get_string('completedcourses', 'report_programreport'));
        $header[] = self::sanitize_csv_cell(get_string('progavg', 'report_programreport'));
        $header[] = self::sanitize_csv_cell(get_string('progstatus', 'report_programreport'));
        fputcsv($fp, $header);

        // 3. Student rows.
        foreach ($rows as $r) {
            $rowdata = [
                self::sanitize_csv_cell($r->fullname),
                self::sanitize_csv_cell($r->idnumber ?: '-'),
                self::sanitize_csv_cell($r->email ?: '-'),
            ];
            foreach ($r->courses as $c) {
                $rowdata[] = self::sanitize_csv_cell($c->percentage_formatted);
            }
            $rowdata[] = self::sanitize_csv_cell($r->completed_ratio);
            $rowdata[] = self::sanitize_csv_cell($r->prog_avg_formatted);
            $rowdata[] = self::sanitize_csv_cell($r->prog_status_label);
            fputcsv($fp, $rowdata);
        }

        // 4. Summary rows.
        $avgrow = [self::sanitize_csv_cell(get_string('courseaverages', 'report_programreport')), '', ''];
        foreach ($stats as $st) {
            $avgrow[] = self::sanitize_csv_cell($st->average_formatted);
        }
        $avgrow[] = '-';
        $avgrow[] = self::sanitize_csv_cell($kpis['cohort_average_formatted'] ?? '-');
        $avgrow[] = '-';
        fputcsv($fp, $avgrow);

        $passrow = [self::sanitize_csv_cell(get_string('passrate', 'report_programreport')), '', ''];
        foreach ($stats as $st) {
            $passrow[] = self::sanitize_csv_cell($st->pass_rate_formatted);
        }
        $passrow[] = '-';
        $passrow[] = '-';
        $passrow[] = '-';
        fputcsv($fp, $passrow);

        $comprow = [self::sanitize_csv_cell(get_string('completedcount', 'report_programreport')), '', ''];
        foreach ($stats as $st) {
            $comprow[] = self::sanitize_csv_cell((string)$st->completed_count);
        }
        $comprow[] = '-';
        $comprow[] = '-';
        $comprow[] = '-';
        fputcsv($fp, $comprow);

        fclose($fp);
        exit;
    }

    /**
     * Export matrix report to chunked A4/A3 Landscape PDF.
     *
     * @param matrix_builder $builder
     * @return void
     */
    public static function export_pdf(matrix_builder $builder): void {
        global $CFG, $SITE;

        require_once($CFG->libdir . '/pdflib.php');

        $proginfo = $builder->get_program_info();
        $progname = $proginfo ? $proginfo->fullname : get_string('pluginname', 'report_programreport');
        $safeprogname = clean_filename(str_replace(' ', '_', $progname)) ?: 'program';
        $filename = 'program_report_' . $safeprogname . '_' . date('Ymd_His') . '.pdf';

        $kpis = $builder->get_kpi_metrics();
        $courses = $builder->get_courses();
        $rows = $builder->get_filtered_student_rows();
        $stats = $builder->get_course_stats();
        $numcourses = count($courses);

        $colors = matrix_builder::get_color_settings();
        $primary = $colors['header_primary'];
        $secondary = $colors['header_secondary'];
        $headertext = matrix_builder::get_contrast_text_color($primary);

        $ccompleted = $colors['grade_excellent'];
        $ccompletedtext = matrix_builder::get_contrast_text_color($ccompleted);
        $cpassed = $colors['grade_good'];
        $cpassedtext = matrix_builder::get_contrast_text_color($cpassed);
        $cinprog = $colors['grade_pass'];
        $cinprogtext = matrix_builder::get_contrast_text_color($cinprog);
        $cfailed = $colors['grade_fail'];
        $cfailedtext = matrix_builder::get_contrast_text_color($cfailed);

        // Switch automatically to A3 landscape when curriculum exceeds 14 courses.
        $papersize = ($numcourses > 14) ? 'A3' : 'A4';
        $pdf = new \pdf('L', 'mm', $papersize);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetTitle($progname . ' - ' . get_string('pluginname', 'report_programreport'));
        $pdf->SetAuthor($SITE->fullname);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->AddPage();

        // Scale typography smoothly to fit wide matrices cleanly.
        $fontsize = 8.5;
        if ($numcourses > 20) {
            $fontsize = 6.0;
        } else if ($numcourses > 14) {
            $fontsize = 7.0;
        } else if ($numcourses > 12) {
            $fontsize = 6.5;
        } else if ($numcourses > 7) {
            $fontsize = 7.5;
        }

        $style = '<style>
            table.meta-table { width: 100%; border-bottom: 2px solid ' . $primary . '; margin-bottom: 10px; }
            h1 { color: ' . $primary . '; font-size: 14pt; margin: 0; }
            .kpi-box { background-color: #f8fafc; border: 1px solid #cbd5e1; padding: 4px 8px;
                font-size: 8pt; margin-bottom: 8px; border-left: 3px solid ' . $secondary . '; }
            table.matrix { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: ' . $fontsize . 'pt; }
            table.matrix th { background-color: ' . $primary . '; color: ' . $headertext . ';
                font-weight: bold; border: 1px solid #4a5568; padding: 4px; text-align: center; }
            table.matrix th.th-student { text-align: left; }
            table.matrix td { border: 1px solid #cbd5e1; padding: 3px 4px; text-align: center; color: #1e293b; }
            table.matrix td.td-student { text-align: left; font-weight: bold; }
            table.matrix tr.summary-row td { background-color: #e2e8f0; font-weight: bold; }
            .badge-completed { background-color: ' . $ccompleted . '; color: ' . $ccompletedtext . '; font-weight: bold; }
            .badge-passed { background-color: ' . $cpassed . '; color: ' . $cpassedtext . '; font-weight: bold; }
            .badge-failed { background-color: ' . $cfailed . '; color: ' . $cfailedtext . '; font-weight: bold; }
            .badge-inprogress { background-color: ' . $cinprog . '; color: ' . $cinprogtext . '; font-weight: bold; }
            .badge-notenrolled { background-color: #f1f5f9; color: #6c757d; }
        </style>';

        $logohtml = self::get_report_logo_html(150, 40);
        $sitename = format_string($SITE->fullname);
        $pluginlabel = get_string('pluginname', 'report_programreport');
        $generated = userdate(time(), get_string('strftimedatetime', 'langconfig'));

        // Header and metadata table.
        $metahtml = '<table class="meta-table"><tr>';
        $metahtml .= '<td style="width: 70%;">';
        $metahtml .= '<h1>' . s($progname) . '</h1>';
        $metahtml .= '<p style="font-size: 9pt; color: #475569; margin: 2px 0 0 0;"><strong>' .
            $sitename . '</strong> &bull; ' . $pluginlabel . '</p>';
        $metahtml .= '<p style="font-size: 8pt; color: #64748b; margin: 2px 0 0 0;">' . $generated . '</p>';
        $metahtml .= '</td>';
        $metahtml .= '<td style="width: 30%; text-align: right;">';
        if (!empty($logohtml)) {
            $metahtml .= $logohtml;
        }
        $metahtml .= '</td>';
        $metahtml .= '</tr></table>';

        // KPI summary bar.
        $kpihtml = '<table class="kpi-box" style="width: 100%;"><tr>';
        $kpihtml .= '<td style="width: 25%;"><strong>' .
            get_string('kpi_totalstudents', 'report_programreport') . ':</strong> ' .
            ($kpis['total_students'] ?? 0) . '</td>';
        $kpihtml .= '<td style="width: 25%;"><strong>' .
            get_string('kpi_totalcourses', 'report_programreport') . ':</strong> ' .
            ($kpis['total_courses'] ?? 0) . '</td>';
        $kpihtml .= '<td style="width: 25%;"><strong>' .
            get_string('kpi_completionrate', 'report_programreport') . ':</strong> ' .
            ($kpis['completion_rate_formatted'] ?? '0.0%') . '</td>';
        $kpihtml .= '<td style="width: 25%;"><strong>' .
            get_string('kpi_cohortaverage', 'report_programreport') . ':</strong> ' .
            ($kpis['cohort_average_formatted'] ?? '-') . '</td>';
        $kpihtml .= '</tr></table>';

        $pdf->writeHTML($style . $metahtml . $kpihtml);

        // Shared matrix column header HTML.
        $tablehead = '<thead><tr>';
        $tablehead .= '<th class="th-student">' . get_string('student', 'report_programreport') . '</th>';
        $tablehead .= '<th>' . get_string('idnumber', 'report_programreport') . '</th>';
        foreach ($courses as $c) {
            $tablehead .= '<th>' . s($c->shortname ?: $c->fullname) . '</th>';
        }
        $tablehead .= '<th>' . get_string('completedcourses', 'report_programreport') . '</th>';
        $tablehead .= '<th>' . get_string('progavg', 'report_programreport') . '</th>';
        $tablehead .= '<th>' . get_string('progstatus', 'report_programreport') . '</th>';
        $tablehead .= '</tr></thead>';

        // Build all 3 summary footer rows once.
        $footerhtml = '<tr class="summary-row">';
        $footerhtml .= '<td class="td-student">' . get_string('courseaverages', 'report_programreport') . '</td>';
        $footerhtml .= '<td>-</td>';
        foreach ($stats as $st) {
            $footerhtml .= '<td>' . s($st->average_formatted) . '</td>';
        }
        $footerhtml .= '<td>-</td>';
        $footerhtml .= '<td>' . s($kpis['cohort_average_formatted'] ?? '-') . '</td>';
        $footerhtml .= '<td>-</td>';
        $footerhtml .= '</tr>';

        $footerhtml .= '<tr class="summary-row">';
        $footerhtml .= '<td class="td-student">' . get_string('passrate', 'report_programreport') . '</td>';
        $footerhtml .= '<td>-</td>';
        foreach ($stats as $st) {
            $footerhtml .= '<td>' . s($st->pass_rate_formatted) . '</td>';
        }
        $footerhtml .= '<td>-</td><td>-</td><td>-</td>';
        $footerhtml .= '</tr>';

        $footerhtml .= '<tr class="summary-row">';
        $footerhtml .= '<td class="td-student">' . get_string('completedcount', 'report_programreport') . '</td>';
        $footerhtml .= '<td>-</td>';
        foreach ($stats as $st) {
            $footerhtml .= '<td>' . (int)$st->completed_count . '</td>';
        }
        $footerhtml .= '<td>-</td><td>-</td><td>-</td>';
        $footerhtml .= '</tr>';

        // Chunk student rows in batches of 30 to bound TCPDF memory usage.
        $chunks = !empty($rows) ? array_chunk($rows, 30) : [[]];
        $lastchunkidx = count($chunks) - 1;

        foreach ($chunks as $idx => $chunk) {
            $chunkhtml = $style . '<table class="matrix" cellpadding="3" cellspacing="0">' . $tablehead . '<tbody>';
            foreach ($chunk as $r) {
                $chunkhtml .= '<tr>';
                $chunkhtml .= '<td class="td-student">' . s($r->fullname) . '</td>';
                $chunkhtml .= '<td>' . s($r->idnumber ?: '-') . '</td>';
                foreach ($r->courses as $c) {
                    $cls = 'badge-' . $c->status;
                    $chunkhtml .= '<td class="' . $cls . '">' . s($c->percentage_formatted) . '</td>';
                }
                $chunkhtml .= '<td>' . s($r->completed_ratio) . '</td>';
                $chunkhtml .= '<td><strong>' . s($r->prog_avg_formatted) . '</strong></td>';
                $chunkhtml .= '<td>' . s($r->prog_status_label) . '</td>';
                $chunkhtml .= '</tr>';
            }
            if ($idx === $lastchunkidx) {
                $chunkhtml .= $footerhtml;
            }
            $chunkhtml .= '</tbody></table>';
            $pdf->writeHTML($chunkhtml);
        }

        while (ob_get_level()) {
            ob_end_clean();
        }
        $pdf->Output($filename, 'D');
        exit;
    }

    /**
     * Resolve the first matching stored raster logo file for exports/web lookup.
     *
     * @return array{component: string, filearea: string, file: \stored_file}|null
     */
    private static function find_stored_logo(): ?array {
        $fs = get_file_storage();
        $syscontext = \context_system::instance();
        $inherit = (bool)get_config('report_programreport', 'inherit_studentgrades_branding');

        $candidates = $inherit
            ? [
                ['report_studentgrades', 'report_logo'],
                ['report_programreport', 'report_logo'],
                ['core_admin', 'logo'],
                ['core_admin', 'logocompact'],
            ]
            : [
                ['report_programreport', 'report_logo'],
                ['report_studentgrades', 'report_logo'],
                ['core_admin', 'logo'],
                ['core_admin', 'logocompact'],
            ];

        foreach ($candidates as [$component, $area]) {
            $files = $fs->get_area_files($syscontext->id, $component, $area, 0, 'timemodified DESC', false);
            if (!empty($files)) {
                $file = reset($files);
                if ($file && !$file->is_directory()) {
                    return ['component' => $component, 'filearea' => $area, 'file' => $file];
                }
            }
        }

        return null;
    }

    /**
     * Retrieve cacheable pluginfile or core theme logo URL for web rendering.
     *
     * @param int $maxheight
     * @return string|null
     */
    public static function get_report_logo_url(int $maxheight = 50): ?string {
        global $OUTPUT;

        try {
            $fs = get_file_storage();
            $syscontext = \context_system::instance();
            $inherit = (bool)get_config('report_programreport', 'inherit_studentgrades_branding');

            if ($inherit) {
                $files = $fs->get_area_files(
                    $syscontext->id,
                    'report_studentgrades',
                    'report_logo',
                    0,
                    'timemodified DESC',
                    false
                );
                if (!empty($files)) {
                    $file = reset($files);
                    if ($file && !$file->is_directory()) {
                        $mime = $file->get_mimetype();
                        if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                            return 'data:' . $mime . ';base64,' . base64_encode($file->get_content());
                        }
                    }
                }
            }

            $files = $fs->get_area_files($syscontext->id, 'report_programreport', 'report_logo', 0, 'timemodified DESC', false);
            if (!empty($files)) {
                $file = reset($files);
                if ($file && !$file->is_directory()) {
                    return moodle_url::make_pluginfile_url(
                        $syscontext->id,
                        'report_programreport',
                        'report_logo',
                        0,
                        '/',
                        $file->get_filename()
                    )->out(false);
                }
            }

            $corelogo = $OUTPUT->get_logo_url(null, $maxheight) ?: $OUTPUT->get_compact_logo_url(null, $maxheight);
            if ($corelogo) {
                return $corelogo->out(false);
            }
        } catch (\Throwable $e) {
            debugging('report_programreport: Failed to resolve report logo URL: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }

        return null;
    }

    /**
     * Retrieve base64-encoded raster logo image HTML strictly for PDF exports.
     *
     * @param int $maxwidth
     * @param int $maxheight
     * @return string
     */
    public static function get_report_logo_html(int $maxwidth = 160, int $maxheight = 48): string {
        global $SITE;

        try {
            $found = self::find_stored_logo();
            if ($found !== null) {
                $targetfile = $found['file'];
                $mimetype = $targetfile->get_mimetype();
                // Restrict TCPDF embedded images to raster formats compatible with writeHTML.
                if (!in_array($mimetype, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                    return '';
                }

                $content = $targetfile->get_content();
                $b64 = 'data:' . $mimetype . ';base64,' . base64_encode($content);

                $width = $maxwidth;
                $height = $maxheight;

                $size = @getimagesizefromstring($content);
                if ($size && !empty($size[0]) && !empty($size[1])) {
                    $origw = $size[0];
                    $origh = $size[1];
                    $ratio = min($maxwidth / $origw, $maxheight / $origh, 1.0);
                    $width = (int)round($origw * $ratio);
                    $height = (int)round($origh * $ratio);
                }

                return '<div style="margin-bottom: 5px;"><img src="' . $b64 .
                    '" width="' . $width . '" height="' . $height .
                    '" alt="' . s($SITE->fullname) . '"></div>';
            }
        } catch (\Throwable $e) {
            debugging('report_programreport: Failed to load report logo for PDF: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }

        return '';
    }
}
