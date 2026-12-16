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
 * Data of the page that shows the evidence of one session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

use quizaccess_pluginiaguard\table\sessions_table;

/**
 * Builds what the template of the evidence page needs: summary, identity, timeline and pictures.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_view {
    /** @var string[] Stats shown in the summary, in order. */
    public const SUMMARY_STATS = [
        'focuslost', 'fullscreenexit', 'screenextended', 'clipboard', 'print', 'devtools', 'capturestopped', 'noface',
        'multiface', 'mismatch', 'synthetic', 'silentchange', 'webdriver', 'extension', 'canary', 'gaps', 'sidecamlost',
        'restarted', 'fastpages',
    ];

    /** @var int Largest number of events shown. */
    public const MAX_EVENTS = 2000;

    /**
     * Data for the template.
     *
     * @param \stdClass $session Session record
     * @param \stdClass $user The user who owns the session
     * @param \context_module $context Context of the quiz
     * @param bool $all Whether to list every event, or only warnings and violations
     * @return array
     */
    public static function template_data(\stdClass $session, \stdClass $user, \context_module $context, bool $all): array {
        global $OUTPUT;
        $component = config::COMPONENT;

        $stats = scorer::stats($session);
        $score = scorer::points($stats);
        $confidence = scorer::confidence($score);
        $bot = scorer::bot_verdict($stats);
        $botclasses = ['none' => 'pguard-high', 'suspected' => 'pguard-moderate', 'likely' => 'pguard-low'];

        $summary = [];
        foreach (self::SUMMARY_STATS as $name) {
            if (!empty($stats[$name])) {
                $summary[] = ['label' => get_string('stat_' . $name, $component), 'value' => (int) $stats[$name]];
            }
        }

        $base = '/mod/quiz/accessrule/pluginiaguard/';
        $data = [
            'fullname' => fullname($user),
            'userpicture' => $OUTPUT->user_picture($user, ['size' => 100, 'link' => false]),
            'state' => get_string(sessions_table::STATE_STRINGS[(int) $session->state] ?? 'state_ended', $component),
            'locked' => (int) $session->state === session_manager::LOCKED,
            'started' => userdate($session->timecreated),
            'duration' => $stats['seconds'] > 0 ? format_time($stats['seconds']) : '-',
            'browser' => (string) $session->browser,
            'ip' => (string) $session->ip,
            'score' => $score,
            'confidence' => get_string('confidence_' . $confidence, $component),
            'confidenceclass' => 'pguard-' . $confidence,
            'bot' => get_string('bot_' . $bot, $component),
            'botclass' => $botclasses[$bot],
            'violations' => (int) $session->violations,
            'summary' => $summary,
            'hassummary' => !empty($summary),
            'awaysummary' => get_string('stat_away', $component, (int) round($stats['focusms'] / 1000)),
            'picturesummary' => get_string('stat_pictures', $component, (object) [
                'camera' => $stats['camerashots'],
                'screen' => $stats['screenshots'],
                'sidecam' => $stats['sidecamshots'],
            ]),
            'picturesdeleted' => $stats['deletedshots'] > 0
                ? get_string('stat_picturesdeleted', $component, $stats['deletedshots']) : '',
            'picturesuntil' => self::pictures_until($session, $stats['storedshots']),
            'showall' => $all,
            'allurl' => (new \moodle_url($base . 'session.php', ['id' => $session->id, 'all' => $all ? 0 : 1]))->out(false),
            'reviewurl' => '',
            'unlockurl' => '',
            'deleteurl' => '',
        ];
        if ($session->attemptid && has_capability('mod/quiz:viewreports', $context)) {
            $data['reviewurl'] = (new \moodle_url('/mod/quiz/review.php', ['attempt' => $session->attemptid]))->out(false);
        }
        if ($data['locked'] && has_capability('quizaccess/pluginiaguard:managesessions', $context)) {
            $url = new \moodle_url($base . 'action.php', ['id' => $session->id, 'action' => 'unlock']);
            $data['unlockurl'] = $url->out(false);
        }
        if (has_capability('quizaccess/pluginiaguard:deleteevidence', $context)) {
            $url = new \moodle_url($base . 'action.php', ['id' => $session->id, 'action' => 'delete']);
            $data['deleteurl'] = $url->out(false);
        }

        $data['events'] = self::events($session, $all);
        $data['hasevents'] = !empty($data['events']);
        $data += self::pictures($session, $user);
        return $data;
    }

    /**
     * The events of a session, ready for the template.
     *
     * @param \stdClass $session Session record
     * @param bool $all Whether to list every event, or only warnings and violations
     * @return array
     */
    protected static function events(\stdClass $session, bool $all): array {
        global $DB;
        $select = 'sessionid = :sessionid';
        $params = ['sessionid' => $session->id];
        if (!$all) {
            $select .= ' AND severity > :info';
            $params['info'] = event_logger::INFO;
        }
        $records = $DB->get_records_select(
            config::TABLE_EVENTS,
            $select,
            $params,
            'timecreated ASC, id ASC',
            '*',
            0,
            self::MAX_EVENTS
        );
        $classes = [
            event_logger::INFO => 'pguard-info',
            event_logger::WARNING => 'pguard-moderate',
            event_logger::VIOLATION => 'pguard-low',
        ];
        $levels = [
            event_logger::INFO => get_string('severity_info', config::COMPONENT),
            event_logger::WARNING => get_string('severity_warning', config::COMPONENT),
            event_logger::VIOLATION => get_string('severity_violation', config::COMPONENT),
        ];
        $stringmanager = get_string_manager();
        $events = [];
        foreach ($records as $record) {
            $key = 'evt_' . $record->eventtype;
            $details = [];
            foreach ((json_decode((string) $record->payload, true) ?: []) as $name => $value) {
                $details[] = $name . ': ' . $value;
            }
            $events[] = [
                'time' => userdate($record->timecreated, get_string('strftimetime24seconds', config::COMPONENT)),
                'label' => $stringmanager->string_exists($key, config::COMPONENT)
                    ? get_string($key, config::COMPONENT)
                    : $record->eventtype,
                'severity' => $levels[(int) $record->severity] ?? '',
                'class' => $classes[(int) $record->severity] ?? 'pguard-info',
                // The page knows the question by the id of its block (question-USAGE-SLOT): the slot is its number.
                'question' => preg_match('/-(\d+)$/', (string) $record->questionid, $slot) ? $slot[1] : '',
                'duration' => $record->duration ? format_float($record->duration / 1000, 1) . ' s' : '',
                'details' => implode(', ', $details),
            ];
        }
        return $events;
    }

    /**
     * Sentence that says when the pictures of a session will be deleted, if it keeps any and they have a date.
     *
     * @param \stdClass $session Session record
     * @param int $stored Number of pictures the session still keeps
     * @return string
     */
    protected static function pictures_until(\stdClass $session, int $stored): string {
        $days = config::picture_retention_days();
        $alldays = config::retention_days();
        if ($stored <= 0 || $days <= 0 || ($alldays > 0 && $alldays <= $days)) {
            return '';
        }
        $date = userdate((int) $session->timecreated + $days * DAYSECS, get_string('strftimedatefullshort', 'langconfig'));
        return get_string('stat_picturesuntil', config::COMPONENT, $date);
    }

    /**
     * The pictures of a session, grouped by kind, ready for the template.
     *
     * @param \stdClass $session Session record
     * @param \stdClass $user The user who owns the session
     * @return array
     */
    protected static function pictures(\stdClass $session, \stdClass $user): array {
        global $PAGE;
        $groups = ['identity' => [], 'camera' => [], 'screen' => [], 'sidecam' => []];
        foreach (capture_store::get_shots((int) $session->id) as $shot) {
            // A size of zero: the image was deleted when the retention period of the pictures ended.
            if (!isset($groups[$shot->kind]) || (int) $shot->filesize === 0) {
                continue;
            }
            $notes = [];
            if ($shot->faces !== null) {
                $notes[] = get_string('shot_faces', config::COMPONENT, (int) $shot->faces);
            }
            if ($shot->matchscore !== null) {
                $notes[] = get_string('shot_match', config::COMPONENT, (int) $shot->matchscore);
            }
            $groups[$shot->kind][] = [
                'url' => capture_store::url((int) $session->contextid, (int) $shot->id)->out(false),
                'time' => userdate($shot->timecreated, get_string('strftimetime24seconds', config::COMPONENT)),
                'flagged' => (bool) $shot->flagged,
                'notes' => implode(' · ', $notes),
            ];
        }

        $profileurl = '';
        if (!empty($user->picture)) {
            $picture = new \user_picture($user);
            $picture->size = 200;
            $profileurl = $picture->get_url($PAGE)->out(false);
        }
        return [
            'identity' => $groups['identity'],
            'hasidentity' => !empty($groups['identity']),
            'profileurl' => $profileurl,
            'camera' => $groups['camera'],
            'hascamera' => !empty($groups['camera']),
            'screen' => $groups['screen'],
            'hasscreen' => !empty($groups['screen']),
            'sidecam' => $groups['sidecam'],
            'hassidecam' => !empty($groups['sidecam']),
        ];
    }
}
