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
 * Evidence of one protected session: summary, identity, timeline and pictures.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\event\session_viewed;
use quizaccess_pluginiaguard\local\access;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_view;

require(__DIR__ . '/../../../../config.php');

$id = required_param('id', PARAM_INT);
$all = optional_param('all', 0, PARAM_BOOL);

require_login(null, false);
$session = $DB->get_record(config::TABLE_SESSIONS, ['id' => $id], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($session->quizid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/pluginiaguard:viewreport', $context);
if (!access::can_view_user($cm, $context, (int) $session->userid)) {
    throw new required_capability_exception($context, 'quizaccess/pluginiaguard:viewreport', 'nopermissions', '');
}

$user = core_user::get_user($session->userid, '*', MUST_EXIST);
$title = get_string('sessiontitle', 'quizaccess_pluginiaguard', fullname($user));
$PAGE->set_url('/mod/quiz/accessrule/pluginiaguard/session.php', ['id' => $session->id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

session_viewed::create([
    'context' => $context,
    'objectid' => $session->id,
    'relateduserid' => $session->userid,
])->trigger();

$data = session_view::template_data($session, $user, $context, (bool) $all);
$data['reporturl'] = (new moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', ['cmid' => $cm->id]))->out(false);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->render_from_template('quizaccess_pluginiaguard/session', $data);
echo $OUTPUT->footer();
