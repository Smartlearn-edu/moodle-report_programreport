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
 * PHPUnit tests for matrix_builder scale safeguards, chunked fetching, and lazy hydration.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\matrix_builder
 */

namespace report_programreport;

/**
 * Unit tests covering chunked SQL batching and lazy page hydration in matrix_builder.
 */
final class matrix_scale_test extends \advanced_testcase {
    /**
     * Verify fetch_chunked_records deduplicates IDs and batches queries into bounded chunks.
     *
     * @return void
     */
    public function test_fetch_chunked_records_batches_without_losing_rows(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();

        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $course = $gen->create_course();
            $ids[] = (int)$course->id;
        }
        // Append duplicate and invalid values to ensure clean deduping.
        $input = array_merge($ids, [$ids[1], 0, -3]);

        $sql = "SELECT id, shortname FROM {course} WHERE id __CIDS__ ORDER BY id ASC";
        $records = matrix_builder::fetch_chunked_records($sql, $input, '__CIDS__', [], 2);

        $this->assertCount(5, $records);
        $fetchedids = array_map(fn($r) => (int)$r->id, $records);
        foreach ($ids as $expectedid) {
            $this->assertContains($expectedid, $fetchedids);
        }

        $this->assertSame([], matrix_builder::fetch_chunked_records($sql, [], '__CIDS__'));
    }

    /**
     * Verify lazy page hydration returns exact slices while keeping KPIs full-cohort.
     *
     * @return void
     */
    public function test_paged_lazy_hydration_and_full_cohort_kpis(): void {
        global $DB;
        $this->resetAfterTest();
        program_helper::reset_caches();

        $gen = $this->getDataGenerator();
        $cat = $gen->create_category(['name' => 'Scale Cohort']);
        $c1 = $gen->create_course(['category' => $cat->id, 'visible' => 1]);
        $c2 = $gen->create_course(['category' => $cat->id, 'visible' => 1]);

        $studentids = [];
        for ($i = 1; $i <= 27; $i++) {
            $user = $gen->create_user([
                'firstname' => 'Scale',
                'lastname' => sprintf('Student%02d', $i),
            ]);
            $gen->enrol_user($user->id, $c1->id, 'student');
            $gen->enrol_user($user->id, $c2->id, 'student');
            $studentids[] = (int)$user->id;
        }

        $page0builder = new matrix_builder('cat_' . $cat->id, 0, 25);
        $page1builder = new matrix_builder('cat_' . $cat->id, 1, 25);

        $before = $DB->perf_get_queries();
        $page0rows = $page0builder->get_paged_student_rows();
        $querydelta = $DB->perf_get_queries() - $before;

        $page1rows = $page1builder->get_paged_student_rows();
        $kpis = $page0builder->get_kpi_metrics();
        $allfiltered = $page0builder->get_filtered_student_rows();

        $this->assertCount(25, $page0rows);
        $this->assertCount(2, $page1rows);
        $this->assertCount(27, $allfiltered);
        $this->assertSame(27, $kpis['total_students']);
        $this->assertSame(2, $kpis['total_courses']);

        // Confirm hydrated rows expose valid student_url pointing to studentgrades or grade/report/overview.
        $this->assertObjectHasProperty('student_url', $page0rows[0]);
        $this->assertNotEmpty($page0rows[0]->student_url);
        $hasstudentgrades = \core_component::get_component_directory('report_studentgrades') !== null;
        if ($hasstudentgrades) {
            $this->assertStringContainsString('/report/studentgrades/index.php', $page0rows[0]->student_url);
        } else {
            $this->assertStringContainsString('/grade/report/overview/index.php', $page0rows[0]->student_url);
        }

        // Batch loading for 27 students + 2 courses must not issue per-student queries.
        $this->assertLessThan(25, $querydelta);
    }
}
