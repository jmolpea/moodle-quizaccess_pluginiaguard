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
 * Sends the sessions that a teacher chose to the AI service of the site, after asking for confirmation.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\event\review_requested;
use quizaccess_pluginiaguard\local\access;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\reviewer;
use quizaccess_pluginiaguard\task\process_reviews;

require(__DIR__ . '/../../../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$sessionids = optional_param_array('sessionids', [], PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/pluginiaguard:viewreport', $context);
require_capability('quizaccess/pluginiaguard:aireview', $context);

$component = 'quizaccess_pluginiaguard';
$reporturl = new moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', ['cmid' => $cm->id]);
$url = new moodle_url('/mod/quiz/accessrule/pluginiaguard/review.php', ['cmid' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('aireview', $component));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$options = config::options_for_quiz((int) $cm->instance);
if ($options['aireview'] === config::AI_OFF) {
    redirect($reporturl, get_string('aireview_off', $component), null, \core\output\notification::NOTIFY_WARNING);
}

// Only sessions of this quiz, of students that this teacher may see, and that are no longer being taken.
$sessions = [];
if ($sessionids) {
    [$insql, $params] = $DB->get_in_or_equal(array_slice(array_unique($sessionids), 0, 1000), SQL_PARAMS_NAMED);
    [$statesql, $stateparams] = $DB->get_in_or_equal(reviewer::REVIEWABLE, SQL_PARAMS_NAMED, 'state');
    $params += $stateparams + ['quizid' => $cm->instance];
    $records = $DB->get_records_select(
        config::TABLE_SESSIONS,
        "id $insql AND quizid = :quizid AND state $statesql",
        $params,
        'id ASC',
        'id, userid'
    );
    foreach ($records as $record) {
        if (access::can_view_user($cm, $context, (int) $record->userid)) {
            $sessions[(int) $record->id] = $record;
        }
    }
}
if (!$sessions) {
    redirect($reporturl, get_string('aireview_none', $component), null, \core\output\notification::NOTIFY_WARNING);
}

if ($confirm && data_submitted()) {
    require_sesskey();
    $queued = reviewer::queue(array_keys($sessions), current_language());
    foreach ($sessions as $session) {
        review_requested::create([
            'context' => $context,
            'objectid' => $session->id,
            'relateduserid' => $session->userid,
        ])->trigger();
    }
    process_reviews::schedule();
    redirect(
        $reporturl,
        get_string('aireview_queued', $component, $queued),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$params = ['cmid' => $cm->id, 'confirm' => 1, 'sesskey' => sesskey()];
foreach (array_keys($sessions) as $index => $sessionid) {
    $params["sessionids[$index]"] = $sessionid;
}
$continue = new single_button(new moodle_url($url, $params), get_string('aireview_send', $component), 'post');
$question = get_string('aireview_confirm', $component, (object) [
    'count' => count($sessions),
    'images' => config::ai_images(),
    'model' => s(config::ai_model()),
]);

echo $OUTPUT->header();
echo $OUTPUT->confirm($question, $continue, $reporturl);
echo $OUTPUT->footer();
