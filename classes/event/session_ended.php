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
 * A protected session ended.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\event;

/**
 * A protected session ended, by the user, by the end of the attempt or by the scheduled task.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_ended extends session_base {
    /** @var string The session is updated. */
    protected const CRUD = 'u';

    /** @var int Educational level of the event. */
    protected const EDULEVEL = self::LEVEL_PARTICIPATING;

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsessionended', 'quizaccess_pluginiaguard');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        $reason = $this->other['reason'] ?? '';
        return "The protected session with id '$this->objectid' of the user with id '$this->relateduserid' " .
            "ended with the reason '$reason'.";
    }
}
