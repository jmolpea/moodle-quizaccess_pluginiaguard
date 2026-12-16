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
 * Live panel: the protected sessions of a quiz that are open now.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\event\report_viewed;

require(__DIR__ . '/../../../../config.php');

$cmid = required_param('cmid', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/pluginiaguard:viewreport', $context);

$quizname = format_string($cm->name, true, ['context' => $context]);
$title = get_string('livetitle', 'quizaccess_pluginiaguard', $quizname);
$PAGE->set_url('/mod/quiz/accessrule/pluginiaguard/live.php', ['cmid' => $cm->id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->requires->js_call_amd('quizaccess_pluginiaguard/live', 'init', [(int) $cm->id]);

report_viewed::create(['context' => $context, 'other' => ['view' => 'live']])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->render_from_template('quizaccess_pluginiaguard/live', [
    'reporturl' => (new moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', ['cmid' => $cm->id]))->out(false),
]);
echo $OUTPUT->footer();
