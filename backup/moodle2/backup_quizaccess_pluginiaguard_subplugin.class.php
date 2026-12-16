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
 * Backup of the options of Pluginia Exam Guard of a quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/backup_mod_quiz_access_subplugin.class.php');

/**
 * Adds the options of the plugin to the backup of a quiz. Sessions and evidence are never copied.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_quizaccess_pluginiaguard_subplugin extends backup_mod_quiz_access_subplugin {
    /**
     * Describes the data stored for each quiz.
     *
     * @return backup_subplugin_element
     */
    protected function define_quiz_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $subplugin->add_child($wrapper);

        $settings = new backup_nested_element('quizaccess_pluginiaguard', null, [
            'enabled', 'lockdown', 'blockscreens', 'camera', 'screen', 'facecheck', 'facematch', 'sidecam', 'aitrap',
            'watermark', 'showwarnings', 'maxviolations', 'gaze', 'micro', 'objects', 'aireview',
        ]);
        $wrapper->add_child($settings);
        $settings->set_source_table('quizaccess_pluginiaguard', ['quizid' => backup::VAR_ACTIVITYID]);

        return $subplugin;
    }
}
