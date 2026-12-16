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
 * Web service: the sessions of a quiz that are open now.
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
use quizaccess_pluginiaguard\local\access;
use quizaccess_pluginiaguard\local\capture_store;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Returns the sessions of a quiz that are open or locked now, for the live panel of the teacher.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_live_sessions extends external_api {
    /** @var int Largest number of sessions returned. */
    public const LIMIT = 300;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
        ]);
    }

    /**
     * Lists the sessions.
     *
     * @param int $cmid Course module id of the quiz
     * @return array
     */
    public static function execute(int $cmid): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'quiz');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('quizaccess/pluginiaguard:viewreport', $context);

        $now = time();
        $states = [session_manager::READY, session_manager::ACTIVE, session_manager::LOCKED];
        [$insql, $sqlparams] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED);
        [$usersql, $userparams] = access::visible_users_sql($cm, $context, 's.userid');
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT s.id, s.userid, s.state, s.timelastbeat, s.timecreated, s.violations, $namefields
                  FROM {" . config::TABLE_SESSIONS . "} s
                  JOIN {user} u ON u.id = s.userid
                 WHERE s.quizid = :quizid AND s.state $insql $usersql
              ORDER BY s.violations DESC, s.id DESC";
        $sqlparams['quizid'] = $cm->instance;
        $sessions = $DB->get_records_sql($sql, $sqlparams + $userparams, 0, self::LIMIT);

        $thumbs = [];
        if ($sessions) {
            [$sesssql, $sessparams] = $DB->get_in_or_equal(array_keys($sessions), SQL_PARAMS_NAMED);
            $sql = "SELECT sessionid, MAX(id) AS shotid
                      FROM {" . config::TABLE_SHOTS . "}
                     WHERE kind = :kind AND sessionid $sesssql
                  GROUP BY sessionid";
            $thumbs = $DB->get_records_sql_menu($sql, ['kind' => 'camera'] + $sessparams);
        }

        $grace = config::heartbeat_grace();
        $result = [];
        foreach ($sessions as $session) {
            $locked = (int) $session->state === session_manager::LOCKED;
            $ago = max(0, $now - (int) $session->timelastbeat);
            $thumb = isset($thumbs[$session->id]) ? capture_store::url($context->id, (int) $thumbs[$session->id]) : null;
            $view = new \moodle_url('/mod/quiz/accessrule/pluginiaguard/session.php', ['id' => $session->id]);
            $result[] = [
                'id' => (int) $session->id,
                'fullname' => fullname($session),
                'locked' => $locked,
                'connected' => !$locked && $ago <= $grace,
                'secondsago' => $ago,
                'minutes' => intdiv(max(0, $now - (int) $session->timecreated), 60),
                'violations' => (int) $session->violations,
                'thumburl' => $thumb ? $thumb->out(false) : '',
                'viewurl' => $view->out(false),
            ];
        }
        return ['sessions' => $result, 'servertime' => $now];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sessions' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Session id'),
                'fullname' => new external_value(PARAM_TEXT, 'Name of the user'),
                'locked' => new external_value(PARAM_BOOL, 'Whether the session is locked'),
                'connected' => new external_value(PARAM_BOOL, 'Whether its browser has answered recently'),
                'secondsago' => new external_value(PARAM_INT, 'Seconds since its last sign of life'),
                'minutes' => new external_value(PARAM_INT, 'Minutes since the session started'),
                'violations' => new external_value(PARAM_INT, 'Violations counted so far'),
                'thumburl' => new external_value(PARAM_URL, 'Address of its last camera picture, or empty'),
                'viewurl' => new external_value(PARAM_URL, 'Address of the page with its evidence'),
            ])),
            'servertime' => new external_value(PARAM_INT, 'Time of the server'),
        ]);
    }
}
