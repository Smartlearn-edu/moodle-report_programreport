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
 * PHPUnit tests for server-side matrix sorting, cohort filtering, and group filtering.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\matrix_builder
 * @covers      \report_programreport\program_helper
 */

namespace report_programreport;

/**
 * Unit tests for sorting and cohort/group matrix filtering.
 */
final class sorting_cohort_test extends \advanced_testcase {
    /**
     * Verify sort_rows orders numeric and text fields while keeping null grades last.
     *
     * @return void
     */
    public function test_sort_rows_places_nulls_last_and_clamps_constructor(): void {
        $courseid = 42;
        $rows = [
            (object)[
                'userid' => 1,
                'fullname' => 'Zaid Ahmad',
                'idnumber' => 'ID-2',
                'completed_count' => 1,
                'prog_avg' => null,
                'courses' => [$courseid => (object)['courseid' => $courseid, 'percentage' => null]],
            ],
            (object)[
                'userid' => 2,
                'fullname' => 'Amal Noor',
                'idnumber' => 'ID-10',
                'completed_count' => 3,
                'prog_avg' => 75.0,
                'courses' => [$courseid => (object)['courseid' => $courseid, 'percentage' => 88.0]],
            ],
            (object)[
                'userid' => 3,
                'fullname' => 'Bilal Rami',
                'idnumber' => 'ID-1',
                'completed_count' => 2,
                'prog_avg' => 92.5,
                'courses' => [$courseid => (object)['courseid' => $courseid, 'percentage' => 62.0]],
            ],
        ];

        // Program avg ascending: 75.0, 92.5, null (null stays last).
        $avgasc = matrix_builder::sort_rows($rows, 'avg', 'asc');
        $this->assertSame([2, 3, 1], array_map(fn($r) => $r->userid, $avgasc));

        // Program avg descending: 92.5, 75.0, null (null still stays last).
        $avgdesc = matrix_builder::sort_rows($rows, 'avg', 'desc');
        $this->assertSame([3, 2, 1], array_map(fn($r) => $r->userid, $avgdesc));

        // Course percentage descending: 88.0, 62.0, null (null stays last).
        $courseordered = matrix_builder::sort_rows($rows, 'course_' . $courseid, 'desc');
        $this->assertSame([2, 3, 1], array_map(fn($r) => $r->userid, $courseordered));

        // Completed count descending: 3, 2, 1.
        $compdesc = matrix_builder::sort_rows($rows, 'completed', 'desc');
        $this->assertSame([2, 3, 1], array_map(fn($r) => $r->userid, $compdesc));

        // Natural ID number ascending: ID-1, ID-2, ID-10.
        $idasc = matrix_builder::sort_rows($rows, 'idnumber', 'asc');
        $this->assertSame([3, 1, 2], array_map(fn($r) => $r->userid, $idasc));

        // Invalid sort/dir fallback in constructor.
        $builder = new matrix_builder('', 0, 50, '', 'all', 0, '', 'invalid;sql', 'sideways');
        $this->assertSame('name', $builder->get_sort());
        $this->assertSame('asc', $builder->get_dir());
    }

    /**
     * Verify visible cohort discovery, course group discovery, and intersecting filters.
     *
     * @return void
     */
    public function test_cohort_and_group_filtering_and_intersection(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');

        $this->resetAfterTest();
        program_helper::reset_caches();

        $gen = $this->getDataGenerator();
        $cat = $gen->create_category(['name' => 'Cohort Filter Scope']);
        $c1 = $gen->create_course(['category' => $cat->id, 'visible' => 1]);
        $c2 = $gen->create_course(['category' => $cat->id, 'visible' => 1]);

        $u1 = $gen->create_user(['firstname' => 'User', 'lastname' => 'Alpha']);
        $u2 = $gen->create_user(['firstname' => 'User', 'lastname' => 'Beta']);
        $u3 = $gen->create_user(['firstname' => 'User', 'lastname' => 'Gamma']);

        $gen->enrol_user($u1->id, $c1->id, 'student');
        $gen->enrol_user($u2->id, $c1->id, 'student');
        $gen->enrol_user($u3->id, $c1->id, 'student');

        $visiblecohort = $gen->create_cohort(['name' => 'Fall 2026', 'visible' => 1]);
        $hiddencohort = $gen->create_cohort(['name' => 'Secret Cohort', 'visible' => 0]);
        cohort_add_member($visiblecohort->id, $u1->id);
        cohort_add_member($visiblecohort->id, $u2->id);
        cohort_add_member($hiddencohort->id, $u3->id);

        $groupa = $gen->create_group(['courseid' => $c1->id, 'name' => 'Section A']);
        $groupb = $gen->create_group(['courseid' => $c2->id, 'name' => 'Section B']);
        groups_add_member($groupa->id, $u2->id);
        groups_add_member($groupa->id, $u3->id);
        groups_add_member($groupb->id, $u1->id);

        $key = 'cat_' . $cat->id;
        $cohorts = program_helper::get_available_cohorts($key);
        $this->assertArrayHasKey((int)$visiblecohort->id, $cohorts);
        $this->assertArrayNotHasKey((int)$hiddencohort->id, $cohorts);

        $groups = program_helper::get_available_groups($key);
        $this->assertContains('Section A', $groups);
        $this->assertContains('Section B', $groups);

        // Cohort only: u1 and u2.
        $cohortbuilder = new matrix_builder($key, 0, 50, '', 'all', (int)$visiblecohort->id, '');
        $cohortrows = $cohortbuilder->get_filtered_student_rows();
        $this->assertCount(2, $cohortrows);

        // Cohort + Group intersection: only u2 is in Fall 2026 AND Section A.
        $bothbuilder = new matrix_builder($key, 0, 50, '', 'all', (int)$visiblecohort->id, 'Section A');
        $bothrows = $bothbuilder->get_filtered_student_rows();
        $this->assertCount(1, $bothrows);
        $this->assertSame((int)$u2->id, (int)$bothrows[0]->userid);
    }
}
