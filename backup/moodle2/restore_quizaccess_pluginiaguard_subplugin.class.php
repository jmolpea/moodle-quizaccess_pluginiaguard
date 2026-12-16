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
 * Restore of the options of Pluginia Exam Guard of a quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

/**
 * Restores the options of the plugin of a quiz from a backup.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_quizaccess_pluginiaguard_subplugin extends restore_mod_quiz_access_subplugin {
    /**
     * Describes where the data of each quiz is in the backup.
     *
     * @return restore_path_element[]
     */
    protected function define_quiz_subplugin_structure() {
        $path = $this->get_pathfor('/quizaccess_pluginiaguard');
        return [new restore_path_element('quizaccess_pluginiaguard', $path)];
    }

    /**
     * Stores the options of one quiz.
     *
     * @param array $data Data read from the backup
     * @return void
     */
    public function process_quizaccess_pluginiaguard($data) {
        global $DB;
        $names = [
            'enabled', 'lockdown', 'blockscreens', 'camera', 'screen', 'facecheck', 'facematch', 'sidecam', 'aitrap',
            'watermark', 'showwarnings', 'gaze', 'micro', 'objects',
        ];
        $data = (object) $data;
        $record = new stdClass();
        $record->quizid = $this->get_new_parentid('quiz');
        foreach ($names as $name) {
            $record->{$name} = empty($data->{$name}) ? 0 : 1;
        }
        $record->maxviolations = max(0, min(9999, (int) ($data->maxviolations ?? 0)));
        $record->aireview = max(0, min(3, (int) ($data->aireview ?? 0)));
        $record->timemodified = time();
        if (!$DB->record_exists('quizaccess_pluginiaguard', ['quizid' => $record->quizid])) {
            $DB->insert_record('quizaccess_pluginiaguard', $record);
        }
    }
}
