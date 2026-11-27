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
 * PHPUnit tests for program_helper.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\program_helper
 */

namespace report_programreport;

/**
 * Unit tests for program_helper sequence ordering and query efficiency.
 */
final class program_helper_test extends \advanced_testcase {
    /**
     * Ensure get_courses_in_sequence preserves order and avoids N+1 context queries.
     *
     * @return void
     */
    public function test_get_courses_in_sequence_preserves_order_without_n_plus_one(): void {
        global $DB;
        $this->resetAfterTest();
        program_helper::reset_caches();

        $c1 = $this->getDataGenerator()->create_course(['fullname' => 'Course One', 'shortname' => 'C1']);
        $c2 = $this->getDataGenerator()->create_course(['fullname' => 'Course Two', 'shortname' => 'C2']);
        $c3 = $this->getDataGenerator()->create_course(['fullname' => 'Course Three', 'shortname' => 'C3']);
        $c4 = $this->getDataGenerator()->create_course(['fullname' => 'Course Four', 'shortname' => 'C4']);

        // Prime system context and reset context caches so course contexts are loaded fresh.
        \context_system::instance();
        \context_helper::reset_caches();

        $beforequeries = $DB->perf_get_queries();
        $ordered = program_helper::get_courses_in_sequence([$c3->id, $c1->id, $c4->id, $c2->id]);
        $querydelta = $DB->perf_get_queries() - $beforequeries;

        $this->assertCount(4, $ordered);
        $this->assertSame((int)$c3->id, (int)$ordered[0]->id);
        $this->assertSame((int)$c1->id, (int)$ordered[1]->id);
        $this->assertSame((int)$c4->id, (int)$ordered[2]->id);
        $this->assertSame((int)$c2->id, (int)$ordered[3]->id);

        // Single JOIN query plus at most system context cache priming; never 1 query per course.
        $this->assertLessThanOrEqual(2, $querydelta);
    }

    /**
     * Verify get_program_info safely rejects invalid or nonexistent composite keys.
     *
     * @return void
     */
    public function test_get_program_info_rejects_invalid_keys(): void {
        $this->resetAfterTest();
        program_helper::reset_caches();

        $this->assertNull(program_helper::get_program_info(''));
        $this->assertNull(program_helper::get_program_info('malformed'));
        $this->assertNull(program_helper::get_program_info('programs_0'));
        $this->assertNull(program_helper::get_program_info('unknown_5'));
    }
}
