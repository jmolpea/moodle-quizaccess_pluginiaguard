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
 * Scheduled task that closes dead sessions and deletes old evidence.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\task;

use quizaccess_pluginiaguard\local\capture_store;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Closes the sessions whose browser stopped answering and deletes the pictures and the evidence older than their
 * retention periods.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcleanup', 'quizaccess_pluginiaguard');
    }

    /**
     * Runs the task.
     *
     * @return void
     */
    public function execute() {
        $closed = session_manager::close_stale();
        $pictures = capture_store::purge_pictures();
        $deleted = session_manager::purge_old();
        mtrace("Exam Guard: $closed sessions closed, $pictures old pictures deleted, $deleted old sessions deleted.");
    }
}
