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
 * PHPUnit tests for Moodle Course Category curriculum source adapter.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\source\category_source
 */

namespace report_programreport;

use report_programreport\source\category_source;

/**
 * Unit tests for report_programreport\source\category_source.
 */
final class category_source_test extends \advanced_testcase {
    /**
     * Verify category discovery, breadcrumb names, subcategory toggles, and course limits.
     *
     * @return void
     */
    public function test_category_discovery_subcategories_and_course_cap(): void {
        $this->resetAfterTest();
        program_helper::reset_caches();

        $gen = $this->getDataGenerator();
        $faculty = $gen->create_category(['name' => 'Faculty of Science', 'idnumber' => 'SCI', 'visible' => 1]);
        $cs = $gen->create_category([
            'name' => 'Computer Science',
            'idnumber' => 'CS',
            'parent' => $faculty->id,
            'visible' => 1,
        ]);
        $hiddencat = $gen->create_category([
            'name' => 'Hidden Dept',
            'parent' => $faculty->id,
            'visible' => 0,
        ]);
        $emptycat = $gen->create_category(['name' => 'Empty Dept', 'visible' => 1]);

        $c1 = $gen->create_course(['category' => $faculty->id, 'visible' => 1]);
        $c2 = $gen->create_course(['category' => $cs->id, 'visible' => 1]);
        $c3hidden = $gen->create_course(['category' => $cs->id, 'visible' => 0]);
        $c4incathidden = $gen->create_course(['category' => $hiddencat->id, 'visible' => 1]);

        $source = new category_source();
        $this->assertTrue($source->is_available());

        // Disable category mode and confirm empty output.
        set_config('enable_categories', 0, 'report_programreport');
        $this->assertFalse($source->is_available());
        $this->assertSame([], $source->get_accessible_items());
        $this->assertSame([], $source->get_course_ids('cat_' . $faculty->id));

        // Re-enable with subcategories included.
        set_config('enable_categories', 1, 'report_programreport');
        set_config('include_subcategories', 1, 'report_programreport');
        set_config('max_category_courses', 30, 'report_programreport');

        $items = $source->get_accessible_items();
        $this->assertArrayHasKey('cat_' . $faculty->id, $items);
        $this->assertArrayHasKey('cat_' . $cs->id, $items);
        $this->assertArrayNotHasKey('cat_' . $hiddencat->id, $items);
        $this->assertArrayNotHasKey('cat_' . $emptycat->id, $items);
        $this->assertSame('Faculty of Science / Computer Science', $items['cat_' . $cs->id]->fullname);

        $facultycourses = $source->get_course_ids('cat_' . $faculty->id);
        $this->assertContains((int)$c1->id, $facultycourses);
        $this->assertContains((int)$c2->id, $facultycourses);
        $this->assertNotContains((int)$c3hidden->id, $facultycourses);
        $this->assertNotContains((int)$c4incathidden->id, $facultycourses);

        // Disable subcategories: only direct course should remain for parent category.
        set_config('include_subcategories', 0, 'report_programreport');
        $directcourses = $source->get_course_ids('cat_' . $faculty->id);
        $this->assertSame([(int)$c1->id], $directcourses);

        // Course cap applies when > 0.
        set_config('include_subcategories', 1, 'report_programreport');
        set_config('max_category_courses', 1, 'report_programreport');
        $cappedcourses = $source->get_course_ids('cat_' . $faculty->id);
        $this->assertCount(1, $cappedcourses);

        // Reject malformed keys cleanly.
        $this->assertNull($source->get_item_info('programs_1'));
        $this->assertSame([], $source->get_course_ids('cat_0'));
    }

    /**
     * Verify learner lookup filters enrolled users by gradebook learner roles.
     *
     * @return void
     */
    public function test_learner_filtering_respects_gradebookroles(): void {
        $this->resetAfterTest();
        program_helper::reset_caches();

        $gen = $this->getDataGenerator();
        $cat = $gen->create_category(['name' => 'Engineering', 'visible' => 1]);
        $course = $gen->create_course(['category' => $cat->id, 'visible' => 1]);

        $student = $gen->create_user(['firstname' => 'Learner', 'lastname' => 'One']);
        $teacher = $gen->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);

        $gen->enrol_user($student->id, $course->id, 'student');
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');

        $source = new category_source();
        $userids = $source->get_user_ids('cat_' . $cat->id);

        $this->assertContains((int)$student->id, $userids);
        $this->assertNotContains((int)$teacher->id, $userids);
    }
}
