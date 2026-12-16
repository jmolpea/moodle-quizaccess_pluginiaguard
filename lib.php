<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Callbacks of Pluginia Exam Guard.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\local\access;
use quizaccess_pluginiaguard\local\config;

/**
 * Serves the pictures of a protected session to the users who can see the report of its quiz.
 *
 * @param stdClass|null $course The course
 * @param stdClass|cm_info|null $cm The course module
 * @param context $context The context of the file
 * @param string $filearea The file area
 * @param array $args The rest of the path: picture id and file name
 * @param bool $forcedownload Whether the file must be downloaded
 * @param array $options Options for sending the file
 * @return bool False when the file cannot be served
 */
function quizaccess_pluginiaguard_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    if ($context->contextlevel != CONTEXT_MODULE || $filearea !== config::FILEAREA) {
        return false;
    }
    [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid, 'quiz');
    require_login($course, false, $cm);
    require_capability('quizaccess/pluginiaguard:viewreport', $context);

    $shotid = (int) array_shift($args);
    $shot = $DB->get_record(config::TABLE_SHOTS, ['id' => $shotid]);
    if (!$shot) {
        return false;
    }
    $session = $DB->get_record(config::TABLE_SESSIONS, ['id' => $shot->sessionid, 'contextid' => $context->id]);
    if (!$session || !access::can_view_user($cm, $context, (int) $session->userid)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, config::COMPONENT, config::FILEAREA, $shotid, '/', 'shot.jpg');
    if (!$file || $file->is_directory()) {
        return false;
    }
    // The pictures are personal data: the browser must not keep them in a shared cache.
    $options['cacheability'] = 'private';
    send_stored_file($file, 0, 0, false, $options);
}
