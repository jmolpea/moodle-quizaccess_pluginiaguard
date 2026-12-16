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
 * Web service: sign of life and events of a protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\event_logger;
use quizaccess_pluginiaguard\local\scorer;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Keeps a protected session alive and stores what happened since the last call.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'token' => new external_value(PARAM_ALPHANUM, 'Secret of the session'),
            'ready' => new external_value(PARAM_BOOL, 'Whether the checks before the exam are complete', VALUE_DEFAULT, false),
            'events' => new external_multiple_structure(
                new external_single_structure([
                    'type' => new external_value(PARAM_ALPHANUMEXT, 'Event type'),
                    'time' => new external_value(PARAM_INT, 'When it happened, in seconds'),
                    'question' => new external_value(PARAM_ALPHANUMEXT, 'Question on screen', VALUE_DEFAULT, ''),
                    'duration' => new external_value(PARAM_INT, 'Milliseconds, if the event lasts', VALUE_DEFAULT, 0),
                    'data' => new external_value(PARAM_RAW, 'Small JSON object with counts', VALUE_DEFAULT, ''),
                ]),
                'What happened since the last call',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Records the sign of life and the events.
     *
     * @param string $token Secret of the session
     * @param bool $ready Whether the checks before the exam are complete
     * @param array $events What happened since the last call
     * @return array
     */
    public static function execute(string $token, bool $ready = false, array $events = []): array {
        global $USER;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['token' => $token, 'ready' => $ready, 'events' => $events]
        );
        $session = session_manager::get_by_token($params['token'], (int) $USER->id);
        if (!$session) {
            throw new \moodle_exception('errorsession', config::COMPONENT);
        }
        self::validate_context(\context::instance_by_id($session->contextid));

        $now = time();
        $result = [
            'status' => 'ok',
            'servertime' => $now,
            'violations' => (int) $session->violations,
            'sidecam' => false,
        ];
        if ((int) $session->state === session_manager::LOCKED) {
            $result['status'] = 'locked';
            return $result;
        }
        if (!session_manager::is_open($session)) {
            // What the browser had noticed and not sent yet when the exam was handed in still counts.
            if (session_manager::takes_late_events($session, $now) && event_logger::log_batch($session, $params['events'], $now)) {
                scorer::score($session);
                $result['violations'] = (int) $session->violations;
            }
            $result['status'] = 'ended';
            return $result;
        }

        session_manager::touch($session, $now);
        event_logger::log_batch($session, $params['events'], $now);

        $options = config::options_for_quiz((int) $session->quizid);
        if ((int) $session->state === session_manager::SETUP) {
            // The exam is shown only when the pictures that the quiz asks for have reached the server.
            if (!$params['ready'] || !session_manager::make_ready($session, $options)) {
                $result['status'] = 'setup';
            }
        } else if ($options['maxviolations'] > 0 && (int) $session->violations >= $options['maxviolations']) {
            session_manager::lock($session);
            $result['status'] = 'locked';
        }
        $result['violations'] = (int) $session->violations;
        $result['sidecam'] = !empty($session->timesidecam)
            && (int) $session->timesidecam >= $now - 3 * config::camera_interval() - config::HEARTBEAT;
        return $result;
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'setup, ok, locked or ended'),
            'servertime' => new external_value(PARAM_INT, 'Time of the server'),
            'violations' => new external_value(PARAM_INT, 'Violations counted so far'),
            'sidecam' => new external_value(PARAM_BOOL, 'Whether the second camera has sent a picture recently'),
        ]);
    }
}
