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
 * Privacy Subsystem for report_programreport.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\user_preference_provider;
use core_privacy\local\request\writer;

/**
 * Privacy provider implementation for report_programreport.
 *
 * Declares and exports the user preference storing the last selected program.
 */
class provider implements metadata_provider, user_preference_provider {
    /**
     * Describe personal data stored by report_programreport.
     *
     * @param collection $collection The metadata collection to populate.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_user_preference(
            'report_programreport_lastprogram',
            'privacy:metadata:preference:lastprogram'
        );

        return $collection;
    }

    /**
     * Export user preferences stored by report_programreport.
     *
     * @param int $userid The user ID to export preferences for.
     * @return void
     */
    public static function export_user_preferences(int $userid): void {
        $lastprogram = get_user_preferences('report_programreport_lastprogram', null, $userid);
        if ($lastprogram !== null) {
            writer::export_user_preference(
                'report_programreport',
                'report_programreport_lastprogram',
                $lastprogram,
                get_string('privacy:metadata:preference:lastprogram', 'report_programreport')
            );
        }
    }
}
