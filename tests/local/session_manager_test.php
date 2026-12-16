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

namespace quizaccess_pluginiaguard\local;

#[\PHPUnit\Framework\Attributes\CoversClass(session_manager::class)]
/**
 * Life cycle of the protected sessions.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\session_manager
 */
final class session_manager_test extends \advanced_testcase {
    /**
     * The generator of the plugin.
     *
     * @return \quizaccess_pluginiaguard_generator
     */
    private function plugin_generator(): \quizaccess_pluginiaguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
    }

    /**
     * A new session is in setup, stores only the hash of its secret and cannot serve the attempt yet.
     */
    public function test_create_stores_hash_and_starts_in_setup(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz(['aitrap' => 1]);
        $options = config::options_for_quiz((int) $quiz->id);

        [$session, $token, $sidetoken] = session_manager::create($quiz->id, $context->id, $student->id, false, 'X', $options);

        $this->assertSame(session_manager::SETUP, (int) $session->state);
        $this->assertNull($sidetoken);
        $this->assertSame(48, strlen($token));
        $this->assertSame(hash('sha256', $token), $session->tokenhash);
        $this->assertStringNotContainsString($token, json_encode($DB->get_record(config::TABLE_SESSIONS, ['id' => $session->id])));
        $this->assertMatchesRegularExpression('/^[a-z]{8}$/', $session->canary);
        $this->assertNull(session_manager::find_live($quiz->id, $student->id, null));
        $this->assertTrue($DB->record_exists(config::TABLE_EVENTS, ['sessionid' => $session->id, 'eventtype' => 'session_start']));
    }

    /**
     * The secret of a session finds it only for its own user.
     */
    public function test_token_is_bound_to_its_user(): void {
        $this->resetAfterTest();
        [, $quiz, , , $student] = $this->plugin_generator()->create_protected_quiz();
        $other = $this->getDataGenerator()->create_user();
        $session = $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);

        $this->assertEquals($session->id, session_manager::get_by_token($session->token, $student->id)->id);
        $this->assertNull(session_manager::get_by_token($session->token, $other->id));
        $this->assertNull(session_manager::get_by_token('', $student->id));
        $this->assertNull(session_manager::get_by_token('nosuchtoken', $student->id));
    }

    /**
     * A session becomes ready only when the pictures that the quiz asks for have arrived.
     */
    public function test_make_ready_needs_the_evidence(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['camera' => 1, 'screen' => 1]);
        $options = config::options_for_quiz((int) $quiz->id);
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'setup']);

        $this->assertSame(['identity', 'screen'], session_manager::missing_evidence($session, $options));
        $this->assertFalse(session_manager::make_ready($session, $options));

        $generator->create_shot($session, 'identity', 1);
        $this->assertFalse(session_manager::make_ready($session, $options));

        $generator->create_shot($session, 'screen');
        $this->assertTrue(session_manager::make_ready($session, $options));
        $this->assertSame(session_manager::READY, (int) $session->state);
        $this->assertNotNull(session_manager::find_live($quiz->id, $student->id, null));
    }

    /**
     * A session serves the attempt only while its signs of life are recent, and only its own attempt once bound.
     */
    public function test_find_live_respects_grace_and_attempt(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        $now = time();
        $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
            'timelastbeat' => $now,
        ]);

        $this->assertNotNull(session_manager::find_live($quiz->id, $student->id, null, $now));
        $this->assertNotNull(session_manager::find_live($quiz->id, $student->id, 77, $now));
        $this->assertNull(session_manager::find_live($quiz->id, $student->id, null, $now + config::heartbeat_grace() + 1));

        $this->assertTrue(session_manager::bind_attempt($quiz->id, $student->id, 77));
        $this->assertNotNull(session_manager::find_live($quiz->id, $student->id, 77, $now));
        $this->assertNull(session_manager::find_live($quiz->id, $student->id, 78, $now));
        $this->assertNull(session_manager::find_live($quiz->id, $student->id, null, $now));
        $this->assertFalse(session_manager::bind_attempt($quiz->id, $student->id, 78));
    }

    /**
     * A long silence is stored as a violation when the page reports again.
     */
    public function test_touch_records_gaps(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        $now = time();
        $session = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'timelastbeat' => $now - 1000,
        ]);

        session_manager::touch($session, $now);
        $this->assertSame(1, (int) $session->violations);
        $this->assertSame($now, (int) $DB->get_field(config::TABLE_SESSIONS, 'timelastbeat', ['id' => $session->id]));
        $this->assertTrue($DB->record_exists(config::TABLE_EVENTS, ['sessionid' => $session->id, 'eventtype' => 'heartbeat_gap']));

        session_manager::touch($session, $now + 10);
        $this->assertSame(1, (int) $session->violations);
    }

    /**
     * Starting again ends the session that was open.
     */
    public function test_create_replaces_open_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , $context, $student] = $generator->create_protected_quiz();
        $old = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);

        session_manager::create($quiz->id, $context->id, $student->id, false, 'X', config::options_for_quiz((int) $quiz->id));

        $old = $DB->get_record(config::TABLE_SESSIONS, ['id' => $old->id]);
        $this->assertSame(session_manager::ENDED, (int) $old->state);
        $this->assertSame('replaced', $old->endreason);
        $this->assertNotNull($old->score);
    }

    /**
     * A locked session stops its user until it is unlocked.
     */
    public function test_lock_and_unlock(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);
        $sink = $this->redirectEvents();

        session_manager::lock($session);
        $this->assertTrue(session_manager::is_locked($quiz->id, $student->id));
        $this->assertNull(session_manager::find_live($quiz->id, $student->id, null));

        session_manager::unlock($session);
        $this->assertFalse(session_manager::is_locked($quiz->id, $student->id));
        $this->assertSame(session_manager::ENDED, (int) $session->state);

        $names = array_map(static fn($event) => $event->eventname, $sink->get_events());
        $this->assertContains('\quizaccess_pluginiaguard\event\session_locked', $names);
        $this->assertContains('\quizaccess_pluginiaguard\event\session_unlocked', $names);
    }

    /**
     * The scheduled task closes the sessions that stopped answering and deletes the old ones with their files.
     */
    public function test_cleanup_task(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , $context, $student] = $generator->create_protected_quiz();
        $now = time();
        $stale = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'timelastbeat' => $now - 2 * HOURSECS,
        ]);
        $fresh = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);
        $old = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ended',
            'timecreated' => $now - 200 * DAYSECS,
        ]);
        $generator->create_shot($old, 'camera', 1);
        $fs = get_file_storage();
        $this->assertCount(1, $fs->get_area_files($context->id, config::COMPONENT, config::FILEAREA, false, 'id', false));

        $this->expectOutputRegex('/1 sessions closed, 1 old pictures deleted, 1 old sessions deleted/');
        (new \quizaccess_pluginiaguard\task\cleanup())->execute();

        $this->assertSame(session_manager::ABANDONED, (int) $DB->get_field(config::TABLE_SESSIONS, 'state', ['id' => $stale->id]));
        $this->assertSame(session_manager::ACTIVE, (int) $DB->get_field(config::TABLE_SESSIONS, 'state', ['id' => $fresh->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_SESSIONS, ['id' => $old->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_SHOTS, ['sessionid' => $old->id]));
        $this->assertCount(0, $fs->get_area_files($context->id, config::COMPONENT, config::FILEAREA, false, 'id', false));
    }

    /**
     * With retention at zero nothing is deleted.
     */
    public function test_purge_respects_zero_retention(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        set_config('retentiondays', 0, config::COMPONENT);
        $old = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ended',
            'timecreated' => time() - 900 * DAYSECS,
        ]);

        $this->assertSame(0, session_manager::purge_old());
        $this->assertTrue($DB->record_exists(config::TABLE_SESSIONS, ['id' => $old->id]));
    }

    /**
     * A page loaded directly in a tab is told apart from one loaded in a frame.
     */
    public function test_outside_frame(): void {
        $this->assertFalse(session_manager::outside_frame());
        try {
            $_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
            $this->assertTrue(session_manager::outside_frame());
            $_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
            $this->assertFalse(session_manager::outside_frame());
        } finally {
            unset($_SERVER['HTTP_SEC_FETCH_DEST']);
        }
    }
}
