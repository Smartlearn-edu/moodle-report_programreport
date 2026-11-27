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
 * PHPUnit tests for GDPR Privacy API provider.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\privacy\provider
 */

namespace report_programreport;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use report_programreport\privacy\provider;

/**
 * Privacy API unit tests for report_programreport.
 */
final class privacy_provider_test extends provider_testcase {
    /**
     * Verify metadata declares report_programreport_lastprogram preference.
     *
     * @return void
     */
    public function test_get_metadata_declares_user_preference(): void {
        $collection = new collection('report_programreport');
        $collection = provider::get_metadata($collection);
        $items = $collection->get_collection();

        $this->assertCount(1, $items);
        $this->assertSame('report_programreport_lastprogram', $items[0]->get_name());
    }

    /**
     * Verify export_user_preferences exports stored lastprogram value for target user.
     *
     * @return void
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        set_user_preference('report_programreport_lastprogram', 'muprog_42', $user);

        provider::export_user_preferences((int)$user->id);

        $writer = writer::with_context(\context_system::instance());
        $this->assertTrue($writer->has_any_data());
        $prefs = $writer->get_user_preferences('report_programreport');
        $this->assertObjectHasProperty('report_programreport_lastprogram', $prefs);
        $this->assertSame('muprog_42', $prefs->report_programreport_lastprogram->value);
    }
}
