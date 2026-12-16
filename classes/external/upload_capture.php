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
 * Web service: store one picture of a protected session.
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
use quizaccess_pluginiaguard\local\capture_store;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Stores one picture of a protected session of the current user.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_capture extends external_api {
    /** @var int Seconds that must pass between two pictures of the same kind. */
    public const MIN_GAP = 2;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'token' => new external_value(PARAM_ALPHANUM, 'Secret of the session, or of its second camera'),
            'kind' => new external_value(PARAM_ALPHA, 'camera, screen, sidecam or identity'),
            'reason' => new external_value(PARAM_ALPHA, 'Why the picture was taken', VALUE_DEFAULT, 'periodic'),
            'image' => new external_value(PARAM_BASE64, 'JPEG picture in base64, in lines of 64 characters'),
            'faces' => new external_value(PARAM_INT, 'Faces counted by the browser, -1 if not counted', VALUE_DEFAULT, -1),
            'match' => new external_value(PARAM_INT, 'Similarity from 0 to 100, -1 if not compared', VALUE_DEFAULT, -1),
        ]);
    }

    /**
     * Stores the picture.
     *
     * @param string $token Secret of the session, or of its second camera
     * @param string $kind Kind of picture
     * @param string $reason Why the picture was taken
     * @param string $image JPEG picture in base64
     * @param int $faces Faces counted by the browser, -1 if not counted
     * @param int $match Similarity from 0 to 100, -1 if not compared
     * @return array
     */
    public static function execute(
        string $token,
        string $kind,
        string $reason,
        string $image,
        int $faces = -1,
        int $match = -1
    ): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'token' => $token,
            'kind' => $kind,
            'reason' => $reason,
            'image' => $image,
            'faces' => $faces,
            'match' => $match,
        ]);
        $kind = $params['kind'];
        if ($kind === 'sidecam') {
            $session = session_manager::get_by_sidetoken($params['token'], (int) $USER->id);
        } else {
            $session = session_manager::get_by_token($params['token'], (int) $USER->id);
        }
        if (!$session || !session_manager::is_open($session)) {
            throw new \moodle_exception('errorsession', config::COMPONENT);
        }
        self::validate_context(\context::instance_by_id($session->contextid));

        $options = config::options_for_quiz((int) $session->quizid);
        $needs = ['camera' => 'camera', 'identity' => 'camera', 'screen' => 'screen', 'sidecam' => 'sidecam'];
        if (!isset($needs[$kind]) || empty($options[$needs[$kind]])) {
            throw new \moodle_exception('errorcapturekind', config::COMPONENT);
        }

        $stored = (int) $DB->get_field_sql(
            'SELECT MAX(timecreated) FROM {' . config::TABLE_SHOTS . '} WHERE sessionid = :sessionid AND kind = :kind',
            ['sessionid' => $session->id, 'kind' => $kind]
        );
        // The phone sends more often than its pictures are kept: for it, what counts is its last sign of life.
        $last = $kind === 'sidecam' ? max($stored, (int) $session->timesidecam) : $stored;
        if ($last && time() - $last < self::MIN_GAP) {
            throw new \moodle_exception('errorcapturefast', config::COMPONENT);
        }

        // The size is checked before decoding: four characters of base64 give three bytes.
        if (strlen($params['image']) > config::MAX_IMAGE_BYTES * 1.4) {
            throw new \moodle_exception('errorcaptureinvalid', config::COMPONENT);
        }
        $binary = base64_decode(preg_replace('/\s+/', '', $params['image']), true);
        if ($binary === false) {
            throw new \moodle_exception('errorcaptureinvalid', config::COMPONENT);
        }

        if ($kind === 'sidecam' && self::sidecam_only_alive($session, $stored)) {
            capture_store::touch_sidecam($session, $binary);
            return ['id' => 0, 'flagged' => false];
        }

        $shot = capture_store::store(
            $session,
            $kind,
            $params['reason'],
            $binary,
            $params['faces'] < 0 ? null : $params['faces'],
            $params['match'] < 0 ? null : $params['match']
        );
        return ['id' => (int) $shot->id, 'flagged' => (bool) $shot->flagged];
    }

    /**
     * Whether a picture of the second camera only proves that the phone is still there and is not kept: the last
     * one kept is too recent for the length of the exam, or the session already holds all that the site allows.
     *
     * @param \stdClass $session Session record
     * @param int $stored Time of the last picture kept, or 0 when there is none
     * @return bool
     */
    protected static function sidecam_only_alive(\stdClass $session, int $stored): bool {
        global $DB;
        if (!$stored) {
            return false;
        }
        $count = $DB->count_records(config::TABLE_SHOTS, ['sessionid' => $session->id, 'kind' => 'sidecam']);
        if ($count >= config::max_shots()) {
            return true;
        }
        $timelimit = (int) $DB->get_field('quiz', 'timelimit', ['id' => $session->quizid]);
        return time() - $stored < config::sidecam_interval($timelimit) - self::MIN_GAP;
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id of the stored picture, or 0 when it was not kept'),
            'flagged' => new external_value(PARAM_BOOL, 'Whether the picture was marked for review'),
        ]);
    }
}
