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
 * Reactions to what happens to the attempts of a quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard;

use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\event_logger;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Keeps the protected sessions in step with the attempts of the quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * An attempt (or a preview) started: the session that was waiting for it becomes its session.
     *
     * @param \core\event\base $event The event
     * @return void
     */
    public static function attempt_started(\core\event\base $event): void {
        $attempt = self::attempt_of($event);
        if ($attempt) {
            session_manager::bind_attempt((int) $attempt->quiz, (int) $attempt->userid, (int) $attempt->id);
        }
    }

    /**
     * An attempt was submitted: its answers are searched for the trap word and its session ends.
     *
     * @param \core\event\base $event The event
     * @return void
     */
    public static function attempt_submitted(\core\event\base $event): void {
        global $DB;
        $attempt = self::attempt_of($event);
        if (!$attempt) {
            return;
        }
        $sessions = $DB->get_records_select(
            config::TABLE_SESSIONS,
            'attemptid = :attemptid AND canary IS NOT NULL',
            ['attemptid' => $attempt->id]
        );
        if ($sessions) {
            self::search_canary($attempt, $sessions);
        }
        session_manager::end_for_attempt((int) $attempt->id, 'submitted');
    }

    /**
     * An attempt was abandoned by the quiz: its session ends.
     *
     * @param \core\event\base $event The event
     * @return void
     */
    public static function attempt_abandoned(\core\event\base $event): void {
        session_manager::end_for_attempt((int) $event->objectid, 'abandoned');
    }

    /**
     * An attempt was deleted: its sessions go with it, as its answers do.
     *
     * @param \core\event\base $event The event
     * @return void
     */
    public static function attempt_deleted(\core\event\base $event): void {
        session_manager::delete_where(['attemptid' => (int) $event->objectid]);
    }

    /**
     * The attempt that an event talks about.
     *
     * @param \core\event\base $event The event
     * @return \stdClass|null
     */
    protected static function attempt_of(\core\event\base $event): ?\stdClass {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid], 'id, quiz, userid, uniqueid');
        return $attempt ?: null;
    }

    /**
     * Stores a violation in each session whose trap word appears in an answer of the attempt.
     *
     * @param \stdClass $attempt Attempt record
     * @param \stdClass[] $sessions Sessions of the attempt that used the trap
     * @return void
     */
    protected static function search_canary(\stdClass $attempt, array $sessions): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/lib.php');

        $answers = '';
        $quba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        foreach ($quba->get_slots() as $slot) {
            // The summary of the response exists only once the question is graded, and from Moodle 5.0 the attempt
            // is graded after this event: the responses themselves are read too.
            $qa = $quba->get_question_attempt($slot);
            $parts = [(string) $qa->get_response_summary()];
            foreach ($qa->get_last_qt_data() as $value) {
                if (is_string($value)) {
                    $parts[] = $value;
                }
            }
            $answers .= ' ' . \core_text::strtolower(implode(' ', $parts));
        }
        foreach ($sessions as $session) {
            // The word hidden in the text of the questions, and the one drawn as a picture for those that read the screen.
            $words = ['text' => (string) $session->canary, 'image' => (string) ($session->canaryimage ?? '')];
            foreach ($words as $tag => $word) {
                if ($word === '' || \core_text::strpos($answers, \core_text::strtolower($word)) === false) {
                    continue;
                }
                event_logger::log_server($session, 'canary_hit', null, ['tag' => $tag]);
                $session->violations = (int) $session->violations + 1;
                $DB->set_field(config::TABLE_SESSIONS, 'violations', $session->violations, ['id' => $session->id]);
            }
        }
    }
}
