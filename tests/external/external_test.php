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

namespace quizaccess_pluginiaguard\external;

use core_external\external_api;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

#[\PHPUnit\Framework\Attributes\CoversClass(start_session::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(upload_capture::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(end_session::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_live_sessions::class)]
/**
 * The web services that the secure exam page and the live panel call.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\external\start_session
 * @covers     \quizaccess_pluginiaguard\external\sync
 * @covers     \quizaccess_pluginiaguard\external\upload_capture
 * @covers     \quizaccess_pluginiaguard\external\end_session
 * @covers     \quizaccess_pluginiaguard\external\get_live_sessions
 */
final class external_test extends \advanced_testcase {
    /**
     * The generator of the plugin.
     *
     * @return \quizaccess_pluginiaguard_generator
     */
    private function plugin_generator(): \quizaccess_pluginiaguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
    }

    /**
     * A picture as the browser sends it: base64 in lines of 64 characters.
     *
     * @param string|null $binary What to send, or null for a valid picture
     * @return string
     */
    private function image(?string $binary = null): string {
        return rtrim(chunk_split(base64_encode($binary ?? $this->plugin_generator()->jpeg()), 64, "\n"));
    }

    /**
     * Starts a session through the web service, as the current user.
     *
     * @param int $cmid Course module id of the quiz
     * @return array The cleaned answer
     */
    private function start(int $cmid): array {
        return external_api::clean_returnvalue(start_session::execute_returns(), start_session::execute($cmid, 'Chrome'));
    }

    /**
     * Sends a sign of life through the web service, as the current user.
     *
     * @param string $token Secret of the session
     * @param bool $ready Whether the checks are complete
     * @param array $events Events to store
     * @return array The cleaned answer
     */
    private function sync(string $token, bool $ready = false, array $events = []): array {
        return external_api::clean_returnvalue(sync::execute_returns(), sync::execute($token, $ready, $events));
    }

    /**
     * The whole path of a student: start, pictures, ready, events and end.
     */
    public function test_full_session(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, $cm, , $student] = $this->plugin_generator()->create_protected_quiz([
            'camera' => 1,
            'sidecam' => 1,
            'aitrap' => 1,
        ]);
        $this->setUser($student);

        $started = $this->start($cm->id);
        $this->assertSame(48, strlen($started['token']));
        $this->assertNotEmpty($started['canary']);
        $this->assertStringContainsString('sidecam.php', $started['sideurl']);
        $this->assertStringStartsWith('data:image/png;base64,', $started['sideqr']);

        // Without the pictures that the quiz asks for, the exam does not open.
        $this->assertSame('setup', $this->sync($started['token'], true)['status']);
        $this->assertNull(session_manager::find_live($quiz->id, $student->id, null));

        $stored = upload_capture::execute($started['token'], 'identity', 'start', $this->image(), 1, -1);
        $stored = external_api::clean_returnvalue(upload_capture::execute_returns(), $stored);
        $this->assertFalse($stored['flagged']);
        $this->assertSame('setup', $this->sync($started['token'], true)['status']);

        // The second camera sends with its own secret, taken from the link.
        parse_str(parse_url($started['sideurl'], PHP_URL_QUERY), $query);
        upload_capture::execute($query['k'], 'sidecam', 'periodic', $this->image());
        $synced = $this->sync($started['token'], true);
        $this->assertSame('ok', $synced['status']);
        $this->assertTrue($synced['sidecam']);
        $this->assertNotNull(session_manager::find_live($quiz->id, $student->id, null));

        $synced = $this->sync($started['token'], true, [
            ['type' => 'focus_lost', 'time' => time(), 'question' => 'question-1-1', 'duration' => 0, 'data' => ''],
            ['type' => 'paste', 'time' => time(), 'question' => '', 'duration' => 0, 'data' => '{"len": 4}'],
        ]);
        $this->assertSame(1, $synced['violations']);

        $ended = external_api::clean_returnvalue(
            end_session::execute_returns(),
            end_session::execute($started['token'], 'finished')
        );
        $this->assertTrue($ended['ended']);
        $session = $DB->get_record(config::TABLE_SESSIONS, ['id' => $started['sessionid']]);
        $this->assertSame(session_manager::ENDED, (int) $session->state);
        $this->assertSame('finished', $session->endreason);
        // One time away from the exam (4 points) and one try to paste (2 points).
        $this->assertSame(94, (int) $session->score);
        $this->assertSame('ended', $this->sync($started['token'])['status']);
    }

    /**
     * The session locks when it reaches the number of violations that the quiz allows.
     */
    public function test_sync_locks_at_the_limit(): void {
        $this->resetAfterTest();
        [, $quiz, $cm, , $student] = $this->plugin_generator()->create_protected_quiz(['maxviolations' => 2]);
        $this->setUser($student);
        $started = $this->start($cm->id);
        $this->assertSame('ok', $this->sync($started['token'], true)['status']);

        $event = ['type' => 'fullscreen_exit', 'time' => time(), 'question' => '', 'duration' => 0, 'data' => ''];
        $this->assertSame('ok', $this->sync($started['token'], true, [$event])['status']);
        $this->assertSame('locked', $this->sync($started['token'], true, [$event])['status']);
        $this->assertTrue(session_manager::is_locked($quiz->id, $student->id));
        $this->assertSame('locked', $this->sync($started['token'], true)['status']);

        $this->expectException(\moodle_exception::class);
        $this->start($cm->id);
    }

    /**
     * What the browser had not sent yet when the session ended is kept for a short while, and not after it.
     */
    public function test_sync_keeps_the_last_events_after_the_end(): void {
        global $DB;
        $this->resetAfterTest();
        [, , $cm, , $student] = $this->plugin_generator()->create_protected_quiz();
        $this->setUser($student);
        $started = $this->start($cm->id);
        $this->assertSame('ok', $this->sync($started['token'], true)['status']);
        $session = session_manager::get_by_token($started['token'], (int) $student->id);
        // The quiz ends the session when the attempt is handed in, before the browser sends what it had noticed.
        session_manager::end($session, 'submitted');

        $event = ['type' => 'face_missing', 'time' => time(), 'question' => '', 'duration' => 0, 'data' => '{"faces":0}'];
        $stored = ['sessionid' => $session->id, 'eventtype' => 'face_missing'];
        $this->assertSame('ended', $this->sync($started['token'], true, [$event])['status']);
        $this->assertSame(1, $DB->count_records(config::TABLE_EVENTS, $stored));
        $this->assertSame(session_manager::ENDED, (int) $DB->get_field(config::TABLE_SESSIONS, 'state', ['id' => $session->id]));

        // Later than that, nothing more is taken.
        $long = time() - session_manager::LATE_EVENTS - 10;
        $DB->set_field(config::TABLE_SESSIONS, 'timeended', $long, ['id' => $session->id]);
        $this->assertSame('ended', $this->sync($started['token'], true, [$event])['status']);
        $this->assertSame(1, $DB->count_records(config::TABLE_EVENTS, $stored));
    }

    /**
     * Nobody can use the secret of the session of another user.
     */
    public function test_token_of_another_user_is_rejected(): void {
        $this->resetAfterTest();
        [$course, , $cm, , $student] = $this->plugin_generator()->create_protected_quiz();
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $started = $this->start($cm->id);

        $this->setUser($other);
        try {
            sync::execute($started['token'], true, []);
            $this->fail('The secret of another user was accepted');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errorsession', $exception->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        end_session::execute($started['token'], 'closed');
    }

    /**
     * A quiz accepts only the kinds of picture that its options ask for, and only valid pictures.
     */
    public function test_upload_capture_checks_kind_and_content(): void {
        $this->resetAfterTest();
        [, , $cm, , $student] = $this->plugin_generator()->create_protected_quiz(['camera' => 1]);
        $this->setUser($student);
        $started = $this->start($cm->id);

        try {
            upload_capture::execute($started['token'], 'screen', 'periodic', $this->image());
            $this->fail('A kind of picture that the quiz does not use was accepted');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errorcapturekind', $exception->errorcode);
        }
        try {
            upload_capture::execute($started['token'], 'camera', 'periodic', $this->image(str_repeat('x', 500)));
            $this->fail('Something that is not a picture was accepted');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errorcaptureinvalid', $exception->errorcode);
        }

        // A picture with no face is stored and marked; the next one of the same kind cannot follow at once.
        $stored = upload_capture::execute($started['token'], 'camera', 'periodic', $this->image(), 0);
        $this->assertTrue($stored['flagged']);
        try {
            upload_capture::execute($started['token'], 'camera', 'periodic', $this->image(), 1);
            $this->fail('Two pictures of the same kind were accepted in the same second');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errorcapturefast', $exception->errorcode);
        }
    }

    /**
     * The phone keeps proving that it is there when its pictures are no longer kept: nothing is lost, nothing more
     * is stored.
     */
    public function test_second_camera_stays_alive_at_the_limit(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('maxshots', 10, config::COMPONENT);
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['sidecam' => 1]);
        $session = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'sidetoken' => 'phonesecret',
        ]);
        for ($i = 0; $i < 10; $i++) {
            $generator->create_shot($session, 'sidecam');
        }
        $before = time() - 300;
        $DB->set_field(config::TABLE_SHOTS, 'timecreated', $before, ['sessionid' => $session->id]);
        $DB->set_field(config::TABLE_SESSIONS, 'timesidecam', $before, ['id' => $session->id]);
        $this->setUser($student);

        $result = upload_capture::execute('phonesecret', 'sidecam', 'periodic', $this->image());

        $this->assertSame(0, $result['id']);
        $this->assertSame(10, $DB->count_records(config::TABLE_SHOTS, ['sessionid' => $session->id]));
        $this->assertGreaterThan($before, (int) $DB->get_field(config::TABLE_SESSIONS, 'timesidecam', ['id' => $session->id]));
        $this->assertTrue($this->sync($session->token)['sidecam']);

        // What is not a picture does not count as a sign of life.
        $DB->set_field(config::TABLE_SESSIONS, 'timesidecam', $before, ['id' => $session->id]);
        try {
            upload_capture::execute('phonesecret', 'sidecam', 'periodic', $this->image(str_repeat('x', 500)));
            $this->fail('Something that is not a picture was accepted');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errorcaptureinvalid', $exception->errorcode);
        }
        $this->assertEquals($before, $DB->get_field(config::TABLE_SESSIONS, 'timesidecam', ['id' => $session->id]));
    }

    /**
     * In a long exam the server keeps a picture of the second camera only every so often.
     */
    public function test_second_camera_pictures_are_spread_over_a_long_exam(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['sidecam' => 1]);
        // Three hours with 150 pictures at most: one picture kept every 84 seconds, not every 30.
        $DB->set_field('quiz', 'timelimit', 3 * HOURSECS, ['id' => $quiz->id]);
        $this->assertSame(84, config::sidecam_interval(3 * HOURSECS));
        $this->assertSame(30, config::sidecam_interval(0));
        $session = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'sidetoken' => 'phonesecret',
        ]);
        $shot = $generator->create_shot($session, 'sidecam');
        $this->setUser($student);

        $DB->set_field(config::TABLE_SHOTS, 'timecreated', time() - 40, ['id' => $shot->id]);
        $DB->set_field(config::TABLE_SESSIONS, 'timesidecam', time() - 40, ['id' => $session->id]);
        $this->assertSame(0, upload_capture::execute('phonesecret', 'sidecam', 'periodic', $this->image())['id']);

        $DB->set_field(config::TABLE_SHOTS, 'timecreated', time() - 90, ['id' => $shot->id]);
        $DB->set_field(config::TABLE_SESSIONS, 'timesidecam', time() - 40, ['id' => $session->id]);
        $this->assertGreaterThan(0, upload_capture::execute('phonesecret', 'sidecam', 'periodic', $this->image())['id']);
        $this->assertSame(2, $DB->count_records(config::TABLE_SHOTS, ['sessionid' => $session->id]));
    }

    /**
     * A session cannot be started in a quiz without the rule, nor by someone who cannot attempt it.
     */
    public function test_start_session_needs_the_rule_and_the_capability(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        [$course, , $cm, , $student] = $this->plugin_generator()->create_protected_quiz();
        $plain = $generator->create_module('quiz', ['course' => $course->id]);
        $outsider = $generator->create_user();

        $this->setUser($student);
        try {
            start_session::execute($plain->cmid, 'Chrome');
            $this->fail('A session was started in a quiz without the rule');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errornotenabled', $exception->errorcode);
        }

        $this->setUser($outsider);
        $this->expectException(\moodle_exception::class);
        start_session::execute($cm->id, 'Chrome');
    }

    /**
     * The live panel lists the open and locked sessions, for those who can see the report.
     */
    public function test_get_live_sessions(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [$course, $quiz, $cm, , $student] = $generator->create_protected_quiz(['camera' => 1]);
        $second = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $active = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'violations' => 1]);
        $generator->create_shot($active, 'camera', 1);
        $generator->create_session(['quizid' => $quiz->id, 'userid' => $second->id, 'state' => 'locked', 'violations' => 5]);
        $generator->create_session(['quizid' => $quiz->id, 'userid' => $second->id, 'state' => 'ended']);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_live_sessions::execute_returns(),
            get_live_sessions::execute($cm->id)
        );
        $this->assertCount(2, $result['sessions']);
        $this->assertTrue($result['sessions'][0]['locked']);
        $this->assertFalse($result['sessions'][0]['connected']);
        $this->assertSame(fullname($student), $result['sessions'][1]['fullname']);
        $this->assertTrue($result['sessions'][1]['connected']);
        $this->assertStringContainsString('pluginfile.php', $result['sessions'][1]['thumburl']);

        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        get_live_sessions::execute($cm->id);
    }

    /**
     * With separate groups, a teacher without access to all groups sees only the sessions of their own groups.
     */
    public function test_get_live_sessions_respects_separate_groups(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'pluginiaguard_enabled' => 1]);
        $mine = $generator->create_and_enrol($course, 'student');
        $theirs = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $mine->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $teacher->id]);
        $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $mine->id]);
        $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $theirs->id]);

        $this->setUser($teacher);
        $result = get_live_sessions::execute($quiz->cmid);

        $this->assertCount(1, $result['sessions']);
        $this->assertSame(fullname($mine), $result['sessions'][0]['fullname']);
    }
}
