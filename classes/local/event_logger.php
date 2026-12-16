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
 * Stores what happens during a protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

/**
 * Validates and stores the events of a session.
 *
 * Nothing sent by the browser is trusted: the type has to be in a closed list, the severity is decided here,
 * the time is kept inside the life of the session and the extra data is reduced to a few known numbers.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event_logger {
    /** @var int Something normal, kept for the timeline. */
    public const INFO = 0;

    /** @var int Something worth a look. */
    public const WARNING = 1;

    /** @var int Something that breaks the rules of the exam. */
    public const VIOLATION = 2;

    /** @var int[] Events that the browser can report, with the severity given to each. */
    public const CLIENT_TYPES = [
        'camera_ok' => self::INFO,
        'camera_stopped' => self::VIOLATION,
        'contextmenu' => self::WARNING,
        'copy' => self::WARNING,
        'cut' => self::WARNING,
        'devtools' => self::WARNING,
        'env_software' => self::INFO,
        'env_virtual' => self::WARNING,
        'extension' => self::WARNING,
        'face_mismatch' => self::WARNING,
        'face_missing' => self::WARNING,
        'face_multiple' => self::WARNING,
        'face_ok' => self::INFO,
        'focus_back' => self::INFO,
        'focus_lost' => self::VIOLATION,
        'fullscreen_enter' => self::INFO,
        'fullscreen_exit' => self::VIOLATION,
        'gaze_away' => self::WARNING,
        'mic_ok' => self::INFO,
        'mic_stopped' => self::VIOLATION,
        'navigation_away' => self::WARNING,
        'objects_off' => self::INFO,
        'offline' => self::WARNING,
        'online' => self::INFO,
        'page_summary' => self::INFO,
        'page_view' => self::INFO,
        'paste' => self::WARNING,
        'person_extra' => self::WARNING,
        'phone_seen' => self::WARNING,
        'print' => self::WARNING,
        'screen_extended' => self::VIOLATION,
        'screen_ok' => self::INFO,
        'screen_single' => self::INFO,
        'screen_stopped' => self::VIOLATION,
        'sidecam_lost' => self::WARNING,
        'sidecam_ok' => self::INFO,
        'silent_change' => self::WARNING,
        'synthetic_input' => self::WARNING,
        'voice' => self::WARNING,
        'webdriver' => self::VIOLATION,
    ];

    /** @var int[] Events that only the server writes. */
    public const SERVER_TYPES = [
        'canary_hit' => self::VIOLATION,
        'heartbeat_gap' => self::VIOLATION,
        'locked' => self::VIOLATION,
        'session_restarted' => self::WARNING,
        'session_start' => self::INFO,
        'unlocked' => self::INFO,
    ];

    /** @var string[] Keys accepted in the extra data of an event. */
    public const PAYLOAD_KEYS = [
        'answered', 'clicks', 'count', 'faces', 'keys', 'len', 'level', 'match', 'mean', 'mouth', 'moves', 'ms', 'page',
        'pasted', 'questions', 'score', 'sd', 'silent', 'synthetic', 'tag',
    ];

    /** @var int Largest number of events accepted in one call. */
    public const MAX_BATCH = 60;

    /** @var int Largest number of events stored for one session. */
    public const MAX_EVENTS = 5000;

    /**
     * Stores the events reported by the browser of a session.
     *
     * @param \stdClass $session Session record; its count of violations is updated
     * @param array $events Events, each with type, time, question, duration and data
     * @param int|null $now Current time, for tests
     * @return int Number of violations among the events stored
     */
    public static function log_batch(\stdClass $session, array $events, ?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $events = array_slice($events, 0, self::MAX_BATCH);
        if (!$events) {
            return 0;
        }
        $room = self::MAX_EVENTS - $DB->count_records(config::TABLE_EVENTS, ['sessionid' => $session->id]);
        if ($room <= 0) {
            return 0;
        }

        $records = [];
        $violations = 0;
        foreach ($events as $event) {
            $type = (string) ($event['type'] ?? '');
            if (!array_key_exists($type, self::CLIENT_TYPES) || count($records) >= $room) {
                continue;
            }
            $time = (int) ($event['time'] ?? 0);
            if ($time < (int) $session->timecreated - 5 || $time > $now + 5) {
                $time = $now;
            }
            $duration = (int) ($event['duration'] ?? 0);
            $question = clean_param((string) ($event['question'] ?? ''), PARAM_ALPHANUMEXT);

            $record = new \stdClass();
            $record->sessionid = $session->id;
            $record->eventtype = $type;
            $record->severity = self::CLIENT_TYPES[$type];
            $record->timecreated = $time;
            $record->questionid = $question === '' ? null : \core_text::substr($question, 0, 40);
            $record->duration = $duration > 0 ? min($duration, DAYSECS * 1000) : null;
            $record->payload = self::clean_payload((string) ($event['data'] ?? ''));
            $records[] = $record;
            if ($record->severity === self::VIOLATION) {
                $violations++;
            }
        }
        if ($records) {
            $DB->insert_records(config::TABLE_EVENTS, $records);
        }
        if ($violations) {
            $session->violations = (int) $session->violations + $violations;
            $DB->set_field(config::TABLE_SESSIONS, 'violations', $session->violations, ['id' => $session->id]);
        }
        return $violations;
    }

    /**
     * Stores an event decided by the server.
     *
     * @param \stdClass $session Session record
     * @param string $type One of the keys of {@see self::SERVER_TYPES}
     * @param int|null $duration Milliseconds, when the event lasts
     * @param array $payload Extra data, already safe
     * @return void
     */
    public static function log_server(\stdClass $session, string $type, ?int $duration = null, array $payload = []): void {
        global $DB;
        if (!array_key_exists($type, self::SERVER_TYPES)) {
            throw new \coding_exception('Unknown server event type: ' . $type);
        }
        $record = new \stdClass();
        $record->sessionid = $session->id;
        $record->eventtype = $type;
        $record->severity = self::SERVER_TYPES[$type];
        $record->timecreated = time();
        $record->questionid = null;
        $record->duration = $duration;
        $record->payload = $payload ? json_encode($payload) : null;
        $DB->insert_record(config::TABLE_EVENTS, $record);
    }

    /**
     * Reduces the extra data of an event to the known keys, with whole numbers or short plain words as values.
     *
     * @param string $json JSON object sent by the browser
     * @return string|null JSON to store, or null when nothing is left
     */
    public static function clean_payload(string $json): ?string {
        if ($json === '' || strlen($json) > 800) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        $clean = [];
        foreach (self::PAYLOAD_KEYS as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if (is_int($value) || is_float($value) || is_bool($value)) {
                $clean[$key] = (int) round((float) $value);
            } else if (is_string($value)) {
                $word = \core_text::substr(clean_param($value, PARAM_ALPHANUMEXT), 0, 40);
                if ($word !== '') {
                    $clean[$key] = $word;
                }
            }
        }
        return $clean ? json_encode($clean) : null;
    }

    /**
     * Severity of an event type.
     *
     * @param string $type Event type
     * @return int
     */
    public static function severity(string $type): int {
        return self::CLIENT_TYPES[$type] ?? self::SERVER_TYPES[$type] ?? self::INFO;
    }
}
