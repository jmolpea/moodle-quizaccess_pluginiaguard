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
 * Behat data generator of Pluginia Exam Guard.
 *
 * @package    quizaccess_pluginiaguard
 * @category   test
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quizaccess_pluginiaguard_generator extends behat_generator_base {
    /**
     * What a feature file can create: the following "quizaccess_pluginiaguard > sessions" exist, with the columns
     * quiz (its name), user (the username), state (setup, ready, active, ended, abandoned or locked), violations and
     * events (types of event separated by commas).
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'sessions' => [
                'singular' => 'session',
                'datagenerator' => 'session',
                'required' => ['quiz', 'user'],
                'switchids' => ['quiz' => 'quizid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Id of a quiz from its name.
     *
     * @param string $name Name of the quiz
     * @return int
     */
    protected function get_quiz_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('quiz', 'id', ['name' => $name], MUST_EXIST);
    }
}
