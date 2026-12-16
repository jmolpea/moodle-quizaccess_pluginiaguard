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
 * Upgrade steps of Pluginia Exam Guard.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Brings the database of the plugin up to date.
 *
 * @param int $oldversion Version installed before the upgrade
 * @return bool
 */
function xmldb_quizaccess_pluginiaguard_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121700) {
        // Options of each quiz: looking away, voices, phone or second person, and review with AI.
        $table = new xmldb_table('quizaccess_pluginiaguard');
        $fields = [
            new xmldb_field('gaze', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'maxviolations'),
            new xmldb_field('micro', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'gaze'),
            new xmldb_field('objects', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'micro'),
            new xmldb_field('aireview', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'objects'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // Second trap word of a session: the one drawn as a picture, for assistants that read the screen.
        $table = new xmldb_table('quizaccess_pluginiaguard_ses');
        $field = new xmldb_field('canaryimage', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'canary');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Reviews of sessions by the AI service that the site configured.
        $table = new xmldb_table('quizaccess_pluginiaguard_rev');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('verdict', XMLDB_TYPE_CHAR, '15', null, null, null, null);
        $table->add_field('confidence', XMLDB_TYPE_INTEGER, '3', null, null, null, null);
        $table->add_field('summary', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('findings', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('model', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('images', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tokensin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tokensout', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('error', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('lang', XMLDB_TYPE_CHAR, '30', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sessionid', XMLDB_KEY_FOREIGN_UNIQUE, ['sessionid'], 'quizaccess_pluginiaguard_ses', ['id']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121700, 'quizaccess', 'pluginiaguard');
    }

    if ($oldversion < 2026121701) {
        // The AI services now have a name each (OpenAI, Gemini, DeepSeek) with their own address and model, and
        // "another service" is the one that uses the address written by the site. What the site had keeps working.
        $component = 'quizaccess_pluginiaguard';
        $endpoint = rtrim(trim((string) get_config($component, 'aiendpoint')), '/');
        if ($endpoint === 'https://api.openai.com/v1') {
            set_config('aiendpoint', '', $component);
        } else if ($endpoint !== '' && get_config($component, 'aiprovider') === 'openai') {
            set_config('aiprovider', 'custom', $component);
        }
        // The model that used to be written by default is now the one used when the field is empty.
        $olddefault = trim((string) get_config($component, 'aimodel')) === 'claude-opus-5-5';
        if ($olddefault && get_config($component, 'aiprovider') !== 'custom') {
            set_config('aimodel', '', $component);
        }

        upgrade_plugin_savepoint(true, 2026121701, 'quizaccess', 'pluginiaguard');
    }

    return true;
}
