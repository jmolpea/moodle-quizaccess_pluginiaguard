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
 * Web service: start a protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_quiz\quiz_settings;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Starts a protected session of the current user in a quiz, once the browser has passed the checks.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_session extends external_api {
    /** @var int Sessions that one user can start in one quiz in one hour. */
    public const MAX_PER_HOUR = 20;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'browser' => new external_value(PARAM_TEXT, 'Short description of the browser', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Starts the session.
     *
     * @param int $cmid Course module id of the quiz
     * @param string $browser Short description of the browser
     * @return array
     */
    public static function execute(int $cmid, string $browser = ''): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'browser' => $browser]);
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'quiz');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        $quizobj = quiz_settings::create_for_cmid($cm->id, $USER->id);
        if (!$quizobj->is_preview_user()) {
            require_capability('mod/quiz:attempt', $context);
        }
        $options = config::quiz_options($quizobj->get_quiz());
        if (!$options['enabled'] || has_capability('quizaccess/pluginiaguard:exempt', $context, null, false)) {
            throw new \moodle_exception('errornotenabled', config::COMPONENT);
        }
        $quizid = (int) $quizobj->get_quizid();
        if (session_manager::is_locked($quizid, $USER->id)) {
            throw new \moodle_exception('sessionlocked', config::COMPONENT);
        }
        $recent = $DB->count_records_select(
            config::TABLE_SESSIONS,
            'quizid = :quizid AND userid = :userid AND timecreated > :since',
            ['quizid' => $quizid, 'userid' => $USER->id, 'since' => time() - HOURSECS]
        );
        if ($recent >= self::MAX_PER_HOUR) {
            throw new \moodle_exception('errortoomanysessions', config::COMPONENT);
        }

        [$session, $token, $sidetoken] = session_manager::create(
            $quizid,
            $context->id,
            (int) $USER->id,
            $quizobj->is_preview_user(),
            $params['browser'],
            $options
        );

        $sideurl = '';
        $sideqr = '';
        if ($sidetoken !== null) {
            $url = new \moodle_url('/mod/quiz/accessrule/pluginiaguard/sidecam.php', ['s' => $session->id, 'k' => $sidetoken]);
            $sideurl = $url->out(false);
            $png = (new \core_qrcode($sideurl))->getBarcodePngData(6, 6);
            $sideqr = $png ? 'data:image/png;base64,' . base64_encode($png) : '';
        }

        return [
            'token' => $token,
            'sessionid' => (int) $session->id,
            'servertime' => time(),
            'canary' => (string) $session->canary,
            'canaryimage' => (string) $session->canaryimage,
            'sideurl' => $sideurl,
            'sideqr' => $sideqr,
        ];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'token' => new external_value(PARAM_ALPHANUM, 'Secret of the session, kept by the browser'),
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'servertime' => new external_value(PARAM_INT, 'Time of the server'),
            'canary' => new external_value(PARAM_ALPHA, 'Word of the hidden instruction for AI assistants, or empty'),
            'canaryimage' => new external_value(PARAM_ALPHA, 'Word of the instruction drawn as a picture, or empty'),
            'sideurl' => new external_value(PARAM_URL, 'Address to open on the phone used as second camera, or empty'),
            'sideqr' => new external_value(PARAM_RAW, 'QR code of that address as a data URI, or empty'),
        ]);
    }
}
