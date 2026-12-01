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
 * PHPUnit tests for search_programs external AJAX API.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\external\search_programs
 */

namespace report_programreport;

use report_programreport\external\search_programs;

/**
 * Unit tests for report_programreport\external\search_programs.
 */
final class search_programs_test extends \advanced_testcase {
    /**
     * Ensure capability checks reject users without report/programreport:view.
     *
     * @return void
     */
    public function test_search_programs_requires_view_capability(): void {
        $this->resetAfterTest();
        program_helper::reset_caches();

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(\required_capability_exception::class);
        search_programs::execute('Science', 50);
    }

    /**
     * Verify name/idnumber substring matching, result schema, and limit clamping.
     *
     * @return void
     */
    public function test_search_programs_filters_matches_and_respects_limit(): void {
        $this->resetAfterTest();
        program_helper::reset_caches();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        $cat1 = $gen->create_category(['name' => 'Computer Science', 'idnumber' => 'CS-100', 'visible' => 1]);
        $cat2 = $gen->create_category(['name' => 'Business Admin', 'idnumber' => 'BA-200', 'visible' => 1]);
        $cat3 = $gen->create_category(['name' => 'Applied Physics', 'idnumber' => 'PHY-300', 'visible' => 1]);

        $gen->create_course(['category' => $cat1->id, 'visible' => 1]);
        $gen->create_course(['category' => $cat2->id, 'visible' => 1]);
        $gen->create_course(['category' => $cat3->id, 'visible' => 1]);

        $bytitle = search_programs::execute('Computer', 50);
        $this->assertCount(1, $bytitle);
        $this->assertSame('cat_' . $cat1->id, $bytitle[0]['key']);
        $this->assertSame('category', $bytitle[0]['source']);
        $this->assertArrayHasKey('sourcelabel', $bytitle[0]);
        $this->assertSame('Computer Science', $bytitle[0]['fullname']);
        $this->assertSame('CS-100', $bytitle[0]['idnumber']);

        $byidnumber = search_programs::execute('ba-200', 50);
        $this->assertCount(1, $byidnumber);
        $this->assertSame('cat_' . $cat2->id, $byidnumber[0]['key']);

        $limited = search_programs::execute('', 2);
        $this->assertCount(2, $limited);
    }
}
