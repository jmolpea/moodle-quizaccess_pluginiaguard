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
 * Second camera: page opened on the phone of the user, which sends pictures of the desk during the exam.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

require(__DIR__ . '/../../../../config.php');

$sessionid = required_param('s', PARAM_INT);
$key = required_param('k', PARAM_ALPHANUM);

$PAGE->set_url('/mod/quiz/accessrule/pluginiaguard/sidecam.php', ['s' => $sessionid, 'k' => $key]);
require_login(null, false);

// The link works only for the user who owns the session, while it is open and with the secret of its second camera.
$session = $DB->get_record(config::TABLE_SESSIONS, ['id' => $sessionid, 'userid' => $USER->id]);
$valid = $session
    && !empty($session->sidehash)
    && hash_equals($session->sidehash, session_manager::hash($key))
    && session_manager::is_open($session);
if (!$valid) {
    throw new moodle_exception('errorsidecam', 'quizaccess_pluginiaguard');
}

[$course, $cm] = get_course_and_cm_from_instance($session->quizid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);

$PAGE->set_pagelayout('popup');
$PAGE->set_cacheable(false);
$PAGE->set_title(get_string('sidecam_title', 'quizaccess_pluginiaguard'));
$PAGE->set_heading(format_string($cm->name, true, ['context' => $context]));
$PAGE->add_body_class('pguard-sidecam-page');
$PAGE->requires->js_call_amd('quizaccess_pluginiaguard/sidecam', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_pluginiaguard/sidecam', [
    'quizname' => format_string($cm->name, true, ['context' => $context]),
    'config' => json_encode([
        'token' => $key,
        'interval' => config::camera_interval(),
        'maxbytes' => config::MAX_IMAGE_BYTES,
    ]),
]);
echo $OUTPUT->footer();
