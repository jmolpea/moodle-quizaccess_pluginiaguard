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
 * Web service functions of the plugin. All of them are used only from its own pages.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_pluginiaguard_start_session' => [
        'classname' => 'quizaccess_pluginiaguard\external\start_session',
        'description' => 'Starts a protected session of the current user in a quiz.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_pluginiaguard_sync' => [
        'classname' => 'quizaccess_pluginiaguard\external\sync',
        'description' => 'Keeps a protected session alive and stores what happened since the last call.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_pluginiaguard_upload_capture' => [
        'classname' => 'quizaccess_pluginiaguard\external\upload_capture',
        'description' => 'Stores one picture of a protected session.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_pluginiaguard_end_session' => [
        'classname' => 'quizaccess_pluginiaguard\external\end_session',
        'description' => 'Ends a protected session of the current user.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_pluginiaguard_get_live_sessions' => [
        'classname' => 'quizaccess_pluginiaguard\external\get_live_sessions',
        'description' => 'Returns the sessions of a quiz that are open now.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'quizaccess/pluginiaguard:viewreport',
    ],
];
