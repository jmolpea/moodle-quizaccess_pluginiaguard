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
 * Life cycle of the protected sessions.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

use quizaccess_pluginiaguard\event\session_ended;
use quizaccess_pluginiaguard\event\session_locked;
use quizaccess_pluginiaguard\event\session_started;
use quizaccess_pluginiaguard\event\session_unlocked;

/**
 * Creates, finds, binds, ends, locks and deletes protected sessions.
 *
 * A session is "live" once its checks are complete and while its browser keeps sending signs of life. The attempt
 * pages of the quiz are served only to users with a live session, so stopping the script of the page does not let
 * the attempt go on.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_manager {
    /** @var int The user is still passing the checks; the attempt is not served yet. */
    public const SETUP = 0;

    /** @var int The checks passed and the attempt has not been opened yet. */
    public const READY = 1;

    /** @var int Bound to an attempt in progress. */
    public const ACTIVE = 2;

    /** @var int Ended normally. */
    public const ENDED = 3;

    /** @var int Closed by the scheduled task because its browser stopped answering. */
    public const ABANDONED = 4;

    /** @var int Locked after too many violations; a teacher has to unlock it. */
    public const LOCKED = 5;

    /** @var int[] States of a session that has not ended. */
    public const OPEN_STATES = [self::SETUP, self::READY, self::ACTIVE];

    /** @var int Seconds after its end during which a session still takes the events that its browser had not sent. */
    public const LATE_EVENTS = 120;

    /** @var int[] States in which a session can serve an attempt. */
    public const LIVE_STATES = [self::READY, self::ACTIVE];

    /** @var string[] Reasons that the browser can give to end its own session. */
    public const CLIENT_END_REASONS = ['finished', 'navigation', 'closed'];

    /**
     * Hash under which a token is stored.
     *
     * @param string $token Token given to the browser
     * @return string
     */
    public static function hash(string $token): string {
        return hash('sha256', $token);
    }

    /**
     * Whether the browser says that this request loads a page directly in a tab or window, not inside a frame.
     *
     * Browsers set this header themselves and scripts cannot change it. The attempt pages are served only inside
     * the frame of the secure exam page, so a direct load is treated as being outside it. Browsers that do not send
     * the header are let through; for them the remaining checks apply.
     *
     * @return bool
     */
    public static function outside_frame(): bool {
        return ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document';
    }

    /**
     * Starts a session, ending any other open session of the same user in the same quiz.
     *
     * @param int $quizid Quiz id
     * @param int $contextid Module context id of the quiz
     * @param int $userid User id
     * @param bool $preview Whether the user is previewing the quiz
     * @param string $browser Short description of the browser, already cleaned
     * @param array $options Options of the quiz, see {@see config::options_from_record()}
     * @return array [session record, session token, second camera token or null]
     */
    public static function create(
        int $quizid,
        int $contextid,
        int $userid,
        bool $preview,
        string $browser,
        array $options
    ): array {
        global $DB;

        foreach (self::open_sessions($quizid, $userid) as $old) {
            self::end($old, 'replaced');
        }
        // Coming back to an attempt that an earlier session left unfinished is worth a look: nobody watched the gap.
        $previous = self::latest($quizid, $userid);
        $restarted = $previous && $previous->attemptid
            && $DB->record_exists('quiz_attempts', ['id' => $previous->attemptid, 'state' => 'inprogress']);

        $now = time();
        $token = bin2hex(random_bytes(24));
        $sidetoken = null;

        $record = new \stdClass();
        $record->quizid = $quizid;
        $record->contextid = $contextid;
        $record->userid = $userid;
        $record->attemptid = null;
        $record->tokenhash = self::hash($token);
        $record->sidehash = null;
        $record->canary = null;
        $record->canaryimage = null;
        $record->state = self::SETUP;
        $record->preview = $preview ? 1 : 0;
        $record->browser = \core_text::substr($browser, 0, 100);
        $record->ip = getremoteaddr();
        $record->timecreated = $now;
        $record->timelastbeat = $now;
        $record->violations = 0;
        if (!empty($options['sidecam'])) {
            $sidetoken = bin2hex(random_bytes(16));
            $record->sidehash = self::hash($sidetoken);
        }
        if (!empty($options['aitrap'])) {
            $record->canary = self::make_canary();
            do {
                $record->canaryimage = self::make_canary();
            } while ($record->canaryimage === $record->canary);
        }
        $record->id = $DB->insert_record(config::TABLE_SESSIONS, $record);

        event_logger::log_server($record, $restarted ? 'session_restarted' : 'session_start');
        session_started::create([
            'context' => \context::instance_by_id($contextid),
            'objectid' => $record->id,
            'relateduserid' => $userid,
        ])->trigger();

        return [$record, $token, $sidetoken];
    }

    /**
     * A made-up word, easy to write and unlikely to appear in an answer by chance.
     *
     * @return string
     */
    public static function make_canary(): string {
        $consonants = 'bdfglmnprstvz';
        $vowels = 'aeiou';
        $word = '';
        for ($i = 0; $i < 4; $i++) {
            $word .= $consonants[random_int(0, strlen($consonants) - 1)] . $vowels[random_int(0, strlen($vowels) - 1)];
        }
        return $word;
    }

    /**
     * The session of a user that owns a token.
     *
     * @param string $token Session token
     * @param int $userid User that must own the session
     * @return \stdClass|null
     */
    public static function get_by_token(string $token, int $userid): ?\stdClass {
        global $DB;
        if ($token === '') {
            return null;
        }
        $session = $DB->get_record(config::TABLE_SESSIONS, ['tokenhash' => self::hash($token), 'userid' => $userid]);
        return $session ?: null;
    }

    /**
     * The session of a user that owns a second camera token.
     *
     * @param string $token Token of the second camera
     * @param int $userid User that must own the session
     * @return \stdClass|null
     */
    public static function get_by_sidetoken(string $token, int $userid): ?\stdClass {
        global $DB;
        if ($token === '') {
            return null;
        }
        $sessions = $DB->get_records(
            config::TABLE_SESSIONS,
            ['sidehash' => self::hash($token), 'userid' => $userid],
            'id DESC',
            '*',
            0,
            1
        );
        return $sessions ? reset($sessions) : null;
    }

    /**
     * Whether a session has not ended.
     *
     * @param \stdClass $session Session record
     * @return bool
     */
    public static function is_open(\stdClass $session): bool {
        return in_array((int) $session->state, self::OPEN_STATES, true);
    }

    /**
     * Whether a session that is over still takes the events that its browser had not sent yet.
     *
     * The browser sends what it notices every few seconds. When the student hands the exam in, the quiz ends the
     * session at once, and what was noticed in the last seconds arrives a moment later: it is evidence all the same.
     *
     * @param \stdClass $session Session record
     * @param int|null $now Current time, for tests
     * @return bool
     */
    public static function takes_late_events(\stdClass $session, ?int $now = null): bool {
        $now = $now ?? time();
        return in_array((int) $session->state, [self::ENDED, self::ABANDONED], true)
            && !empty($session->timeended)
            && (int) $session->timeended >= $now - self::LATE_EVENTS;
    }

    /**
     * Whether a session has passed its checks and its browser has answered recently.
     *
     * @param \stdClass $session Session record
     * @param int|null $now Current time, for tests
     * @return bool
     */
    public static function is_live(\stdClass $session, ?int $now = null): bool {
        $now = $now ?? time();
        if (!in_array((int) $session->state, self::LIVE_STATES, true)) {
            return false;
        }
        return (int) $session->timelastbeat >= $now - config::heartbeat_grace();
    }

    /**
     * The kinds of picture that a session still has to receive before the exam can be shown.
     *
     * @param \stdClass $session Session record
     * @param array $options Options of the quiz
     * @return string[]
     */
    public static function missing_evidence(\stdClass $session, array $options): array {
        global $DB;
        $needed = [];
        if (!empty($options['camera'])) {
            $needed[] = 'identity';
        }
        if (!empty($options['screen'])) {
            $needed[] = 'screen';
        }
        if (!empty($options['sidecam'])) {
            $needed[] = 'sidecam';
        }
        $missing = [];
        foreach ($needed as $kind) {
            if (!$DB->record_exists(config::TABLE_SHOTS, ['sessionid' => $session->id, 'kind' => $kind])) {
                $missing[] = $kind;
            }
        }
        return $missing;
    }

    /**
     * Marks the checks of a session as complete, if the pictures that the quiz asks for have arrived.
     *
     * @param \stdClass $session Session record; updated in place
     * @param array $options Options of the quiz
     * @return bool Whether the session can serve the attempt now
     */
    public static function make_ready(\stdClass $session, array $options): bool {
        global $DB;
        if ((int) $session->state !== self::SETUP) {
            return in_array((int) $session->state, self::LIVE_STATES, true);
        }
        if (self::missing_evidence($session, $options)) {
            return false;
        }
        $session->state = self::READY;
        $DB->set_field(config::TABLE_SESSIONS, 'state', self::READY, ['id' => $session->id]);
        return true;
    }

    /**
     * The live session of a user in a quiz that serves an attempt, if any.
     *
     * With an attempt id, a session bound to that attempt or not bound yet. Without it (a new attempt is about to
     * start), only a session that is not bound yet.
     *
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @param int|null $attemptid Attempt id, or null for a new attempt
     * @param int|null $now Current time, for tests
     * @return \stdClass|null
     */
    public static function find_live(int $quizid, int $userid, ?int $attemptid, ?int $now = null): ?\stdClass {
        global $DB;
        $now = $now ?? time();
        $params = [
            'quizid' => $quizid,
            'userid' => $userid,
            'ready' => self::READY,
            'active' => self::ACTIVE,
            'cutoff' => $now - config::heartbeat_grace(),
        ];
        $attemptsql = 'attemptid IS NULL';
        if ($attemptid) {
            $attemptsql = '(attemptid IS NULL OR attemptid = :attemptid)';
            $params['attemptid'] = $attemptid;
        }
        $sql = "SELECT *
                  FROM {" . config::TABLE_SESSIONS . "}
                 WHERE quizid = :quizid AND userid = :userid AND state IN (:ready, :active)
                       AND timelastbeat >= :cutoff AND $attemptsql
              ORDER BY id DESC";
        $sessions = $DB->get_records_sql($sql, $params, 0, 1);
        return $sessions ? reset($sessions) : null;
    }

    /**
     * The most recent session of a user in a quiz, whatever its state.
     *
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return \stdClass|null
     */
    public static function latest(int $quizid, int $userid): ?\stdClass {
        global $DB;
        $sessions = $DB->get_records(
            config::TABLE_SESSIONS,
            ['quizid' => $quizid, 'userid' => $userid],
            'id DESC',
            '*',
            0,
            1
        );
        return $sessions ? reset($sessions) : null;
    }

    /**
     * Whether the most recent session of a user in a quiz is locked.
     *
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return bool
     */
    public static function is_locked(int $quizid, int $userid): bool {
        $latest = self::latest($quizid, $userid);
        return $latest !== null && (int) $latest->state === self::LOCKED;
    }

    /**
     * The sessions of a user in a quiz that have not ended.
     *
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return \stdClass[]
     */
    public static function open_sessions(int $quizid, int $userid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::OPEN_STATES, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        $params['userid'] = $userid;
        return $DB->get_records_select(
            config::TABLE_SESSIONS,
            "quizid = :quizid AND userid = :userid AND state $insql",
            $params
        );
    }

    /**
     * Makes a session the session of an attempt.
     *
     * @param \stdClass $session Session record; updated in place
     * @param int $attemptid Attempt id
     * @return void
     */
    public static function bind_session(\stdClass $session, int $attemptid): void {
        global $DB;
        $session->attemptid = $attemptid;
        $session->state = self::ACTIVE;
        $session->timestarted = time();
        $update = new \stdClass();
        $update->id = $session->id;
        $update->attemptid = $session->attemptid;
        $update->state = $session->state;
        $update->timestarted = $session->timestarted;
        $DB->update_record(config::TABLE_SESSIONS, $update);
    }

    /**
     * Binds the live session that is waiting for an attempt to the attempt that has just been opened.
     *
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @param int $attemptid Attempt id
     * @return bool Whether a session was bound
     */
    public static function bind_attempt(int $quizid, int $userid, int $attemptid): bool {
        $session = self::find_live($quizid, $userid, null);
        if (!$session) {
            return false;
        }
        self::bind_session($session, $attemptid);
        return true;
    }

    /**
     * Records a sign of life. Once the exam is running, a gap longer than the grace period is a violation.
     *
     * @param \stdClass $session Session record; its timelastbeat is updated
     * @param int|null $now Current time, for tests
     * @return void
     */
    public static function touch(\stdClass $session, ?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        $gap = $now - (int) $session->timelastbeat;
        if ($gap > config::heartbeat_grace() && (int) $session->state !== self::SETUP) {
            event_logger::log_server($session, 'heartbeat_gap', $gap * 1000);
            $session->violations = (int) $session->violations + 1;
            $DB->set_field(config::TABLE_SESSIONS, 'violations', $session->violations, ['id' => $session->id]);
        }
        $session->timelastbeat = $now;
        $DB->set_field(config::TABLE_SESSIONS, 'timelastbeat', $now, ['id' => $session->id]);
    }

    /**
     * Ends a session and calculates its score.
     *
     * @param \stdClass $session Session record; updated in place
     * @param string $reason Short reason, stored with the session
     * @param int $state Final state: ENDED or ABANDONED
     * @return void
     */
    public static function end(\stdClass $session, string $reason, int $state = self::ENDED): void {
        global $DB;
        if (in_array((int) $session->state, [self::ENDED, self::ABANDONED], true)) {
            return;
        }
        $session->state = $state;
        $session->endreason = \core_text::substr($reason, 0, 30);
        $session->timeended = time();
        $update = new \stdClass();
        $update->id = $session->id;
        $update->state = $session->state;
        $update->endreason = $session->endreason;
        $update->timeended = $session->timeended;
        $DB->update_record(config::TABLE_SESSIONS, $update);

        scorer::score($session);

        $context = \context::instance_by_id($session->contextid, IGNORE_MISSING);
        if ($context) {
            session_ended::create([
                'context' => $context,
                'objectid' => $session->id,
                'relateduserid' => $session->userid,
                'other' => ['reason' => $session->endreason],
            ])->trigger();
        }
    }

    /**
     * Ends the open sessions bound to an attempt.
     *
     * @param int $attemptid Attempt id
     * @param string $reason Short reason
     * @return void
     */
    public static function end_for_attempt(int $attemptid, string $reason): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::OPEN_STATES, SQL_PARAMS_NAMED);
        $params['attemptid'] = $attemptid;
        $sessions = $DB->get_records_select(config::TABLE_SESSIONS, "attemptid = :attemptid AND state $insql", $params);
        foreach ($sessions as $session) {
            self::end($session, $reason);
        }
    }

    /**
     * Locks a session: its user cannot go on with the quiz until a teacher unlocks it.
     *
     * @param \stdClass $session Session record; updated in place
     * @return void
     */
    public static function lock(\stdClass $session): void {
        global $DB;
        if (!self::is_open($session)) {
            return;
        }
        $session->state = self::LOCKED;
        $DB->set_field(config::TABLE_SESSIONS, 'state', self::LOCKED, ['id' => $session->id]);
        event_logger::log_server($session, 'locked');
        scorer::score($session);
        session_locked::create([
            'context' => \context::instance_by_id($session->contextid),
            'objectid' => $session->id,
            'relateduserid' => $session->userid,
        ])->trigger();
    }

    /**
     * Unlocks a locked session. The session ends; the user can start a new one and go on with the attempt.
     *
     * @param \stdClass $session Session record; updated in place
     * @return void
     */
    public static function unlock(\stdClass $session): void {
        if ((int) $session->state !== self::LOCKED) {
            return;
        }
        event_logger::log_server($session, 'unlocked');
        self::end($session, 'unlocked');
        session_unlocked::create([
            'context' => \context::instance_by_id($session->contextid),
            'objectid' => $session->id,
            'relateduserid' => $session->userid,
        ])->trigger();
    }

    /**
     * Deletes sessions with their events, pictures, files and review.
     *
     * @param \stdClass[] $sessions Session records (id and contextid are enough)
     * @return int Number of sessions deleted
     */
    public static function delete_sessions(array $sessions): int {
        global $DB;
        $fs = get_file_storage();
        $count = 0;
        foreach ($sessions as $session) {
            $fs->delete_area_files_select(
                $session->contextid,
                config::COMPONENT,
                config::FILEAREA,
                'IN (SELECT id FROM {' . config::TABLE_SHOTS . '} WHERE sessionid = :sessionid)',
                ['sessionid' => $session->id]
            );
            $DB->delete_records(config::TABLE_SHOTS, ['sessionid' => $session->id]);
            $DB->delete_records(config::TABLE_EVENTS, ['sessionid' => $session->id]);
            $DB->delete_records(config::TABLE_REVIEWS, ['sessionid' => $session->id]);
            $DB->delete_records(config::TABLE_SESSIONS, ['id' => $session->id]);
            $count++;
        }
        return $count;
    }

    /**
     * Deletes every session that matches some conditions.
     *
     * @param array $conditions Field => value conditions on the sessions table
     * @return int Number of sessions deleted
     */
    public static function delete_where(array $conditions): int {
        global $DB;
        $sessions = $DB->get_records(config::TABLE_SESSIONS, $conditions, '', 'id, contextid');
        return self::delete_sessions($sessions);
    }

    /**
     * Closes the open sessions whose browser stopped answering long ago.
     *
     * @param int|null $now Current time, for tests
     * @return int Number of sessions closed
     */
    public static function close_stale(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        [$insql, $params] = $DB->get_in_or_equal(self::OPEN_STATES, SQL_PARAMS_NAMED);
        $params['cutoff'] = $now - max(600, 4 * config::heartbeat_grace());
        $sessions = $DB->get_records_select(config::TABLE_SESSIONS, "state $insql AND timelastbeat < :cutoff", $params);
        foreach ($sessions as $session) {
            self::end($session, 'timeout', self::ABANDONED);
        }
        return count($sessions);
    }

    /**
     * Deletes the finished sessions that are older than the retention period.
     *
     * @param int|null $now Current time, for tests
     * @return int Number of sessions deleted
     */
    public static function purge_old(?int $now = null): int {
        global $DB;
        $days = config::retention_days();
        if ($days <= 0) {
            return 0;
        }
        $now = $now ?? time();
        [$insql, $params] = $DB->get_in_or_equal(self::OPEN_STATES, SQL_PARAMS_NAMED, 'param', false);
        $params['cutoff'] = $now - $days * DAYSECS;
        $total = 0;
        do {
            $sessions = $DB->get_records_select(
                config::TABLE_SESSIONS,
                "state $insql AND timecreated < :cutoff",
                $params,
                'id ASC',
                'id, contextid',
                0,
                200
            );
            $total += self::delete_sessions($sessions);
        } while (count($sessions) === 200);
        return $total;
    }
}
