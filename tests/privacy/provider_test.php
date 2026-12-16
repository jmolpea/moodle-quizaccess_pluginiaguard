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

namespace quizaccess_pluginiaguard\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\event_logger;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy API: what is declared, exported and deleted.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass First student. */
    private $first;

    /** @var \stdClass Second student. */
    private $second;

    /** @var \context_module Context of the first quiz. */
    private $context;

    /** @var \context_module Context of the second quiz. */
    private $othercontext;

    /** @var \stdClass[] Sessions created, by name. */
    private $sessions = [];

    /**
     * Two quizzes; the first student has sessions in both and the second student in the first one.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
        [$course, $quiz, , $this->context, $this->first] = $generator->create_protected_quiz(['camera' => 1]);
        [, $otherquiz, , $this->othercontext, $otherstudent] = $generator->create_protected_quiz(['camera' => 1]);
        $this->second = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $plan = [
            'first' => [$quiz->id, $this->first->id],
            'firstother' => [$otherquiz->id, $this->first->id],
            'second' => [$quiz->id, $this->second->id],
            'stranger' => [$otherquiz->id, $otherstudent->id],
        ];
        foreach ($plan as $name => [$quizid, $userid]) {
            $session = $generator->create_session(['quizid' => $quizid, 'userid' => $userid, 'state' => 'ended']);
            $generator->create_event($session, 'focus_lost', event_logger::VIOLATION);
            $generator->create_shot($session, 'camera', 1);
            $generator->create_review($session, ['status' => 1, 'verdict' => 'review', 'summary' => 'Opinion ' . $name]);
            $this->sessions[$name] = $session;
        }
    }

    /**
     * Number of stored files of the pictures of a context.
     *
     * @param \context $context The context
     * @return int
     */
    private function files_in(\context $context): int {
        return count(get_file_storage()->get_area_files($context->id, config::COMPONENT, config::FILEAREA, false, 'id', false));
    }

    /**
     * The three tables and the files are declared.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection(config::COMPONENT));
        $names = array_map(static fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertEqualsCanonicalizing(
            [config::TABLE_SESSIONS, config::TABLE_EVENTS, config::TABLE_SHOTS, config::TABLE_REVIEWS, 'core_files', 'aiservice'],
            $names
        );
    }

    /**
     * A user has data in the quizzes in which they had sessions.
     */
    public function test_get_contexts_for_userid(): void {
        $this->assertEqualsCanonicalizing(
            [$this->context->id, $this->othercontext->id],
            provider::get_contexts_for_userid($this->first->id)->get_contextids()
        );
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($this->second->id)->get_contextids());
    }

    /**
     * A quiz has data of the users who had sessions in it.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context, config::COMPONENT);
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->first->id, $this->second->id], $userlist->get_userids());
    }

    /**
     * The export contains the sessions of the user with their events and pictures, and nothing of other users.
     */
    public function test_export_user_data(): void {
        $contextlist = new approved_contextlist($this->first, config::COMPONENT, [$this->context->id]);
        provider::export_user_data($contextlist);

        $writer = writer::with_context($this->context);
        $subcontext = [
            get_string('pluginname', config::COMPONENT),
            get_string('sessionnumber', config::COMPONENT, $this->sessions['first']->id),
        ];
        $data = $writer->get_data($subcontext);
        $this->assertNotEmpty($data);
        $this->assertCount(1, $data->events);
        $this->assertSame('focus_lost', $data->events[0]->eventtype);
        $this->assertCount(1, $data->pictures);
        $this->assertNotEmpty($writer->get_files($subcontext));
        $this->assertSame('review', $data->aireview->verdict);
        $this->assertSame('Opinion first', $data->aireview->summary);

        $foreign = [
            get_string('pluginname', config::COMPONENT),
            get_string('sessionnumber', config::COMPONENT, $this->sessions['second']->id),
        ];
        $this->assertEmpty($writer->get_data($foreign));
    }

    /**
     * Deleting the data of one user in one quiz leaves the rest untouched.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $contextlist = new approved_contextlist($this->first, config::COMPONENT, [$this->context->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertFalse($DB->record_exists(config::TABLE_SESSIONS, ['id' => $this->sessions['first']->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_EVENTS, ['sessionid' => $this->sessions['first']->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_SHOTS, ['sessionid' => $this->sessions['first']->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_REVIEWS, ['sessionid' => $this->sessions['first']->id]));
        $this->assertTrue($DB->record_exists(config::TABLE_REVIEWS, ['sessionid' => $this->sessions['second']->id]));
        $this->assertTrue($DB->record_exists(config::TABLE_SESSIONS, ['id' => $this->sessions['second']->id]));
        $this->assertTrue($DB->record_exists(config::TABLE_SESSIONS, ['id' => $this->sessions['firstother']->id]));
        $this->assertSame(1, $this->files_in($this->context));
        $this->assertSame(2, $this->files_in($this->othercontext));
    }

    /**
     * Deleting the data of some users of a quiz leaves the other users of the quiz untouched.
     */
    public function test_delete_data_for_users(): void {
        global $DB;
        $userlist = new approved_userlist($this->context, config::COMPONENT, [$this->second->id]);
        provider::delete_data_for_users($userlist);

        $this->assertFalse($DB->record_exists(config::TABLE_SESSIONS, ['id' => $this->sessions['second']->id]));
        $this->assertTrue($DB->record_exists(config::TABLE_SESSIONS, ['id' => $this->sessions['first']->id]));
        $this->assertSame(1, $this->files_in($this->context));
    }

    /**
     * Deleting the data of a quiz deletes every session, event, picture and file of that quiz only.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);

        $this->assertSame(0, $DB->count_records(config::TABLE_SESSIONS, ['contextid' => $this->context->id]));
        $this->assertSame(2, $DB->count_records(config::TABLE_SESSIONS, ['contextid' => $this->othercontext->id]));
        $this->assertSame(2, $DB->count_records(config::TABLE_EVENTS));
        $this->assertSame(2, $DB->count_records(config::TABLE_SHOTS));
        $this->assertSame(0, $this->files_in($this->context));
        $this->assertSame(2, $this->files_in($this->othercontext));
    }
}
