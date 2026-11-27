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
 * PHPUnit tests for matrix_builder calculations, branding, and parameter clamping.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\matrix_builder
 */

namespace report_programreport;

/**
 * Unit tests for matrix_builder.
 */
final class matrix_builder_test extends \advanced_testcase {
    /**
     * Verify perpage parameter rejects arbitrary or negative values.
     *
     * @return void
     */
    public function test_perpage_whitelist_clamping(): void {
        $this->resetAfterTest();

        $builderneg = new matrix_builder('', 0, -5);
        $rc = new \ReflectionProperty(matrix_builder::class, 'perpage');
        $rc->setAccessible(true);
        $this->assertSame(50, $rc->getValue($builderneg));

        $builderodd = new matrix_builder('', 0, 999);
        $this->assertSame(50, $rc->getValue($builderodd));

        $builderall = new matrix_builder('', 0, 0);
        $this->assertSame(0, $rc->getValue($builderall));

        $builder100 = new matrix_builder('', 0, 100);
        $this->assertSame(100, $rc->getValue($builder100));
    }

    /**
     * Verify contrast calculation selects legible foreground colors.
     *
     * @return void
     */
    public function test_contrast_text_color(): void {
        $this->assertSame('#111827', matrix_builder::get_contrast_text_color('#ffc107'));
        $this->assertSame('#ffffff', matrix_builder::get_contrast_text_color('#0f766e'));
        $this->assertSame('#ffffff', matrix_builder::get_contrast_text_color('#28a745'));
        $this->assertSame('#ffffff', matrix_builder::get_contrast_text_color('#dc3545'));
    }

    /**
     * Verify color settings sanitize invalid hex codes and inherit when configured.
     *
     * @return void
     */
    public function test_color_settings_sanitization_and_inheritance(): void {
        $this->resetAfterTest();

        set_config('header_primary_color', 'not-a-color', 'report_programreport');
        set_config('grade_good_color', '#123456', 'report_programreport');
        $colors = matrix_builder::get_color_settings();
        $this->assertSame('#6f42c1', $colors['header_primary']);
        $this->assertSame('#123456', $colors['grade_good']);

        set_config('inherit_studentgrades_branding', 1, 'report_programreport');
        set_config('header_primary_color', '#abcdef', 'report_studentgrades');
        $inherited = matrix_builder::get_color_settings();
        $this->assertSame('#abcdef', $inherited['header_primary']);
    }

    /**
     * Verify pass rate never counts failed cells (>= 50%) as passed and KPIs stay full-cohort.
     *
     * @return void
     */
    public function test_pass_rate_consistency_and_full_cohort_kpis(): void {
        $this->resetAfterTest();

        $courses = [
            (object)['id' => 101, 'fullname' => 'Course A'],
        ];

        $failedrow = (object)[
            'userid' => 1,
            'prog_avg' => 60.0,
            'prog_status' => 'inprogress',
            'courses' => [
                (object)[
                    'courseid' => 101,
                    'status' => 'failed',
                    'percentage' => 60.0,
                    'is_enrolled' => true,
                    'is_completed' => false,
                    'has_grade' => true,
                ],
            ],
        ];

        $completedrow = (object)[
            'userid' => 2,
            'prog_avg' => 90.0,
            'prog_status' => 'completed',
            'courses' => [
                (object)[
                    'courseid' => 101,
                    'status' => 'completed',
                    'percentage' => 90.0,
                    'is_enrolled' => true,
                    'is_completed' => true,
                    'has_grade' => true,
                ],
            ],
        ];

        // Filtered to only completed row, while allrows holds both students.
        $summary = matrix_builder::calculate_aggregates_from_rows(
            [$failedrow, $completedrow],
            [$completedrow],
            $courses,
            true
        );

        // Full-cohort KPIs remain 2 students and 50.0% completion rate despite active filter.
        $this->assertSame(2, $summary['kpis']['total_students']);
        $this->assertSame(1, $summary['kpis']['filtered_students']);
        $this->assertSame('50.0%', $summary['kpis']['completion_rate_formatted']);
        $this->assertSame('75.0%', $summary['kpis']['cohort_average_formatted']);

        // Unfiltered pass rate across both rows: 60% failed student MUST NOT count as passed.
        $unfiltered = matrix_builder::calculate_aggregates_from_rows(
            [$failedrow, $completedrow],
            [$failedrow, $completedrow],
            $courses,
            false
        );
        $this->assertSame('50.0%', $unfiltered['coursestats'][0]->pass_rate_formatted);
        $this->assertSame(1, $unfiltered['coursestats'][0]->passed_count);
    }
}
