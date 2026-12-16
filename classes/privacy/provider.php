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
 * Privacy API implementation.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

/**
 * Declares, exports and deletes the personal data that the plugin stores.
 *
 * Everything belongs to the user who takes the quiz and lives in the context of the quiz: the sessions, what
 * happened in them and the pictures of camera, screen and second camera. Nothing is sent outside the site.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the personal data stored.
     *
     * @param collection $collection The collection to add to
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(config::TABLE_SESSIONS, [
            'userid' => 'privacy:metadata:ses:userid',
            'attemptid' => 'privacy:metadata:ses:attemptid',
            'browser' => 'privacy:metadata:ses:browser',
            'ip' => 'privacy:metadata:ses:ip',
            'timecreated' => 'privacy:metadata:ses:timecreated',
            'timeended' => 'privacy:metadata:ses:timeended',
            'violations' => 'privacy:metadata:ses:violations',
            'score' => 'privacy:metadata:ses:score',
            'bot' => 'privacy:metadata:ses:bot',
            'stats' => 'privacy:metadata:ses:stats',
        ], 'privacy:metadata:ses');
        $collection->add_database_table(config::TABLE_EVENTS, [
            'eventtype' => 'privacy:metadata:evt:eventtype',
            'timecreated' => 'privacy:metadata:evt:timecreated',
            'questionid' => 'privacy:metadata:evt:questionid',
            'duration' => 'privacy:metadata:evt:duration',
            'payload' => 'privacy:metadata:evt:payload',
        ], 'privacy:metadata:evt');
        $collection->add_database_table(config::TABLE_SHOTS, [
            'kind' => 'privacy:metadata:shot:kind',
            'timecreated' => 'privacy:metadata:shot:timecreated',
            'faces' => 'privacy:metadata:shot:faces',
            'matchscore' => 'privacy:metadata:shot:matchscore',
        ], 'privacy:metadata:shot');
        $collection->add_database_table(config::TABLE_REVIEWS, [
            'verdict' => 'privacy:metadata:rev:verdict',
            'confidence' => 'privacy:metadata:rev:confidence',
            'summary' => 'privacy:metadata:rev:summary',
            'findings' => 'privacy:metadata:rev:findings',
            'model' => 'privacy:metadata:rev:model',
            'timemodified' => 'privacy:metadata:rev:timemodified',
        ], 'privacy:metadata:rev');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        // Only when the site switches on the review with AI and a teacher, or the daily task, sends a session.
        $collection->add_external_location_link('aiservice', [
            'events' => 'privacy:metadata:aiservice:events',
            'pictures' => 'privacy:metadata:aiservice:pictures',
        ], 'privacy:metadata:aiservice');
        return $collection;
    }

    /**
     * Contexts in which a user has data.
     *
     * @param int $userid User id
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT DISTINCT s.contextid
                  FROM {" . config::TABLE_SESSIONS . "} s
                 WHERE s.userid = :userid";
        $contextlist->add_from_sql($sql, ['userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist The list to add to
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT s.userid
                  FROM {" . config::TABLE_SESSIONS . "} s
                 WHERE s.contextid = :contextid";
        $userlist->add_from_sql('userid', $sql, ['contextid' => $context->id]);
    }

    /**
     * Exports the data of a user in the approved contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        $root = get_string('pluginname', config::COMPONENT);

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $sessions = $DB->get_records(
                config::TABLE_SESSIONS,
                ['contextid' => $context->id, 'userid' => $userid],
                'id ASC'
            );
            foreach ($sessions as $session) {
                $subcontext = [$root, get_string('sessionnumber', config::COMPONENT, $session->id)];
                $events = [];
                $records = $DB->get_records(config::TABLE_EVENTS, ['sessionid' => $session->id], 'timecreated ASC, id ASC');
                foreach ($records as $event) {
                    $events[] = (object) [
                        'eventtype' => $event->eventtype,
                        'timecreated' => transform::datetime($event->timecreated),
                        'questionid' => $event->questionid,
                        'duration' => $event->duration,
                        'payload' => $event->payload,
                    ];
                }
                $shots = [];
                $records = $DB->get_records(config::TABLE_SHOTS, ['sessionid' => $session->id], 'timecreated ASC, id ASC');
                foreach ($records as $shot) {
                    $shots[] = (object) [
                        'kind' => $shot->kind,
                        'timecreated' => transform::datetime($shot->timecreated),
                        'faces' => $shot->faces,
                        'matchscore' => $shot->matchscore,
                    ];
                    writer::with_context($context)->export_area_files(
                        $subcontext,
                        config::COMPONENT,
                        config::FILEAREA,
                        $shot->id
                    );
                }
                $review = $DB->get_record(config::TABLE_REVIEWS, ['sessionid' => $session->id]);
                writer::with_context($context)->export_data($subcontext, (object) [
                    'attemptid' => $session->attemptid,
                    'browser' => $session->browser,
                    'ip' => $session->ip,
                    'timecreated' => transform::datetime($session->timecreated),
                    'timeended' => $session->timeended ? transform::datetime($session->timeended) : null,
                    'violations' => $session->violations,
                    'score' => $session->score,
                    'bot' => $session->bot,
                    'stats' => $session->stats,
                    'events' => $events,
                    'pictures' => $shots,
                    'aireview' => !$review ? null : (object) [
                        'verdict' => $review->verdict,
                        'confidence' => $review->confidence,
                        'summary' => $review->summary,
                        'findings' => $review->findings,
                        'model' => $review->model,
                        'timemodified' => transform::datetime($review->timemodified),
                    ],
                ]);
            }
        }
    }

    /**
     * Deletes the data of every user in a context.
     *
     * @param \context $context The context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if (!$context instanceof \context_module) {
            return;
        }
        session_manager::delete_where(['contextid' => $context->id]);
    }

    /**
     * Deletes the data of a user in the approved contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module) {
                session_manager::delete_where(['contextid' => $context->id, 'userid' => $userid]);
            }
        }
    }

    /**
     * Deletes the data of several users in a context.
     *
     * @param approved_userlist $userlist Approved users
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            session_manager::delete_where(['contextid' => $context->id, 'userid' => $userid]);
        }
    }
}
