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
 * Integrity score of a protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

/**
 * Turns the events and pictures of a session into counts, a score from 0 to 100 and a verdict on automation.
 *
 * The score is a guide for the teacher, never a decision: it starts at 100 and loses points for each thing that
 * happened, with a ceiling per kind so that one repeated incident cannot sink it alone.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scorer {
    /** @var int[][] Stat name => [points lost for each one, most points lost]. */
    public const WEIGHTS = [
        'focuslost' => [4, 30],
        'fullscreenexit' => [5, 20],
        'screenextended' => [15, 30],
        'clipboard' => [2, 12],
        'print' => [5, 10],
        'devtools' => [5, 10],
        'capturestopped' => [10, 20],
        'gazeaway' => [3, 12],
        'voice' => [3, 12],
        'phone' => [8, 24],
        'extraperson' => [6, 18],
        'virtual' => [10, 10],
        'multiface' => [5, 20],
        'mismatch' => [8, 30],
        'synthetic' => [10, 30],
        'silentchange' => [8, 24],
        'webdriver' => [40, 40],
        'extension' => [5, 15],
        'canary' => [40, 40],
        'gaps' => [5, 15],
        'sidecamlost' => [5, 15],
        'restarted' => [5, 15],
        'fastpages' => [5, 20],
        'steadypages' => [8, 16],
    ];

    /** @var int Score from which the confidence is high. */
    public const HIGH = 80;

    /** @var int Score from which the confidence is moderate. */
    public const MODERATE = 50;

    /** @var int Milliseconds per question under which a page with answers counts as answered too fast. */
    public const FAST_MS = 2500;

    /** @var int Key presses that a page needs before the rhythm of the typing is looked at. */
    public const RHYTHM_KEYS = 60;

    /**
     * @var float Spread of the pauses between keys, as a share of their mean, under which the typing is too even
     *            for a person. People pause to think and vary several times more than this.
     */
    public const RHYTHM_SPREAD = 0.2;

    /** @var int Mean pause between keys, in milliseconds, under which nobody types for a whole page. */
    public const RHYTHM_FASTEST = 40;

    /**
     * Calculates and stores the score of a session.
     *
     * @param \stdClass $session Session record; score, confidence, bot and stats are updated in place
     * @return array The stats behind the score
     */
    public static function score(\stdClass $session): array {
        global $DB;
        $stats = self::stats($session);
        $score = self::points($stats);

        $session->score = $score;
        $session->confidence = self::confidence($score);
        $session->bot = self::bot_verdict($stats);
        $session->stats = json_encode($stats);

        $update = new \stdClass();
        $update->id = $session->id;
        $update->score = $session->score;
        $update->confidence = $session->confidence;
        $update->bot = $session->bot;
        $update->stats = $session->stats;
        $DB->update_record(config::TABLE_SESSIONS, $update);

        return $stats;
    }

    /**
     * Counts what happened in a session.
     *
     * @param \stdClass $session Session record
     * @return int[] Stat name => count
     */
    public static function stats(\stdClass $session): array {
        global $DB;

        $sql = "SELECT eventtype, COUNT(1) AS total, SUM(duration) AS ms
                  FROM {" . config::TABLE_EVENTS . "}
                 WHERE sessionid = :sessionid
              GROUP BY eventtype";
        $events = $DB->get_records_sql($sql, ['sessionid' => $session->id]);
        $count = static function (string ...$types) use ($events): int {
            $total = 0;
            foreach ($types as $type) {
                $total += isset($events[$type]) ? (int) $events[$type]->total : 0;
            }
            return $total;
        };

        $stats = [
            'focuslost' => $count('focus_lost'),
            'focusms' => isset($events['focus_back']) ? (int) $events['focus_back']->ms : 0,
            'fullscreenexit' => $count('fullscreen_exit'),
            'screenextended' => $count('screen_extended'),
            'clipboard' => $count('copy', 'cut', 'paste', 'contextmenu'),
            'print' => $count('print'),
            'devtools' => $count('devtools'),
            'capturestopped' => $count('camera_stopped', 'screen_stopped', 'mic_stopped'),
            'gazeaway' => $count('gaze_away'),
            'voice' => $count('voice'),
            'phone' => $count('phone_seen'),
            'extraperson' => $count('person_extra'),
            'virtual' => min(1, $count('env_virtual')),
            'synthetic' => $count('synthetic_input'),
            'silentchange' => $count('silent_change'),
            'webdriver' => $count('webdriver'),
            'extension' => $count('extension'),
            'canary' => $count('canary_hit'),
            'gaps' => $count('heartbeat_gap'),
            'sidecamlost' => $count('sidecam_lost'),
            'restarted' => $count('session_restarted'),
            'pages' => 0,
            'fastpages' => 0,
            'steadypages' => 0,
        ];

        $summaries = $DB->get_records(
            config::TABLE_EVENTS,
            ['sessionid' => $session->id, 'eventtype' => 'page_summary'],
            '',
            'id, duration, payload'
        );
        foreach ($summaries as $summary) {
            $data = json_decode((string) $summary->payload, true) ?: [];
            $questions = max(1, (int) ($data['questions'] ?? 1));
            $stats['pages']++;
            $ms = (int) $summary->duration;
            if (!empty($data['answered']) && $ms > 0 && $ms / $questions < self::FAST_MS) {
                $stats['fastpages']++;
            }
            if (self::steady_typing((int) ($data['keys'] ?? 0), (int) ($data['mean'] ?? 0), (int) ($data['sd'] ?? 0))) {
                $stats['steadypages']++;
            }
        }

        $sql = "SELECT kind, COUNT(1) AS total,
                       SUM(CASE WHEN filesize > 0 THEN 1 ELSE 0 END) AS stored,
                       SUM(CASE WHEN faces = 0 THEN 1 ELSE 0 END) AS noface,
                       SUM(CASE WHEN faces > 1 THEN 1 ELSE 0 END) AS multiface,
                       SUM(CASE WHEN matchscore < :threshold THEN 1 ELSE 0 END) AS mismatch,
                       SUM(CASE WHEN faces IS NOT NULL THEN 1 ELSE 0 END) AS counted
                  FROM {" . config::TABLE_SHOTS . "}
                 WHERE sessionid = :sessionid
              GROUP BY kind";
        $shots = $DB->get_records_sql($sql, ['sessionid' => $session->id, 'threshold' => config::match_threshold()]);
        $camera = $shots['camera'] ?? null;
        // Pictures whose image was deleted when its retention period ended still count for the faces seen in them.
        $stats['camerashots'] = $camera ? (int) $camera->stored : 0;
        $stats['facecounted'] = $camera ? (int) $camera->counted : 0;
        $stats['noface'] = $camera ? (int) $camera->noface : 0;
        $stats['multiface'] = $camera ? (int) $camera->multiface : 0;
        $stats['mismatch'] = $camera ? (int) $camera->mismatch : 0;
        $stats['screenshots'] = isset($shots['screen']) ? (int) $shots['screen']->stored : 0;
        $stats['sidecamshots'] = isset($shots['sidecam']) ? (int) $shots['sidecam']->stored : 0;
        $stats['storedshots'] = 0;
        $stats['deletedshots'] = 0;
        foreach ($shots as $group) {
            $stats['storedshots'] += (int) $group->stored;
            $stats['deletedshots'] += (int) $group->total - (int) $group->stored;
        }

        $end = $session->timeended ?: $session->timelastbeat;
        $stats['seconds'] = max(0, (int) $end - (int) ($session->timestarted ?: $session->timecreated));

        return $stats;
    }

    /**
     * Whether the typing on a page was as even, or as fast, as only a program types.
     *
     * @param int $keys Key presses on the page
     * @param int $mean Mean pause between two keys, in milliseconds
     * @param int $sd Standard deviation of those pauses, in milliseconds
     * @return bool
     */
    public static function steady_typing(int $keys, int $mean, int $sd): bool {
        if ($keys < self::RHYTHM_KEYS || $mean <= 0) {
            return false;
        }
        return $mean < self::RHYTHM_FASTEST || $sd / $mean < self::RHYTHM_SPREAD;
    }

    /**
     * Score that corresponds to some stats.
     *
     * @param int[] $stats Stats from {@see self::stats()}
     * @return int From 0 to 100
     */
    public static function points(array $stats): int {
        $lost = 0;
        foreach (self::WEIGHTS as $name => [$each, $most]) {
            $lost += min($most, $each * (int) ($stats[$name] ?? 0));
        }
        // One point for every ten seconds away from the exam, up to 15.
        $lost += min(15, intdiv((int) ($stats['focusms'] ?? 0), 10000));
        // Up to 25 points for the share of camera pictures without a face.
        if (!empty($stats['facecounted'])) {
            $lost += min(25, (int) round(25 * (int) ($stats['noface'] ?? 0) / (int) $stats['facecounted']));
        }
        return max(0, 100 - $lost);
    }

    /**
     * Confidence level of a score.
     *
     * @param int $score Score from 0 to 100
     * @return string high, moderate or low
     */
    public static function confidence(int $score): string {
        if ($score >= self::HIGH) {
            return 'high';
        }
        return $score >= self::MODERATE ? 'moderate' : 'low';
    }

    /**
     * Verdict on whether the answers may have been produced by a program or an AI agent.
     *
     * @param int[] $stats Stats from {@see self::stats()}
     * @return string none, suspected or likely
     */
    public static function bot_verdict(array $stats): string {
        $get = static function (string $name) use ($stats): int {
            return (int) ($stats[$name] ?? 0);
        };
        if ($get('webdriver') > 0 || $get('canary') > 0 || $get('synthetic') >= 5 || $get('silentchange') >= 3) {
            return 'likely';
        }
        $signs = $get('synthetic') > 0 || $get('silentchange') > 0 || $get('fastpages') >= 2;
        // Typing that is too even is a sign on its own, and with any other sign it leaves little doubt.
        if ($get('steadypages') > 0) {
            return $signs ? 'likely' : 'suspected';
        }
        if ($signs) {
            return 'suspected';
        }
        return 'none';
    }
}
