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
 * Secure exam page: runs the checks, keeps camera and screen open and shows the attempt in a frame.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\quiz_settings;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\shell;

require(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('cmid', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);

$quizobj = quiz_settings::create_for_cmid($cm->id, $USER->id);
if (!$quizobj->is_preview_user()) {
    require_capability('mod/quiz:attempt', $context);
}
$viewurl = $quizobj->view_url();

$options = config::quiz_options($quizobj->get_quiz());
if (!$options['enabled'] || has_capability('quizaccess/pluginiaguard:exempt', $context, null, false)) {
    redirect($viewurl);
}

$PAGE->set_url('/mod/quiz/accessrule/pluginiaguard/launch.php', ['cmid' => $cm->id]);
$PAGE->set_pagelayout('secure');
$PAGE->set_cacheable(false);
$PAGE->set_title(format_string($quizobj->get_quiz()->name, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->add_body_class('pguard-shell');

// The quiz itself decides whether it can be taken now (dates, attempts left, a locked session and so on).
$messages = $quizobj->is_preview_user() ? [] : $quizobj->get_access_manager(time())->prevent_access();
if ($messages) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(format_string($quizobj->get_quiz()->name, true, ['context' => $context]));
    foreach ($messages as $message) {
        echo $OUTPUT->notification($message, \core\output\notification::NOTIFY_WARNING, false);
    }
    echo $OUTPUT->single_button($viewurl, get_string('shell_back', 'quizaccess_pluginiaguard'), 'get');
    echo $OUTPUT->footer();
    exit;
}

$PAGE->requires->js_call_amd('quizaccess_pluginiaguard/shell', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template(
    'quizaccess_pluginiaguard/shell',
    shell::template_data($quizobj, $options, $USER, $PAGE)
);
echo $OUTPUT->footer();
