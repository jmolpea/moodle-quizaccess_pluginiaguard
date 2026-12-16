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
 * Base of the events about one protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\event;

/**
 * Base of the events about one protected session.
 *
 * The object is the session, the related user is the user who takes the quiz and the context is the quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class session_base extends \core\event\base {
    /** @var string What the event does to the session: c, r, u or d. */
    protected const CRUD = 'r';

    /** @var int Educational level of the event. */
    protected const EDULEVEL = self::LEVEL_TEACHING;

    /**
     * Sets the fixed data of the event.
     *
     * @return void
     */
    protected function init() {
        $this->data['objecttable'] = 'quizaccess_pluginiaguard_ses';
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = static::EDULEVEL;
    }

    /**
     * Page that shows the session.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/pluginiaguard/session.php', ['id' => $this->objectid]);
    }

    /**
     * The sessions are not copied by backup and restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_pluginiaguard_ses', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Nothing in the extra data needs mapping on restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
