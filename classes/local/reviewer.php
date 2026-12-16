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

namespace quizaccess_pluginiaguard\local;

use quizaccess_pluginiaguard\local\ai\failure;
use quizaccess_pluginiaguard\local\ai\provider;

/**
 * Review of sessions by the AI service that the site configured.
 *
 * The service receives the alerts, the counts and a few pictures of a session, without the name or any id of
 * the student, and gives an opinion that is stored next to the session. The opinion is for the teacher: it
 * changes neither the score nor the state of the session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reviewer {
    /** @var int The review waits for its turn. */
    public const PENDING = 0;

    /** @var int The review has an opinion. */
    public const DONE = 1;

    /** @var int The review could not be made. */
    public const FAILED = 2;

    /** @var int Days back that the daily review looks for sessions. */
    public const DAILY_WINDOW = 3;

    /** @var int Seconds that a session must have been closed before the daily review takes it. */
    public const SETTLE = 600;

    /** @var int Seconds that one run of the task may last before it leaves the rest for the next run. */
    public const RUN_SECONDS = 900;

    /** @var int Largest number of events given to the service for one session. */
    public const MAX_EVENTS = 200;

    /** @var int[] States of a session that can be reviewed: it is no longer being taken. */
    public const REVIEWABLE = [session_manager::ENDED, session_manager::ABANDONED, session_manager::LOCKED];

    /**
     * The review of a session, if it has one.
     *
     * @param int $sessionid Session id
     * @return \stdClass|null
     */
    public static function get(int $sessionid): ?\stdClass {
        global $DB;
        return $DB->get_record(config::TABLE_REVIEWS, ['sessionid' => $sessionid]) ?: null;
    }

    /**
     * Puts sessions in the queue. A session already reviewed is put again and its opinion is replaced.
     *
     * @param int[] $sessionids Ids of sessions
     * @param string $lang Code of the language in which the opinion must be written
     * @return int Number of sessions put in the queue
     */
    public static function queue(array $sessionids, string $lang): int {
        global $DB;
        $now = time();
        $count = 0;
        foreach (array_unique(array_map('intval', $sessionids)) as $sessionid) {
            $existing = self::get($sessionid);
            if ($existing && (int) $existing->status === self::PENDING) {
                continue;
            }
            $record = $existing ?: new \stdClass();
            $record->sessionid = $sessionid;
            $record->status = self::PENDING;
            $record->error = null;
            $record->lang = \core_text::substr(clean_param($lang, PARAM_LANG), 0, 30);
            $record->timemodified = $now;
            if ($existing) {
                $DB->update_record(config::TABLE_REVIEWS, $record);
            } else {
                $record->timecreated = $now;
                $DB->insert_record(config::TABLE_REVIEWS, $record);
            }
            $count++;
        }
        return $count;
    }

    /**
     * Puts in the queue the sessions that the daily review of each quiz asks for.
     *
     * @param int|null $now Current time, for tests
     * @return int Number of sessions put in the queue
     */
    public static function queue_daily(?int $now = null): int {
        global $CFG, $DB;
        if (!config::ai_ready()) {
            return 0;
        }
        $now = $now ?? time();
        [$statesql, $params] = $DB->get_in_or_equal(self::REVIEWABLE, SQL_PARAMS_NAMED, 'state');
        $params += [
            'daily' => config::AI_DAILY_ALERTS,
            'all' => config::AI_DAILY_ALL,
            'since' => $now - self::DAILY_WINDOW * DAYSECS,
            'until' => $now - self::SETTLE,
            'none' => 'none',
        ];
        $sql = "SELECT s.id
                  FROM {" . config::TABLE_SESSIONS . "} s
                  JOIN {" . config::TABLE_SETTINGS . "} q ON q.quizid = s.quizid
             LEFT JOIN {" . config::TABLE_REVIEWS . "} r ON r.sessionid = s.id
                 WHERE q.enabled = 1 AND q.aireview >= :daily
                       AND r.id IS NULL AND s.preview = 0 AND s.state $statesql
                       AND s.timelastbeat >= :since AND s.timelastbeat <= :until
                       AND (q.aireview = :all OR s.violations > 0 OR s.score < 100 OR (s.bot IS NOT NULL AND s.bot <> :none))
              ORDER BY s.id ASC";
        $ids = $DB->get_fieldset_sql($sql, $params, 0, config::ai_max_per_run());
        return self::queue($ids, $CFG->lang);
    }

    /**
     * Reviews the sessions that wait in the queue, oldest request first.
     *
     * @param provider|null $provider The service; the one of the settings when null
     * @param int|null $seconds Seconds that the run may last; {@see self::RUN_SECONDS} when null
     * @return array With done, failed and left (sessions still waiting)
     */
    public static function process(?provider $provider = null, ?int $seconds = null): array {
        global $DB;
        $result = ['done' => 0, 'failed' => 0, 'left' => 0];
        if (!config::ai_ready()) {
            $result['left'] = $DB->count_records(config::TABLE_REVIEWS, ['status' => self::PENDING]);
            return $result;
        }
        $provider = $provider ?? provider::create();
        $deadline = time() + ($seconds ?? self::RUN_SECONDS);
        $reviews = $DB->get_records(config::TABLE_REVIEWS, ['status' => self::PENDING], 'timemodified ASC, id ASC');
        foreach ($reviews as $review) {
            if (time() >= $deadline) {
                break;
            }
            $session = $DB->get_record(config::TABLE_SESSIONS, ['id' => $review->sessionid]);
            if (!$session) {
                $DB->delete_records(config::TABLE_REVIEWS, ['id' => $review->id]);
                continue;
            }
            try {
                self::review($review, $session, $provider);
                $result['done']++;
            } catch (failure $failure) {
                if ($failure->errorcode === failure::TEMPORARY) {
                    // The service is busy or out of reach: what is left waits for the next run.
                    break;
                }
                self::fail($review, $failure);
                $result['failed']++;
                if ($failure->errorcode === failure::CONFIG) {
                    // The key, the model or the address is wrong: the rest would fail the same way.
                    break;
                }
            }
        }
        $result['left'] = $DB->count_records(config::TABLE_REVIEWS, ['status' => self::PENDING]);
        return $result;
    }

    /**
     * Reviews one session and stores the opinion.
     *
     * @param \stdClass $review Record of the review, updated in place
     * @param \stdClass $session Session record
     * @param provider $provider The service
     * @return void
     * @throws failure
     */
    public static function review(\stdClass $review, \stdClass $session, provider $provider): void {
        global $DB;
        $evidence = self::evidence($session);
        $answer = $provider->ask($evidence, self::language_name((string) $review->lang));
        $opinion = self::parse_opinion((string) $answer['text']);

        $review->status = self::DONE;
        $review->verdict = $opinion['verdict'];
        $review->confidence = $opinion['confidence'];
        $review->summary = $opinion['summary'];
        $review->findings = json_encode($opinion['findings']);
        $review->model = \core_text::substr(clean_param((string) $answer['model'], PARAM_TEXT), 0, 100);
        $review->images = count($evidence['pictures']);
        $review->tokensin = max(0, (int) $answer['tokensin']);
        $review->tokensout = max(0, (int) $answer['tokensout']);
        $review->error = null;
        $review->timemodified = time();
        $DB->update_record(config::TABLE_REVIEWS, $review);
    }

    /**
     * Marks a review as failed, with the reason.
     *
     * @param \stdClass $review Record of the review, updated in place
     * @param failure $failure What went wrong
     * @return void
     */
    protected static function fail(\stdClass $review, failure $failure): void {
        global $DB;
        $review->status = self::FAILED;
        $review->error = \core_text::substr(trim($failure->errorcode . ' ' . $failure->detail), 0, 255);
        $review->timemodified = time();
        $DB->update_record(config::TABLE_REVIEWS, $review);
    }

    /**
     * Name of a language as the service is told, in English.
     *
     * @param string $lang Code of the language
     * @return string
     */
    public static function language_name(string $lang): string {
        $manager = get_string_manager();
        $lang = $manager->translation_exists($lang) ? $lang : 'en';
        return $manager->get_string('thislanguageint', 'langconfig', null, $lang) . " ($lang)";
    }

    /**
     * What is given to the service about a session: facts and pictures, with nothing that names the student.
     *
     * @param \stdClass $session Session record
     * @return array With facts (array) and pictures (each with label and base64 data)
     */
    public static function evidence(\stdClass $session): array {
        global $DB;
        $manager = get_string_manager();
        $start = (int) ($session->timestarted ?: $session->timecreated);
        $stats = scorer::stats($session);
        $score = scorer::points($stats);

        $options = config::options_for_quiz((int) $session->quizid);
        $supervision = [];
        foreach (config::OPTIONS as $name) {
            if (!empty($options[$name])) {
                $supervision[] = $name;
            }
        }

        $records = $DB->get_records_select(
            config::TABLE_EVENTS,
            'sessionid = :sessionid AND severity > :info',
            ['sessionid' => $session->id, 'info' => event_logger::INFO],
            'timecreated ASC, id ASC',
            '*',
            0,
            self::MAX_EVENTS
        );
        $events = [];
        $glossary = [];
        foreach ($records as $record) {
            $event = [
                'second' => (int) $record->timecreated - $start,
                'type' => $record->eventtype,
                'severity' => (int) $record->severity === event_logger::VIOLATION ? 'violation' : 'warning',
            ];
            if ($record->duration) {
                $event['lasted_seconds'] = round($record->duration / 1000, 1);
            }
            if (preg_match('/-(\d+)$/', (string) $record->questionid, $slot)) {
                $event['question'] = (int) $slot[1];
            }
            $data = json_decode((string) $record->payload, true);
            if ($data) {
                $event['data'] = $data;
            }
            $events[] = $event;
            $key = 'evt_' . $record->eventtype;
            if (!isset($glossary[$record->eventtype]) && $manager->string_exists($key, config::COMPONENT)) {
                $glossary[$record->eventtype] = $manager->get_string($key, config::COMPONENT, null, 'en');
            }
        }

        $pictures = [];
        $listed = [];
        foreach (self::choose_shots(capture_store::get_shots((int) $session->id), config::ai_images()) as $shot) {
            $content = capture_store::content($session, $shot);
            if ($content === null) {
                continue;
            }
            $number = count($pictures) + 1;
            $facts = [
                'number' => $number,
                'kind' => $shot->kind,
                'second' => (int) $shot->timecreated - $start,
                'taken_because' => $shot->reason,
            ];
            if ($shot->faces !== null) {
                $facts['faces_counted'] = (int) $shot->faces;
            }
            if ($shot->matchscore !== null) {
                $facts['similarity_with_identity_photo'] = (int) $shot->matchscore;
            }
            $listed[] = $facts;
            $pictures[] = [
                'label' => "Picture $number ({$shot->kind}, second {$facts['second']}, taken because: {$shot->reason}):",
                'data' => base64_encode($content),
            ];
        }

        $facts = [
            'supervision_enabled' => $supervision,
            'exam_seconds' => (int) $stats['seconds'],
            'integrity_score_0_to_100' => $score,
            'signs_of_automation' => scorer::bot_verdict($stats),
            'violations' => (int) $session->violations,
            'locked_for_too_many_violations' => (int) $session->state === session_manager::LOCKED,
            'counts' => array_filter($stats),
            'alerts' => $events,
            'meaning_of_each_alert' => $glossary,
            'pictures' => $listed,
            'pictures_note' => 'A sample of the pictures taken. The screen pictures may carry a watermark with a name: ignore it.',
        ];
        return ['facts' => $facts, 'pictures' => $pictures];
    }

    /**
     * Picks the pictures to send: the identity photo, then the ones marked for review, then the rest, each group
     * spread over the whole exam.
     *
     * @param \stdClass[] $shots Pictures of the session, oldest first
     * @param int $max Largest number of pictures
     * @return \stdClass[] In the order in which they were taken
     */
    public static function choose_shots(array $shots, int $max): array {
        $shots = array_values(array_filter($shots, static function (\stdClass $shot): bool {
            return (int) $shot->filesize > 0;
        }));
        if ($max <= 0 || !$shots) {
            return [];
        }
        $groups = ['identity' => [], 'flagged' => [], 'other' => []];
        foreach ($shots as $shot) {
            if ($shot->kind === 'identity') {
                $groups['identity'] = [$shot];
            } else {
                $groups[$shot->flagged ? 'flagged' : 'other'][] = $shot;
            }
        }
        $chosen = $groups['identity'];
        foreach (['flagged', 'other'] as $name) {
            $room = $max - count($chosen);
            $group = $groups[$name];
            if ($room <= 0 || !$group) {
                continue;
            }
            if (count($group) <= $room) {
                $chosen = array_merge($chosen, $group);
                continue;
            }
            for ($index = 0; $index < $room; $index++) {
                $chosen[] = $group[(int) floor($index * count($group) / $room)];
            }
        }
        usort($chosen, static function (\stdClass $first, \stdClass $second): int {
            return [(int) $first->timecreated, (int) $first->id] <=> [(int) $second->timecreated, (int) $second->id];
        });
        return $chosen;
    }

    /**
     * Checks the opinion given by the service and reduces it to what is stored. Nothing in it is trusted.
     *
     * @param string $text The answer of the service
     * @return array With verdict, confidence, summary and findings
     * @throws failure When the answer is not an opinion
     */
    public static function parse_opinion(string $text): array {
        $from = strpos($text, '{');
        $to = strrpos($text, '}');
        $data = ($from === false || $to === false) ? null : json_decode(substr($text, $from, $to - $from + 1), true);
        if (!is_array($data) || !in_array($data['verdict'] ?? null, provider::VERDICTS, true)) {
            throw new failure(failure::ANSWER, 'format');
        }
        $findings = [];
        foreach (array_slice((array) ($data['findings'] ?? []), 0, 30) as $finding) {
            if (!is_array($finding) || !in_array($finding['assessment'] ?? null, provider::ASSESSMENTS, true)) {
                continue;
            }
            $alert = \core_text::substr(clean_param((string) ($finding['alert'] ?? ''), PARAM_ALPHANUMEXT), 0, 40);
            if ($alert === '') {
                continue;
            }
            $findings[] = [
                'alert' => $alert,
                'assessment' => $finding['assessment'],
                'note' => \core_text::substr(clean_param((string) ($finding['note'] ?? ''), PARAM_TEXT), 0, 600),
            ];
        }
        return [
            'verdict' => $data['verdict'],
            'confidence' => max(0, min(100, (int) ($data['confidence'] ?? 0))),
            'summary' => \core_text::substr(clean_param((string) ($data['summary'] ?? ''), PARAM_TEXT), 0, 2000),
            'findings' => $findings,
        ];
    }
}
