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
 * Who can see whose sessions.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

/**
 * Applies the group mode of the quiz to the reports: with separate groups, a teacher who cannot access all the
 * groups sees only the sessions of the members of their own groups.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Ids of the users whose sessions the current user can see in a quiz, or null when there is no restriction.
     *
     * @param \stdClass|\cm_info $cm Course module of the quiz
     * @param \context_module $context Context of the quiz
     * @return int[]|null
     */
    public static function visible_userids($cm, \context_module $context): ?array {
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS) {
            return null;
        }
        if (has_capability('moodle/site:accessallgroups', $context)) {
            return null;
        }
        $userids = [];
        foreach (groups_get_activity_allowed_groups($cm) as $group) {
            foreach (groups_get_members($group->id, 'u.id') as $member) {
                $userids[(int) $member->id] = (int) $member->id;
            }
        }
        return array_values($userids);
    }

    /**
     * SQL condition that restricts a query to the users whose sessions the current user can see.
     *
     * @param \stdClass|\cm_info $cm Course module of the quiz
     * @param \context_module $context Context of the quiz
     * @param string $field Field with the user id, with its table alias
     * @return array [SQL fragment starting with AND, or empty; params]
     */
    public static function visible_users_sql($cm, \context_module $context, string $field): array {
        global $DB;
        $userids = self::visible_userids($cm, $context);
        if ($userids === null) {
            return ['', []];
        }
        if (!$userids) {
            return [' AND 1 = 0', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'pguser');
        return [" AND $field $insql", $params];
    }

    /**
     * Whether the current user can see the sessions of one user in a quiz.
     *
     * @param \stdClass|\cm_info $cm Course module of the quiz
     * @param \context_module $context Context of the quiz
     * @param int $userid User who owns the sessions
     * @return bool
     */
    public static function can_view_user($cm, \context_module $context, int $userid): bool {
        if (!has_capability('quizaccess/pluginiaguard:viewreport', $context)) {
            return false;
        }
        $userids = self::visible_userids($cm, $context);
        return $userids === null || in_array($userid, $userids, true);
    }
}
