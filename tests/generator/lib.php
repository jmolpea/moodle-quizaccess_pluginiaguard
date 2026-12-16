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

use quizaccess_pluginiaguard\local\capture_store;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\event_logger;
use quizaccess_pluginiaguard\local\reviewer;
use quizaccess_pluginiaguard\local\scorer;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Test data generator of Pluginia Exam Guard.
 *
 * @package    quizaccess_pluginiaguard
 * @category   test
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_pluginiaguard_generator extends component_generator_base {
    /** @var int[] States that a feature file can name. */
    public const STATES = [
        'setup' => session_manager::SETUP,
        'ready' => session_manager::READY,
        'active' => session_manager::ACTIVE,
        'ended' => session_manager::ENDED,
        'abandoned' => session_manager::ABANDONED,
        'locked' => session_manager::LOCKED,
    ];

    /**
     * Creates a course with a protected quiz and a student enrolled in it.
     *
     * @param array $options Options of the plugin for the quiz, without prefix (camera => 1 and so on)
     * @return array [course, quiz, course module, context, student]
     */
    public function create_protected_quiz(array $options = []): array {
        $generator = $this->datagenerator;
        $course = $generator->create_course();
        $record = ['course' => $course->id, 'pluginiaguard_enabled' => 1];
        foreach ($options as $name => $value) {
            $record['pluginiaguard_' . $name] = $value;
        }
        $quiz = $generator->create_module('quiz', $record);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $student = $generator->create_and_enrol($course, 'student');
        return [$course, $quiz, $cm, \context_module::instance($cm->id), $student];
    }

    /**
     * Creates a protected session.
     *
     * @param array $record quizid and userid are needed; state can be a number or a word; token is the secret to use;
     *      events is a list of event types separated by commas
     * @return stdClass The session, with the secret in ->token
     */
    public function create_session(array $record): stdClass {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $record['quizid']], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course, false, MUST_EXIST);

        $state = $record['state'] ?? session_manager::ACTIVE;
        if (!is_numeric($state)) {
            $state = self::STATES[$state];
        }
        $now = time();
        $token = $record['token'] ?? bin2hex(random_bytes(24));

        $session = new stdClass();
        $session->quizid = $quiz->id;
        $session->contextid = \context_module::instance($cm->id)->id;
        $session->userid = $record['userid'];
        $session->attemptid = $record['attemptid'] ?? null;
        $session->tokenhash = session_manager::hash($token);
        $session->sidehash = isset($record['sidetoken']) ? session_manager::hash($record['sidetoken']) : null;
        $session->canary = $record['canary'] ?? null;
        $session->canaryimage = $record['canaryimage'] ?? null;
        $session->state = (int) $state;
        $session->preview = 0;
        $session->browser = $record['browser'] ?? 'Chrome test';
        $session->ip = '192.0.2.1';
        $session->timecreated = $record['timecreated'] ?? $now;
        $session->timestarted = $session->timecreated;
        $session->timelastbeat = $record['timelastbeat'] ?? $now;
        $session->timeended = in_array((int) $state, session_manager::OPEN_STATES, true) ? null : $now;
        $session->violations = (int) ($record['violations'] ?? 0);
        $session->id = $DB->insert_record(config::TABLE_SESSIONS, $session);

        // A feature file can list what happened in the session: events => focus_lost,paste.
        foreach (array_filter(array_map('trim', explode(',', $record['events'] ?? ''))) as $type) {
            $this->create_event($session, $type, event_logger::severity($type));
        }
        if (!in_array((int) $state, session_manager::OPEN_STATES, true)) {
            scorer::score($session);
        }
        $session->token = $token;
        return $session;
    }

    /**
     * Stores the review with AI of a session.
     *
     * @param stdClass $session The session
     * @param array $extra Fields that differ from a review that is waiting
     * @return stdClass The review
     */
    public function create_review(stdClass $session, array $extra = []): stdClass {
        global $DB;
        $review = (object) ($extra + [
            'sessionid' => $session->id,
            'status' => reviewer::PENDING,
            'lang' => 'en',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $review->id = $DB->insert_record(config::TABLE_REVIEWS, $review);
        return $review;
    }

    /**
     * Stores an event of a session.
     *
     * @param stdClass $session The session
     * @param string $type Type of event
     * @param int $severity Severity
     * @param array $extra Other fields: duration, payload, timecreated, questionid
     * @return stdClass The event
     */
    public function create_event(stdClass $session, string $type, int $severity, array $extra = []): stdClass {
        global $DB;
        $event = (object) ($extra + [
            'sessionid' => $session->id,
            'eventtype' => $type,
            'severity' => $severity,
            'timecreated' => time(),
            'questionid' => null,
            'duration' => null,
            'payload' => null,
        ]);
        $event->id = $DB->insert_record(config::TABLE_EVENTS, $event);
        return $event;
    }

    /**
     * Stores a picture of a session, with its file.
     *
     * @param stdClass $session The session
     * @param string $kind camera, screen, sidecam or identity
     * @param int|null $faces Faces counted
     * @param int|null $match Similarity
     * @return stdClass The picture
     */
    public function create_shot(stdClass $session, string $kind = 'camera', ?int $faces = null, ?int $match = null): stdClass {
        return capture_store::store($session, $kind, 'periodic', $this->jpeg(), $faces, $match);
    }

    /**
     * A small valid JPEG picture.
     *
     * @param int $width Width in pixels
     * @param int $height Height in pixels
     * @return string
     */
    public function jpeg(int $width = 64, int $height = 48): string {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocate($image, 40, 120, 200));
        ob_start();
        imagejpeg($image, null, 80);
        $data = (string) ob_get_clean();
        imagedestroy($image);
        return $data;
    }
}
