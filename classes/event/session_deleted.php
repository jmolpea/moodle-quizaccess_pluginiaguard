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
 * The evidence of a protected session was deleted.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\event;

/**
 * Someone deleted a protected session with its events and pictures.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_deleted extends session_base {
    /** @var string The session is deleted. */
    protected const CRUD = 'd';

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsessiondeleted', 'quizaccess_pluginiaguard');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' deleted the protected session with id '$this->objectid' " .
            "of the user with id '$this->relateduserid', with its events and pictures.";
    }

    /**
     * The session no longer exists: the event links to the report of the quiz.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/pluginiaguard/report.php', ['cmid' => $this->contextinstanceid]);
    }
}
