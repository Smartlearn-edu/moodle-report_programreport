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
 * Curriculum source contract for report_programreport.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_programreport\source;

use stdClass;

/**
 * Interface defining pluggable curriculum sources (programs, categories, etc.).
 */
interface curriculum_source {
    /**
     * Get the composite key prefix handled by this source (e.g. 'programs', 'muprog', 'cat').
     *
     * @return string
     */
    public function get_type(): string;

    /**
     * Check whether this curriculum source is enabled and available on the site.
     *
     * @return bool
     */
    public function is_available(): bool;

    /**
     * List all accessible curriculum items keyed by composite key.
     *
     * @param int $viewerid Viewer user ID (defaults to active user).
     * @return array<string, stdClass>
     */
    public function get_accessible_items(int $viewerid = 0): array;

    /**
     * Get metadata for a single active item by composite key.
     *
     * @param string $key Composite item key.
     * @return stdClass|null
     */
    public function get_item_info(string $key): ?stdClass;

    /**
     * Get ordered integer course IDs belonging to the curriculum item.
     *
     * @param string $key Composite item key.
     * @return array<int>
     */
    public function get_course_ids(string $key): array;

    /**
     * Get distinct learner user IDs allocated or enrolled in the curriculum item.
     *
     * @param string $key Composite item key.
     * @param array $filters Optional source filters.
     * @return array<int>
     */
    public function get_user_ids(string $key, array $filters = []): array;

    /**
     * Reset any internal cached lookups (primarily for unit tests).
     *
     * @return void
     */
    public function reset_cache(): void;
}
