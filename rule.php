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
 * Quiz access rule of Pluginia Exam Guard.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\form\preflight_check_form;
use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;
use quizaccess_pluginiaguard\manual;

/**
 * Serves the attempt pages of a protected quiz only inside the secure exam page and while its session is alive.
 *
 * The secure exam page (launch.php) runs the checks, keeps camera and screen open and loads the attempt in a
 * frame. Outside that page, the pre-flight check never passes, and a session that stops giving signs of life makes
 * the quiz ask for the check again.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_pluginiaguard extends access_rule_base {
    /**
     * Returns the rule if the quiz is protected and the user is not exempt.
     *
     * @param quiz_settings $quizobj The quiz
     * @param int $timenow Current time
     * @param bool $canignoretimelimits Whether the user can ignore time limits
     * @return self|null
     */
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        if (empty($quizobj->get_quiz()->pluginiaguard_enabled)) {
            return null;
        }
        if (has_capability('quizaccess/pluginiaguard:exempt', $quizobj->get_context(), null, false)) {
            return null;
        }
        return new self($quizobj, $timenow);
    }

    /**
     * Address of the secure exam page of the quiz.
     *
     * @return moodle_url
     */
    protected function launch_url(): moodle_url {
        return new moodle_url('/mod/quiz/accessrule/pluginiaguard/launch.php', ['cmid' => $this->quizobj->get_cmid()]);
    }

    /**
     * Information shown on the quiz page.
     *
     * @return string[]
     */
    public function description() {
        $messages = [get_string('ruledescription', 'quizaccess_pluginiaguard')];
        $context = $this->quizobj->get_context();
        if (has_capability('quizaccess/pluginiaguard:viewreport', $context)) {
            $params = ['cmid' => $this->quizobj->get_cmid()];
            $links = [
                html_writer::link(
                    new moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', $params),
                    get_string('reportlink', 'quizaccess_pluginiaguard')
                ),
                html_writer::link(
                    new moodle_url('/mod/quiz/accessrule/pluginiaguard/live.php', $params),
                    get_string('livelink', 'quizaccess_pluginiaguard')
                ),
            ];
            $messages[] = implode(' · ', $links);
        }
        return $messages;
    }

    /**
     * Stops the user while their last session is locked.
     *
     * @return string|false
     */
    public function prevent_access() {
        global $USER;
        if (session_manager::is_locked((int) $this->quiz->id, (int) $USER->id)) {
            return get_string('sessionlocked', 'quizaccess_pluginiaguard');
        }
        return false;
    }

    /**
     * The check is needed whenever the user has no live session that serves this attempt.
     *
     * @param int|null $attemptid Attempt id, or null for a new attempt
     * @return bool
     */
    public function is_preflight_check_required($attemptid) {
        global $USER;
        if (session_manager::outside_frame()) {
            return true;
        }
        $attemptid = $attemptid ? (int) $attemptid : null;
        $session = session_manager::find_live((int) $this->quiz->id, (int) $USER->id, $attemptid);
        if (!$session) {
            return true;
        }
        if ($attemptid && empty($session->attemptid)) {
            // The user goes on with an attempt that already existed: the waiting session becomes its session.
            session_manager::bind_session($session, $attemptid);
        }
        return false;
    }

    /**
     * Adds to the pre-flight form the notice with the button that opens the secure exam page, and the field in
     * which that page writes the secret of its session.
     *
     * @param preflight_check_form $quizform The form
     * @param MoodleQuickForm $mform The wrapped form
     * @param int|null $attemptid Attempt id, or null for a new attempt
     * @return void
     */
    public function add_preflight_check_form_fields(preflight_check_form $quizform, MoodleQuickForm $mform, $attemptid) {
        global $OUTPUT, $PAGE;

        $mform->addElement('header', 'pluginiaguardheader', get_string('pluginname', 'quizaccess_pluginiaguard'));
        $notice = $OUTPUT->render_from_template('quizaccess_pluginiaguard/preflight_notice', [
            'launchurl' => $this->launch_url()->out(false),
        ]);
        $mform->addElement('static', 'pluginiaguardnotice', '', $notice);
        $mform->addElement('hidden', 'pluginiaguardtoken', '');
        $mform->setType('pluginiaguardtoken', PARAM_ALPHANUM);

        $PAGE->requires->js_call_amd('quizaccess_pluginiaguard/inframe', 'preflight');
    }

    /**
     * The check passes only with the secret of a live session of this user in this quiz.
     *
     * @param array $data Submitted data
     * @param array $files Submitted files
     * @param array $errors Errors so far
     * @param int|null $attemptid Attempt id, or null for a new attempt
     * @return array Errors
     */
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        global $USER;
        $token = clean_param($data['pluginiaguardtoken'] ?? '', PARAM_ALPHANUM);
        $session = session_manager::get_by_token($token, (int) $USER->id);
        $valid = $session
            && !session_manager::outside_frame()
            && (int) $session->quizid === (int) $this->quiz->id
            && session_manager::is_live($session)
            && (empty($session->attemptid) || (int) $session->attemptid === (int) $attemptid);
        if (!$valid) {
            $errors['pluginiaguardnotice'] = get_string('preflightinvalid', 'quizaccess_pluginiaguard');
        }
        return $errors;
    }

    /**
     * When the check passes for an attempt that already exists, the waiting session becomes its session.
     *
     * A new attempt does not exist yet at this point: its session is bound when the attempt is created.
     *
     * @param int|null $attemptid Attempt id, or null for a new attempt
     * @return void
     */
    public function notify_preflight_check_passed($attemptid) {
        global $USER;
        if ($attemptid) {
            session_manager::bind_attempt((int) $this->quiz->id, (int) $USER->id, (int) $attemptid);
        }
    }

    /**
     * Makes every attempt page check that it is shown inside the secure exam page.
     *
     * The page stays hidden until its script confirms it; outside the secure page it goes there. The review of a
     * finished attempt is not protected.
     *
     * @param moodle_page $page The attempt page
     * @return void
     */
    public function setup_attempt_page($page) {
        if ($page->has_set_url() && substr($page->url->get_path(), -11) === '/review.php') {
            return;
        }
        $page->add_body_class('pguard-pending');
        $page->requires->js_call_amd('quizaccess_pluginiaguard/inframe', 'guard', [$this->launch_url()->out(false)]);
    }

    /**
     * Adds the options of the plugin to the quiz form.
     *
     * @param mod_quiz_mod_form $quizform The quiz form
     * @param MoodleQuickForm $mform The wrapped form
     * @return void
     */
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        $component = 'quizaccess_pluginiaguard';
        $prefix = 'pluginiaguard_';

        $mform->addElement('selectyesno', $prefix . 'enabled', get_string('setting_enabled', $component));
        $mform->addHelpButton($prefix . 'enabled', 'setting_enabled', $component);
        $mform->setDefault($prefix . 'enabled', 0);

        $notice = manual::notice();
        if ($notice !== '') {
            $mform->addElement('static', $prefix . 'manual', '', $notice);
            $mform->hideIf($prefix . 'manual', $prefix . 'enabled', 'eq', 0);
        }

        $defaults = ['lockdown' => 1, 'blockscreens' => 1, 'showwarnings' => 1];
        foreach (config::OPTIONS as $name) {
            if ($name === 'facematch' && !config::facematch_allowed()) {
                continue;
            }
            $mform->addElement('advcheckbox', $prefix . $name, get_string('setting_' . $name, $component));
            $mform->addHelpButton($prefix . $name, 'setting_' . $name, $component);
            $mform->setDefault($prefix . $name, $defaults[$name] ?? 0);
            $mform->hideIf($prefix . $name, $prefix . 'enabled', 'eq', 0);
        }
        foreach (['facecheck', 'gaze', 'objects'] as $name) {
            $mform->disabledIf($prefix . $name, $prefix . 'camera');
        }
        if (config::facematch_allowed()) {
            $mform->disabledIf($prefix . 'facematch', $prefix . 'camera');
        }

        $mform->addElement('text', $prefix . 'maxviolations', get_string('setting_maxviolations', $component), ['size' => 4]);
        $mform->setType($prefix . 'maxviolations', PARAM_INT);
        $mform->addHelpButton($prefix . 'maxviolations', 'setting_maxviolations', $component);
        $mform->setDefault($prefix . 'maxviolations', 0);
        $mform->hideIf($prefix . 'maxviolations', $prefix . 'enabled', 'eq', 0);

        // The review with AI appears only when the site has switched it on and given what the service needs.
        if (config::ai_ready()) {
            $mform->addElement('select', $prefix . 'aireview', get_string('setting_aireview', $component), [
                config::AI_OFF => get_string('setting_aireview_off', $component),
                config::AI_MANUAL => get_string('setting_aireview_manual', $component),
                config::AI_DAILY_ALERTS => get_string('setting_aireview_alerts', $component),
                config::AI_DAILY_ALL => get_string('setting_aireview_all', $component),
            ]);
            $mform->setType($prefix . 'aireview', PARAM_INT);
            $mform->addHelpButton($prefix . 'aireview', 'setting_aireview', $component);
            $mform->setDefault($prefix . 'aireview', config::AI_OFF);
            $mform->hideIf($prefix . 'aireview', $prefix . 'enabled', 'eq', 0);
        }
    }

    /**
     * Checks the options of the plugin in the quiz form.
     *
     * @param array $errors Errors so far
     * @param array $data Submitted data
     * @param array $files Submitted files
     * @param mod_quiz_mod_form $quizform The quiz form
     * @return array Errors
     */
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        $max = (int) ($data['pluginiaguard_maxviolations'] ?? 0);
        if (!empty($data['pluginiaguard_enabled']) && ($max < 0 || $max > 9999)) {
            $errors['pluginiaguard_maxviolations'] = get_string('errormaxviolations', 'quizaccess_pluginiaguard');
        }
        return $errors;
    }

    /**
     * Saves the options of the plugin when the quiz form is saved.
     *
     * @param stdClass $quiz Data of the quiz form, with the id of the quiz
     * @return void
     */
    public static function save_settings($quiz) {
        global $DB;
        $existing = $DB->get_record(config::TABLE_SETTINGS, ['quizid' => $quiz->id]);
        if (empty($quiz->pluginiaguard_enabled)) {
            if ($existing) {
                $DB->delete_records(config::TABLE_SETTINGS, ['id' => $existing->id]);
            }
            return;
        }
        $record = $existing ?: new stdClass();
        $record->quizid = $quiz->id;
        $record->enabled = 1;
        foreach (config::OPTIONS as $name) {
            $record->{$name} = empty($quiz->{'pluginiaguard_' . $name}) ? 0 : 1;
        }
        if (!config::facematch_allowed()) {
            $record->facematch = 0;
        }
        $record->maxviolations = max(0, min(9999, (int) ($quiz->pluginiaguard_maxviolations ?? 0)));
        if (config::ai_ready()) {
            $mode = (int) ($quiz->pluginiaguard_aireview ?? config::AI_OFF);
            $record->aireview = max(config::AI_OFF, min(config::AI_DAILY_ALL, $mode));
        }
        $record->timemodified = time();
        if ($existing) {
            $DB->update_record(config::TABLE_SETTINGS, $record);
        } else {
            $DB->insert_record(config::TABLE_SETTINGS, $record);
        }
    }

    /**
     * Deletes the options and the evidence of a quiz that is being deleted.
     *
     * @param stdClass $quiz The quiz
     * @return void
     */
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records(config::TABLE_SETTINGS, ['quizid' => $quiz->id]);
        session_manager::delete_where(['quizid' => $quiz->id]);
    }

    /**
     * SQL that loads the options of the plugin together with the quiz.
     *
     * @param int $quizid Quiz id
     * @return array [fields, joins, params]
     */
    public static function get_settings_sql($quizid) {
        $fields = [
            'pguard.enabled AS pluginiaguard_enabled',
            'pguard.maxviolations AS pluginiaguard_maxviolations',
            'pguard.aireview AS pluginiaguard_aireview',
        ];
        foreach (config::OPTIONS as $name) {
            $fields[] = "pguard.$name AS pluginiaguard_$name";
        }
        return [
            implode(', ', $fields),
            'LEFT JOIN {' . config::TABLE_SETTINGS . '} pguard ON pguard.quizid = quiz.id',
            [],
        ];
    }
}
