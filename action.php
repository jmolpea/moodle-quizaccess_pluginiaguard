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
 * Unlocks or deletes a protected session, after a confirmation.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\event\session_deleted;
use quizaccess_pluginiaguard\local\access;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

require(__DIR__ . '/../../../../config.php');

$id = required_param('id', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login(null, false);
$session = $DB->get_record(config::TABLE_SESSIONS, ['id' => $id], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($session->quizid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/pluginiaguard:viewreport', $context);

$capabilities = [
    'unlock' => 'quizaccess/pluginiaguard:managesessions',
    'delete' => 'quizaccess/pluginiaguard:deleteevidence',
];
if (!isset($capabilities[$action])) {
    throw new moodle_exception('invalidparameter', 'debug');
}
require_capability($capabilities[$action], $context);
if (!access::can_view_user($cm, $context, (int) $session->userid)) {
    throw new required_capability_exception($context, 'quizaccess/pluginiaguard:viewreport', 'nopermissions', '');
}

$reporturl = new moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', ['cmid' => $cm->id]);
$url = new moodle_url('/mod/quiz/accessrule/pluginiaguard/action.php', ['id' => $session->id, 'action' => $action]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pluginname', 'quizaccess_pluginiaguard'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($confirm && data_submitted()) {
    require_sesskey();
    if ($action === 'unlock') {
        session_manager::unlock($session);
        $message = get_string('unlocked', 'quizaccess_pluginiaguard');
    } else {
        session_manager::delete_sessions([$session]);
        session_deleted::create([
            'context' => $context,
            'objectid' => $session->id,
            'relateduserid' => $session->userid,
        ])->trigger();
        $message = get_string('deleted', 'quizaccess_pluginiaguard');
    }
    redirect($reporturl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$user = core_user::get_user($session->userid, '*', MUST_EXIST);
$question = get_string('confirm_' . $action, 'quizaccess_pluginiaguard', fullname($user));
$continue = new single_button(
    new moodle_url($url, ['confirm' => 1, 'sesskey' => sesskey()]),
    $action === 'unlock' ? get_string('unlock', 'quizaccess_pluginiaguard') : get_string('delete'),
    'post'
);

echo $OUTPUT->header();
echo $OUTPUT->confirm($question, $continue, $reporturl);
echo $OUTPUT->footer();
