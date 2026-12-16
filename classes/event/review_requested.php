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

namespace quizaccess_pluginiaguard\event;

/**
 * Someone asked the AI service of the site to review a protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_requested extends session_base {
    /** @var string The session gets a review. */
    protected const CRUD = 'u';

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreviewrequested', 'quizaccess_pluginiaguard');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' asked for a review with AI of the protected session with id " .
            "'$this->objectid' of the user with id '$this->relateduserid'.";
    }
}
