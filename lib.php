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
 * Library callbacks for report_programreport.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Serves the report logo file from stored files.
 *
 * @param stdClass $course Course settings object.
 * @param stdClass $cm Course module object.
 * @param context $context Context object.
 * @param string $filearea File area.
 * @param array $args Extra arguments.
 * @param bool $forcedownload Whether or not to force download.
 * @param array $options Additional options affecting file serving.
 * @return bool False if file not found or unauthorized, otherwise sends the file.
 */
function report_programreport_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    require_login();

    if ($context->contextlevel != CONTEXT_SYSTEM) {
        return false;
    }

    if (!has_capability('report/programreport:view', $context)) {
        return false;
    }

    if ($filearea !== 'report_logo') {
        return false;
    }

    $itemid = (int)array_shift($args);
    if ($itemid !== 0) {
        return false;
    }

    $filename = array_pop($args);
    if (empty($filename)) {
        return false;
    }

    $filepath = '/' . ($args ? implode('/', $args) . '/' : '');

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'report_programreport', $filearea, $itemid, $filepath, $filename);

    if (!$file || $file->is_directory()) {
        return false;
    }

    send_stored_file($file, 86400, 0, $forcedownload, $options);
}
