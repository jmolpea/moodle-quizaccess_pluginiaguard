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

namespace quizaccess_pluginiaguard\task;

use quizaccess_pluginiaguard\local\reviewer;

/**
 * Reviews with AI the sessions that wait in the queue. When time runs out, the rest is left for another run.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_reviews extends \core\task\adhoc_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskprocessreviews', 'quizaccess_pluginiaguard');
    }

    /**
     * Asks for a run of this task, unless one is already waiting.
     *
     * @return void
     */
    public static function schedule(): void {
        \core\task\manager::queue_adhoc_task(new self(), true);
    }

    /**
     * Runs the task.
     *
     * @return void
     */
    public function execute() {
        $started = time();
        $result = reviewer::process();
        mtrace("Exam Guard: {$result['done']} sessions reviewed with AI, {$result['failed']} failed, " .
            "{$result['left']} left.");
        // Time ran out with work left and the service answering: go on in another run.
        $progress = $result['done'] + $result['failed'] > 0;
        if ($result['left'] > 0 && $progress && time() - $started >= reviewer::RUN_SECONDS) {
            self::schedule();
        }
    }
}
