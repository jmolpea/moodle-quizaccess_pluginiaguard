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
 * Report with the protected sessions of a quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\event\report_viewed;
use quizaccess_pluginiaguard\table\sessions_table;

require(__DIR__ . '/../../../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/pluginiaguard:viewreport', $context);
$canexport = has_capability('quizaccess/pluginiaguard:exportreport', $context);
if ($download !== '') {
    require_capability('quizaccess/pluginiaguard:exportreport', $context);
}

$url = new moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', ['cmid' => $cm->id]);
$quizname = format_string($cm->name, true, ['context' => $context]);
$title = get_string('reporttitle', 'quizaccess_pluginiaguard', $quizname);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$table = new sessions_table('quizaccess-pluginiaguard-sessions', $cm, $context, $url);
$table->is_downloadable($canexport);
$table->show_download_buttons_at([TABLE_P_BOTTOM]);
$table->is_downloading($download, 'examguard-' . $cm->id, $quizname);
$table->setup_report();

report_viewed::create([
    'context' => $context,
    'other' => ['view' => $table->is_downloading() ? 'export' : 'report'],
])->trigger();

if ($table->is_downloading()) {
    $table->out(0, false);
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->render_from_template('quizaccess_pluginiaguard/report_nav', [
    'liveurl' => (new moodle_url('/mod/quiz/accessrule/pluginiaguard/live.php', ['cmid' => $cm->id]))->out(false),
    'quizurl' => (new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false),
    'manual' => \quizaccess_pluginiaguard\manual::link(),
]);
$table->out(25, false);
if ($table->can_review()) {
    echo $OUTPUT->render_from_template('quizaccess_pluginiaguard/review_form', [
        'formid' => sessions_table::REVIEW_FORM,
        'action' => (new moodle_url('/mod/quiz/accessrule/pluginiaguard/review.php'))->out(false),
        'cmid' => $cm->id,
    ]);
    $PAGE->requires->js_call_amd('quizaccess_pluginiaguard/report', 'init', [sessions_table::REVIEW_FORM]);
}
echo $OUTPUT->footer();
