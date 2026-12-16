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

use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\reviewer;

/**
 * Once a day, puts in the queue the sessions of the quizzes that ask for an automatic review with AI.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_review extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskaireview', 'quizaccess_pluginiaguard');
    }

    /**
     * Runs the task.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        if (!config::ai_ready()) {
            return;
        }
        $queued = reviewer::queue_daily();
        $waiting = $DB->count_records(config::TABLE_REVIEWS, ['status' => reviewer::PENDING]);
        mtrace("Exam Guard: $queued sessions queued for review with AI, $waiting waiting.");
        if ($waiting > 0) {
            process_reviews::schedule();
        }
    }
}
