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
 * External AJAX API for searching accessible programs and course categories.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use report_programreport\program_helper;

/**
 * External service class for searching accessible programs and categories.
 */
class search_programs extends external_api {
    /**
     * Define input parameters for search_programs.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'query' => new external_value(PARAM_TEXT, 'Search query string', VALUE_DEFAULT, ''),
            'limit' => new external_value(PARAM_INT, 'Maximum number of results to return', VALUE_DEFAULT, 50),
        ]);
    }

    /**
     * Search accessible curriculum items matching query.
     *
     * @param string $query Search substring.
     * @param int $limit Max items (1..100).
     * @return array<int, array<string, mixed>>
     */
    public static function execute(string $query = '', int $limit = 50): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'query' => $query,
            'limit' => $limit,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('report/programreport:view', $context);

        $boundedlimit = max(1, min(100, (int)$params['limit']));
        $items = program_helper::search_accessible_programs($params['query'], 0, $boundedlimit);

        $results = [];
        foreach ($items as $item) {
            $results[] = [
                'key' => (string)$item->key,
                'source' => (string)$item->source,
                'sourcelabel' => (string)($item->sourcelabel ?? ''),
                'fullname' => (string)$item->fullname,
                'idnumber' => (string)($item->idnumber ?? ''),
            ];
        }

        return $results;
    }

    /**
     * Define return value structure for search_programs.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Composite curriculum key'),
                'source' => new external_value(PARAM_ALPHANUMEXT, 'Source identifier'),
                'sourcelabel' => new external_value(PARAM_TEXT, 'Localized source label'),
                'fullname' => new external_value(PARAM_TEXT, 'Formatted curriculum name'),
                'idnumber' => new external_value(PARAM_TEXT, 'Curriculum ID number'),
            ])
        );
    }
}
